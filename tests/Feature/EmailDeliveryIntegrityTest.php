<?php

declare(strict_types=1);

use Capell\Core\Models\InboundWebhookEvent;
use Capell\EmailStudio\Actions\BuildAuthEmailMailMessageAction;
use Capell\EmailStudio\Actions\CheckEmailSuppressionAction;
use Capell\EmailStudio\Actions\EraseEmailStudioPrivacyDataAction;
use Capell\EmailStudio\Actions\MarkEmailMessageDeliveryFailedAction;
use Capell\EmailStudio\Actions\ReconcileUncertainEmailDeliveriesAction;
use Capell\EmailStudio\Actions\ReconcileUncertainEmailDeliveryAction;
use Capell\EmailStudio\Actions\SuppressEmailAddressAction;
use Capell\EmailStudio\Enums\EmailEventType;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Enums\SuppressionReason;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Support\EmailProviderRegistry;
use Capell\EmailStudio\Webhooks\EmailStudioWebhookHandler;
use Capell\Tests\AbstractTestCase;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;

/**
 * @param  array<string, string>  $settings
 * @return array{0: EmailProfile, 1: EmailRecipient}
 */
function deliveryIntegrityRecipient(EmailProviderType $provider, array $settings, string $token = 'integrity-token'): array
{
    $profile = EmailProfile::factory()->create([
        'provider' => $provider,
        'webhook_endpoint_token_hash' => hash('sha256', $token),
        'provider_settings' => $settings,
    ]);
    $message = EmailMessage::factory()->for($profile, 'profile')->create();
    $recipient = EmailRecipient::factory()->for($message, 'message')->create([
        'email' => 'reader@example.test',
        'normalized_email' => 'reader@example.test',
        'email_hash' => hash('sha256', 'reader@example.test'),
        'provider_message_id' => 'message-1',
        'status' => EmailRecipientStatus::Sent,
    ]);

    return [$profile, $recipient];
}

/**
 * @param  array<string, string>  $server
 * @return TestResponse<Response>
 */
function postDeliveryIntegrityWebhook(AbstractTestCase $testCase, string $body, array $server, string $token = 'integrity-token'): TestResponse
{
    return $testCase->call(
        method: 'POST',
        uri: route('capell-email-studio.provider-events', ['token' => $token]),
        server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', ...$server],
        content: $body,
    );
}

/**
 * Amazon SNS posts its JSON labelled text/plain.
 *
 * @return TestResponse<Response>
 */
function postSnsDeliveryIntegrityWebhook(AbstractTestCase $testCase, string $body): TestResponse
{
    return postDeliveryIntegrityWebhook($testCase, $body, ['CONTENT_TYPE' => 'text/plain; charset=UTF-8']);
}

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<Response>
 */
function postmarkDeliveryIntegrityWebhook(AbstractTestCase $testCase, array $payload): TestResponse
{
    return postDeliveryIntegrityWebhook($testCase, json_encode($payload, JSON_THROW_ON_ERROR), [
        'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('hook:secret'),
    ]);
}

it('suppresses an address only for a permanent Postmark bounce, never for a soft one', function (): void {
    [, $recipient] = deliveryIntegrityRecipient(EmailProviderType::Postmark, ['webhook_username' => 'hook', 'webhook_password' => 'secret']);

    foreach (['SoftBounce', 'Transient', 'DnsError'] as $type) {
        postmarkDeliveryIntegrityWebhook($this, [
            'RecordType' => 'Bounce', 'Type' => $type, 'Inactive' => false, 'MessageID' => 'message-1', 'Email' => 'reader@example.test', 'ID' => $type,
        ])->assertSuccessful();
    }

    expect(EmailSuppression::query()->count())->toBe(0)
        ->and(EmailEvent::query()->pluck('type')->unique()->all())->toBe([EmailEventType::Deferred])
        ->and($recipient->refresh()->status)->toBe(EmailRecipientStatus::Sent);

    postmarkDeliveryIntegrityWebhook($this, [
        'RecordType' => 'Bounce', 'Type' => 'HardBounce', 'Inactive' => true, 'MessageID' => 'message-1', 'Email' => 'reader@example.test', 'ID' => 'hard',
    ])->assertSuccessful();

    expect(EmailSuppression::query()->sole()->reason)->toBe(SuppressionReason::Bounce)
        ->and($recipient->refresh()->status)->toBe(EmailRecipientStatus::Bounced);
});

it('records unsubscribes and ignores event types it does not know instead of calling them sent', function (): void {
    [, $recipient] = deliveryIntegrityRecipient(EmailProviderType::Postmark, ['webhook_username' => 'hook', 'webhook_password' => 'secret']);
    $recipient->forceFill(['status' => EmailRecipientStatus::Queued])->save();

    postmarkDeliveryIntegrityWebhook($this, ['RecordType' => 'SomethingNew', 'MessageID' => 'message-1', 'Recipient' => 'reader@example.test'])->assertSuccessful();

    expect(EmailEvent::query()->count())->toBe(0)
        ->and($recipient->refresh()->status)->toBe(EmailRecipientStatus::Queued);

    postmarkDeliveryIntegrityWebhook($this, [
        'RecordType' => 'SubscriptionChange', 'SuppressSending' => true, 'MessageID' => 'message-1', 'Recipient' => 'reader@example.test',
    ])->assertSuccessful();

    // An unsubscribe is a choice about marketing mail: it is kept as an event and must not silence
    // receipts, form notifications or password resets, which the suppression list would.
    expect(EmailEvent::query()->sole()->type)->toBe(EmailEventType::Unsubscribed)
        ->and(EmailSuppression::query()->count())->toBe(0)
        ->and(CheckEmailSuppressionAction::run('reader@example.test'))->toBeFalse();
});

it('still suppresses an address after a complaint while an unsubscribe leaves transactional mail allowed', function (): void {
    [, $recipient] = deliveryIntegrityRecipient(EmailProviderType::Postmark, ['webhook_username' => 'hook', 'webhook_password' => 'secret']);

    postmarkDeliveryIntegrityWebhook($this, [
        'RecordType' => 'SubscriptionChange', 'SuppressSending' => true, 'MessageID' => 'message-1', 'Recipient' => $recipient->email,
    ])->assertSuccessful();

    expect(CheckEmailSuppressionAction::run($recipient->email))->toBeFalse();

    postmarkDeliveryIntegrityWebhook($this, [
        'RecordType' => 'SpamComplaint', 'MessageID' => 'message-1', 'Recipient' => $recipient->email,
    ])->assertSuccessful();

    expect(CheckEmailSuppressionAction::run($recipient->email))->toBeTrue();
});

it('rejects a stale or untimestamped Capell webhook signature', function (): void {
    deliveryIntegrityRecipient(EmailProviderType::Fake, ['webhook_secret' => 'shared']);
    $body = json_encode(['id' => 'evt', 'event' => 'delivered', 'message_id' => 'message-1'], JSON_THROW_ON_ERROR);
    $stale = now()->subMinutes(10)->getTimestamp();

    postDeliveryIntegrityWebhook($this, $body, ['HTTP_X_CAPELL_EMAIL_STUDIO_SIGNATURE' => hash_hmac('sha256', $body, 'shared')])->assertStatus(400);
    postDeliveryIntegrityWebhook($this, $body, [
        'HTTP_X_CAPELL_EMAIL_STUDIO_TIMESTAMP' => (string) $stale,
        'HTTP_X_CAPELL_EMAIL_STUDIO_SIGNATURE' => hash_hmac('sha256', $stale . '.' . $body, 'shared'),
    ])->assertStatus(400);

    $now = now()->getTimestamp();
    postDeliveryIntegrityWebhook($this, $body, [
        'HTTP_X_CAPELL_EMAIL_STUDIO_TIMESTAMP' => (string) $now,
        'HTTP_X_CAPELL_EMAIL_STUDIO_SIGNATURE' => hash_hmac('sha256', $now . '.' . $body, 'shared'),
    ])->assertSuccessful();

    expect(EmailEvent::query()->sole()->type)->toBe(EmailEventType::Delivered);
});

it('registers an adapter for every provider type it offers', function (): void {
    $registered = resolve(EmailProviderRegistry::class)->supportedProviders();

    expect($registered)->toEqualCanonicalizing(array_map(static fn (EmailProviderType $type): string => $type->value, EmailProviderType::cases()));
});

it('verifies Mailgun signatures and treats a temporary failure as a delay', function (): void {
    [, $recipient] = deliveryIntegrityRecipient(EmailProviderType::Mailgun, ['webhook_signing_key' => 'mg-key']);
    $signed = static function (array $event, string $key = 'mg-key'): string {
        $timestamp = (string) now()->getTimestamp();
        $token = bin2hex(random_bytes(8));

        return json_encode([
            'signature' => ['timestamp' => $timestamp, 'token' => $token, 'signature' => hash_hmac('sha256', $timestamp . $token, $key)],
            'event-data' => $event,
        ], JSON_THROW_ON_ERROR);
    };

    postDeliveryIntegrityWebhook($this, $signed(['id' => 'forged', 'event' => 'delivered', 'recipient' => 'reader@example.test'], 'wrong-key'), [])->assertStatus(400);
    postDeliveryIntegrityWebhook($this, $signed([
        'id' => 'temp', 'event' => 'failed', 'severity' => 'temporary', 'recipient' => 'reader@example.test',
        'message' => ['headers' => ['message-id' => 'message-1']],
    ]), [])->assertSuccessful();

    expect(EmailSuppression::query()->count())->toBe(0)
        ->and(EmailEvent::query()->sole()->type)->toBe(EmailEventType::Deferred);

    postDeliveryIntegrityWebhook($this, $signed([
        'id' => 'perm', 'event' => 'failed', 'severity' => 'permanent', 'recipient' => 'reader@example.test',
        'message' => ['headers' => ['message-id' => 'message-1']],
    ]), [])->assertSuccessful();

    expect(EmailSuppression::query()->sole()->reason)->toBe(SuppressionReason::Bounce)
        ->and($recipient->refresh()->status)->toBe(EmailRecipientStatus::Bounced);
});

it('verifies Resend Svix signatures and treats a transient bounce as a delay', function (): void {
    deliveryIntegrityRecipient(EmailProviderType::Resend, ['webhook_secret' => 'whsec_' . base64_encode('resend-key')]);
    $send = function (array $payload, string $key = 'resend-key', ?int $timestamp = null): TestResponse {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp ??= now()->getTimestamp();
        $id = 'msg_' . bin2hex(random_bytes(6));

        return postDeliveryIntegrityWebhook($this, $body, [
            'HTTP_SVIX_ID' => $id,
            'HTTP_SVIX_TIMESTAMP' => (string) $timestamp,
            'HTTP_SVIX_SIGNATURE' => 'v1,' . base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $key, true)),
        ]);
    };
    $bounce = static fn (string $type): array => ['type' => 'email.bounced', 'data' => ['email_id' => 'message-1', 'to' => ['reader@example.test'], 'bounce' => ['type' => $type]]];

    $send($bounce('Permanent'), 'other-key')->assertStatus(400);
    $send($bounce('Permanent'), timestamp: now()->subHour()->getTimestamp())->assertStatus(400);
    $send($bounce('Transient'))->assertSuccessful();

    expect(EmailSuppression::query()->count())->toBe(0);

    $send($bounce('Permanent'))->assertSuccessful();

    expect(EmailSuppression::query()->sole()->reason)->toBe(SuppressionReason::Bounce);
});

it('rejects SES notifications that are not signed by Amazon for the configured topic', function (): void {
    deliveryIntegrityRecipient(EmailProviderType::Ses, ['sns_topic_arn' => 'arn:aws:sns:eu-west-1:123:ses-events']);
    $notification = static fn (string $topic, string $certUrl): string => json_encode([
        'Type' => 'Notification', 'MessageId' => 'sns-1', 'TopicArn' => $topic, 'Timestamp' => now()->toIso8601String(),
        'SignatureVersion' => '2', 'Signature' => base64_encode('forged'), 'SigningCertURL' => $certUrl,
        'Message' => json_encode(['eventType' => 'Bounce', 'mail' => ['messageId' => 'message-1'], 'bounce' => ['bounceType' => 'Permanent', 'bouncedRecipients' => [['emailAddress' => 'reader@example.test']]]], JSON_THROW_ON_ERROR),
    ], JSON_THROW_ON_ERROR);

    Http::fake(['*' => Http::response('not a certificate')]);

    postSnsDeliveryIntegrityWebhook($this, $notification('arn:aws:sns:eu-west-1:999:other', 'https://sns.eu-west-1.amazonaws.com/cert.pem'))->assertStatus(400);
    postSnsDeliveryIntegrityWebhook($this, $notification('arn:aws:sns:eu-west-1:123:ses-events', 'https://attacker.example/cert.pem'))->assertStatus(400);
    postSnsDeliveryIntegrityWebhook($this, $notification('arn:aws:sns:eu-west-1:123:ses-events', 'https://sns.eu-west-1.amazonaws.com/cert.pem'))->assertStatus(400);

    Http::assertNotSent(static fn ($request): bool => str_contains($request->url(), 'attacker.example'));
    expect(EmailSuppression::query()->count())->toBe(0);
});

it('settles uncertain deliveries from provider events and fails those with no evidence', function (): void {
    $profile = EmailProfile::factory()->create();
    $evidenced = EmailMessage::factory()->for($profile, 'profile')->create(['status' => EmailMessageStatus::Uncertain]);
    EmailRecipient::factory()->for($evidenced, 'message')->create(['status' => EmailRecipientStatus::Delivered]);
    $silent = EmailMessage::factory()->for($profile, 'profile')->create(['status' => EmailMessageStatus::Uncertain]);
    EmailRecipient::factory()->for($silent, 'message')->create(['status' => EmailRecipientStatus::Queued]);
    $recent = EmailMessage::factory()->for($profile, 'profile')->create(['status' => EmailMessageStatus::Uncertain]);
    EmailRecipient::factory()->for($recent, 'message')->create(['status' => EmailRecipientStatus::Queued]);
    EmailMessage::query()->whereKey($silent->getKey())->update(['updated_at' => now()->subHours(2)]);

    expect(Artisan::call('capell-email-studio:reconcile-uncertain'))->toBe(0);

    expect($evidenced->refresh()->status)->toBe(EmailMessageStatus::Sent)
        ->and($silent->refresh()->status)->toBe(EmailMessageStatus::Failed)
        ->and($silent->failure_reason)->toBe(__('capell-email-studio::package.delivery.uncertain_expired'))
        ->and($recent->refresh()->status)->toBe(EmailMessageStatus::Uncertain)
        ->and(ReconcileUncertainEmailDeliveriesAction::run())->toBe(['reconciled' => 0, 'failed' => 0]);
});

it('never tracks or stores auth mail', function (): void {
    $mail = BuildAuthEmailMailMessageAction::run('auth.verify-email', [
        'name' => 'Reader', 'email' => 'reader@example.test', 'action_url' => 'https://example.test/verify/secret-token', 'expires_minutes' => 60,
    ]);
    $message = new Email;

    foreach ($mail->callbacks as $callback) {
        $callback($message);
    }

    expect($message->getHeaders()->has(BuildAuthEmailMailMessageAction::NO_TRACK_HEADER))->toBeTrue();
});

it('stores tracked email copies encrypted and finds them by address hash', function (): void {
    $sent = SentEmail::query()->create([
        'hash' => str_repeat('a', 32), 'headers' => 'To: reader@example.test', 'subject' => 'Your order',
        'content' => '<p>Order for Reader</p>', 'recipient_email' => 'Reader@Example.test', 'recipient_name' => 'Reader', 'opens' => 0, 'clicks' => 0,
    ]);
    $raw = DB::table('sent_emails')->where('id', $sent->getKey())->first();
    throw_unless($raw instanceof stdClass, RuntimeException::class, 'Expected the stored row.');

    expect($raw->content)->not->toContain('Order for Reader')
        ->and($raw->recipient_email)->not->toContain('example.test')
        ->and($raw->subject)->not->toBe('Your order')
        ->and($sent->refresh()->content)->toBe('<p>Order for Reader</p>')
        ->and($raw->recipient_email_hash)->toBe(hash('sha256', 'reader@example.test'));
});

it('keeps a hashed suppression when a person is erased so mail to them stays blocked', function (): void {
    SuppressEmailAddressAction::run('gone@example.test', SuppressionReason::Bounce);
    $subject = (new class extends Model
    {
        protected $table = 'privacy_subjects';
    })->forceFill(['id' => 9, 'email' => 'gone@example.test']);
    // Privacy Center subjects are morph-mapped models, as account models are in an application.
    Relation::morphMap(['email_studio_privacy_subject' => $subject::class]);

    EraseEmailStudioPrivacyDataAction::run($subject);

    $suppression = EmailSuppression::query()->sole();

    expect($suppression->email)->toBeNull()
        ->and($suppression->normalized_email)->toBeNull()
        ->and($suppression->email_hash)->toBe(hash('sha256', 'gone@example.test'))
        ->and(CheckEmailSuppressionAction::run('gone@example.test'))->toBeTrue();
});

it('keeps an uncertain message uncertain when only a suppressed recipient has a status', function (): void {
    $profile = EmailProfile::factory()->create();
    $message = EmailMessage::factory()->for($profile, 'profile')->create(['status' => EmailMessageStatus::Uncertain]);
    EmailRecipient::factory()->for($message, 'message')->create(['status' => EmailRecipientStatus::Queued]);
    EmailRecipient::factory()->for($message, 'message')->create(['status' => EmailRecipientStatus::Suppressed]);

    expect(ReconcileUncertainEmailDeliveryAction::run($message)->status)->toBe(EmailMessageStatus::Uncertain)
        ->and($message->refresh()->sent_at)->toBeNull();

    EmailRecipient::query()->where('email_message_id', $message->getKey())->where('status', EmailRecipientStatus::Queued->value)->update(['status' => EmailRecipientStatus::Delivered->value]);

    expect(ReconcileUncertainEmailDeliveryAction::run($message)->status)->toBe(EmailMessageStatus::Sent);
});

it('settles every uncertain delivery when there is more than one page of them', function (): void {
    $profile = EmailProfile::factory()->create();
    $count = ReconcileUncertainEmailDeliveriesAction::PAGE_SIZE + 5;

    // Each message leaves the uncertain filter as it is settled, which is what made offset paging skip rows.
    foreach (range(1, $count) as $unused) {
        $message = EmailMessage::factory()->for($profile, 'profile')->create(['status' => EmailMessageStatus::Uncertain]);
        EmailRecipient::factory()->for($message, 'message')->create(['status' => EmailRecipientStatus::Delivered]);
    }

    expect(ReconcileUncertainEmailDeliveriesAction::run())->toBe(['reconciled' => $count, 'failed' => 0])
        ->and(EmailMessage::query()->where('status', EmailMessageStatus::Uncertain->value)->count())->toBe(0);
});

/**
 * A self-signed certificate and a signer for it, standing in for Amazon's SNS signing certificate.
 *
 * @return array{certificate: string, sign: Closure(array<string, string>): string}
 */
function snsTestSigner(): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = openssl_csr_new(['commonName' => 'sns.eu-west-1.amazonaws.com'], $key);
    throw_unless($csr instanceof OpenSSLCertificateSigningRequest, RuntimeException::class, 'Could not create a test certificate request.');
    $certificate = openssl_csr_sign($csr, null, $key, 1);
    throw_unless($certificate instanceof OpenSSLCertificate, RuntimeException::class, 'Could not sign the test certificate.');
    openssl_x509_export($certificate, $pem);

    return [
        'certificate' => $pem,
        'sign' => static function (array $message) use ($key): string {
            $string = '';

            $fields = ($message['Type'] ?? null) === 'Notification'
                ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
                : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

            foreach ($fields as $field) {
                if (isset($message[$field])) {
                    $string .= $field . "\n" . $message[$field] . "\n";
                }
            }

            openssl_sign($string, $signature, $key, OPENSSL_ALGO_SHA256);

            return base64_encode($signature);
        },
    ];
}

/** @return array<string, string> */
function snsTestNotification(Closure $sign, string $messageId, int $timestamp, string $certUrl): array
{
    $message = [
        'Type' => 'Notification',
        'MessageId' => $messageId,
        'TopicArn' => 'arn:aws:sns:eu-west-1:123:ses-events',
        'Timestamp' => gmdate('Y-m-d\\TH:i:s.000\\Z', $timestamp),
        'Message' => json_encode(['eventType' => 'Delivery', 'mail' => ['messageId' => 'message-1'], 'delivery' => ['recipients' => ['reader@example.test']]], JSON_THROW_ON_ERROR),
        'SignatureVersion' => '2',
        'SigningCertURL' => $certUrl,
    ];
    $message['Signature'] = $sign($message);

    return $message;
}

it('accepts a validly signed SES notification and records its event', function (): void {
    deliveryIntegrityRecipient(EmailProviderType::Ses, ['sns_topic_arn' => 'arn:aws:sns:eu-west-1:123:ses-events']);
    $signer = snsTestSigner();
    $url = 'https://sns.eu-west-1.amazonaws.com/happy.pem';
    Http::fake([$url => Http::response($signer['certificate'])]);
    $message = snsTestNotification($signer['sign'], 'sns-happy', now()->getTimestamp(), $url);

    postSnsDeliveryIntegrityWebhook($this, json_encode($message, JSON_THROW_ON_ERROR))->assertSuccessful();

    expect(EmailEvent::query()->sole()->type)->toBe(EmailEventType::Delivered);

    // A tampered body no longer matches the string that was signed.
    $tampered = [...$message, 'MessageId' => 'sns-tampered'];
    postSnsDeliveryIntegrityWebhook($this, json_encode($tampered, JSON_THROW_ON_ERROR))->assertStatus(400);
});

it('accepts a late SNS retry inside the SNS window once, ignores a replay and rejects an expired one', function (): void {
    deliveryIntegrityRecipient(EmailProviderType::Ses, ['sns_topic_arn' => 'arn:aws:sns:eu-west-1:123:ses-events']);
    $signer = snsTestSigner();
    $url = 'https://sns.eu-west-1.amazonaws.com/retry.pem';
    Http::fake([$url => Http::response($signer['certificate'])]);
    $late = json_encode(snsTestNotification($signer['sign'], 'sns-late', now()->subMinutes(10)->getTimestamp(), $url), JSON_THROW_ON_ERROR);

    postSnsDeliveryIntegrityWebhook($this, $late)->assertSuccessful();
    expect(EmailEvent::query()->count())->toBe(1);

    // The same MessageId again is acknowledged but not processed, even with the stored event gone.
    EmailEvent::query()->delete();
    postSnsDeliveryIntegrityWebhook($this, $late)->assertSuccessful();
    expect(EmailEvent::query()->count())->toBe(0);

    $expired = json_encode(snsTestNotification($signer['sign'], 'sns-expired', now()->subDays(2)->getTimestamp(), $url), JSON_THROW_ON_ERROR);
    postSnsDeliveryIntegrityWebhook($this, $expired)->assertStatus(400);
});

it('rejects a stale Mailgun webhook and ignores a replay of a processed one', function (): void {
    deliveryIntegrityRecipient(EmailProviderType::Mailgun, ['webhook_signing_key' => 'mg-key']);
    $signed = static fn (string $token, int $timestamp): string => json_encode([
        'signature' => ['timestamp' => (string) $timestamp, 'token' => $token, 'signature' => hash_hmac('sha256', $timestamp . $token, 'mg-key')],
        'event-data' => ['id' => 'evt-' . $token, 'event' => 'delivered', 'recipient' => 'reader@example.test', 'message' => ['headers' => ['message-id' => 'message-1']]],
    ], JSON_THROW_ON_ERROR);

    // Signed correctly but ten minutes old: outside the five-minute window.
    postDeliveryIntegrityWebhook($this, $signed('stale-token', now()->subMinutes(10)->getTimestamp()), [])->assertStatus(400);
    expect(EmailEvent::query()->count())->toBe(0);

    $fresh = $signed('fresh-token', now()->getTimestamp());
    postDeliveryIntegrityWebhook($this, $fresh, [])->assertSuccessful();
    expect(EmailEvent::query()->count())->toBe(1);

    EmailEvent::query()->delete();
    postDeliveryIntegrityWebhook($this, $fresh, [])->assertSuccessful();
    expect(EmailEvent::query()->count())->toBe(0);
});

/** Makes the first stored provider event fail, as a database outage would. */
function failFirstProviderEventStore(): void
{
    $failed = false;

    EmailEvent::creating(static function () use (&$failed): void {
        if (! $failed) {
            $failed = true;

            throw new RuntimeException('Storage unavailable');
        }
    });
}

it('stores an SES event exactly once when its handler fails once and is run again', function (): void {
    deliveryIntegrityRecipient(EmailProviderType::Ses, ['sns_topic_arn' => 'arn:aws:sns:eu-west-1:123:ses-events']);
    $signer = snsTestSigner();
    $url = 'https://sns.eu-west-1.amazonaws.com/failure.pem';
    Http::fake([$url => Http::response($signer['certificate'])]);
    $body = json_encode(snsTestNotification($signer['sign'], 'sns-failure', now()->getTimestamp(), $url), JSON_THROW_ON_ERROR);
    Queue::fake();

    postSnsDeliveryIntegrityWebhook($this, $body)->assertStatus(Response::HTTP_ACCEPTED);
    $webhookEvent = InboundWebhookEvent::query()->sole();
    failFirstProviderEventStore();

    expect(static fn () => (new EmailStudioWebhookHandler)->handle($webhookEvent))->toThrow(RuntimeException::class)
        ->and(EmailEvent::query()->count())->toBe(0);

    (new EmailStudioWebhookHandler)->handle($webhookEvent);
    expect(EmailEvent::query()->count())->toBe(1);

    // Core ignores a redelivery of a stored event, and running the handler again changes nothing.
    postSnsDeliveryIntegrityWebhook($this, $body)->assertSuccessful();
    (new EmailStudioWebhookHandler)->handle($webhookEvent);
    expect(EmailEvent::query()->count())->toBe(1)
        ->and(InboundWebhookEvent::query()->count())->toBe(1);
});

it('stores a Mailgun event exactly once when its handler fails once and is run again', function (): void {
    deliveryIntegrityRecipient(EmailProviderType::Mailgun, ['webhook_signing_key' => 'mg-key']);
    $timestamp = now()->getTimestamp();
    $body = json_encode([
        'signature' => ['timestamp' => (string) $timestamp, 'token' => 'failure-token', 'signature' => hash_hmac('sha256', $timestamp . 'failure-token', 'mg-key')],
        'event-data' => ['id' => 'evt-failure', 'event' => 'delivered', 'recipient' => 'reader@example.test', 'message' => ['headers' => ['message-id' => 'message-1']]],
    ], JSON_THROW_ON_ERROR);
    Queue::fake();

    postDeliveryIntegrityWebhook($this, $body, [])->assertStatus(Response::HTTP_ACCEPTED);
    $webhookEvent = InboundWebhookEvent::query()->sole();
    failFirstProviderEventStore();

    expect(static fn () => (new EmailStudioWebhookHandler)->handle($webhookEvent))->toThrow(RuntimeException::class)
        ->and(EmailEvent::query()->count())->toBe(0);

    (new EmailStudioWebhookHandler)->handle($webhookEvent);
    expect(EmailEvent::query()->count())->toBe(1);

    postDeliveryIntegrityWebhook($this, $body, [])->assertSuccessful();
    (new EmailStudioWebhookHandler)->handle($webhookEvent);
    expect(EmailEvent::query()->count())->toBe(1)
        ->and(InboundWebhookEvent::query()->count())->toBe(1);
});

it('confirms an SES subscription only at an Amazon address and never follows a redirect', function (): void {
    deliveryIntegrityRecipient(EmailProviderType::Ses, ['sns_topic_arn' => 'arn:aws:sns:eu-west-1:123:ses-events']);
    $signer = snsTestSigner();
    $certUrl = 'https://sns.eu-west-1.amazonaws.com/subscription.pem';
    $amazon = 'https://sns.eu-west-1.amazonaws.com/?Action=ConfirmSubscription&Token=valid';
    $redirecting = 'https://sns.eu-west-1.amazonaws.com/?Action=ConfirmSubscription&Token=redirect';
    Http::fake([
        $certUrl => Http::response($signer['certificate']),
        $redirecting => Http::response('', 302, ['Location' => 'https://attacker.example/landing']),
        'https://sns.eu-west-1.amazonaws.com/*' => Http::response('confirmed'),
    ]);
    $confirmation = static function (string $id, string $subscribeUrl) use ($signer, $certUrl): string {
        $message = [
            'Type' => 'SubscriptionConfirmation',
            'MessageId' => $id,
            'TopicArn' => 'arn:aws:sns:eu-west-1:123:ses-events',
            'Timestamp' => gmdate('Y-m-d\\TH:i:s.000\\Z'),
            'Message' => 'Confirm the subscription',
            'Token' => 'token-' . $id,
            'SubscribeURL' => $subscribeUrl,
            'SignatureVersion' => '2',
            'SigningCertURL' => $certUrl,
        ];
        $message['Signature'] = $signer['sign']($message);

        return json_encode($message, JSON_THROW_ON_ERROR);
    };

    postSnsDeliveryIntegrityWebhook($this, $confirmation('confirm-valid', $amazon))->assertSuccessful();
    Http::assertSent(static fn ($request): bool => $request->url() === $amazon);

    postSnsDeliveryIntegrityWebhook($this, $confirmation('confirm-foreign', 'https://attacker.example/confirm'))->assertSuccessful();
    Http::assertNotSent(static fn ($request): bool => str_contains($request->url(), 'attacker.example'));

    postSnsDeliveryIntegrityWebhook($this, $confirmation('confirm-redirect', $redirecting))->assertSuccessful();
    Http::assertSent(static fn ($request): bool => $request->url() === $redirecting);
    Http::assertNotSent(static fn ($request): bool => str_contains($request->url(), 'attacker.example'));
    expect(EmailEvent::query()->count())->toBe(0);
});

it('records a provider event at the time the provider gives, not when it arrived', function (): void {
    [, $recipient] = deliveryIntegrityRecipient(EmailProviderType::Postmark, ['webhook_username' => 'postmark-user', 'webhook_password' => 'postmark-pass']);
    $payload = ['RecordType' => 'Delivery', 'MessageID' => 'message-1', 'Recipient' => 'reader@example.test', 'DeliveredAt' => '2026-07-12T09:00:00Z'];

    $this->withHeader('Authorization', 'Basic ' . base64_encode('postmark-user:postmark-pass'))
        ->postJson(route('capell-email-studio.provider-events', ['token' => 'integrity-token']), $payload)
        ->assertStatus(Response::HTTP_ACCEPTED);

    $event = EmailEvent::query()->sole();
    $deliveredAt = $recipient->refresh()->getAttribute('delivered_at');

    expect($deliveredAt)->toBeInstanceOf(CarbonImmutable::class);
    assert($deliveredAt instanceof CarbonImmutable);

    expect($event->occurred_at->toIso8601ZuluString())->toBe('2026-07-12T09:00:00Z')
        ->and($recipient->status)->toBe(EmailRecipientStatus::Delivered)
        ->and($deliveredAt->toIso8601ZuluString())->toBe('2026-07-12T09:00:00Z');
});

it('writes delivery failure reasons from translations in the active locale', function (): void {
    app()->setLocale('de');
    $profile = EmailProfile::factory()->create();

    $failed = EmailMessage::factory()->for($profile, 'profile')->create();
    $failedRecipient = EmailRecipient::factory()->for($failed, 'message')->create(['status' => EmailRecipientStatus::Queued]);
    $reconciled = EmailMessage::factory()->for($profile, 'profile')->create(['status' => EmailMessageStatus::Uncertain]);
    EmailRecipient::factory()->for($reconciled, 'message')->create(['status' => EmailRecipientStatus::Bounced]);

    MarkEmailMessageDeliveryFailedAction::run($failed);
    ReconcileUncertainEmailDeliveryAction::run($reconciled);

    $providerFailed = __('capell-email-studio::package.delivery.provider_failed');

    expect($providerFailed)->not->toBe('capell-email-studio::package.delivery.provider_failed')
        ->and($providerFailed)->toBe(trans('capell-email-studio::package.delivery.provider_failed', [], 'de'))
        ->and($failed->refresh()->failure_reason)->toBe($providerFailed)
        ->and($failedRecipient->refresh()->failure_reason)->toBe($providerFailed)
        ->and($reconciled->refresh()->failure_reason)->toBe(__('capell-email-studio::package.delivery.reconciliation_failed_recipients'))
        ->and($reconciled->failure_reason)->not->toBe(trans('capell-email-studio::package.delivery.reconciliation_failed_recipients', [], 'en'));
});
