<?php

declare(strict_types=1);

use Capell\Core\Actions\Webhooks\ReplayInboundWebhookEventAction;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\InboundWebhookEventStatus;
use Capell\Core\Enums\InboundWebhookReplayOutcome;
use Capell\Core\Http\Controllers\Webhooks\ReceiveInboundWebhookController;
use Capell\Core\Models\InboundWebhookEvent;
use Capell\EmailStudio\Actions\BuildEmailStudioPrivacyExportAction;
use Capell\EmailStudio\Actions\EraseEmailStudioPrivacyDataAction;
use Capell\EmailStudio\Enums\EmailEventType;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Webhooks\EmailStudioWebhookHandler;
use Capell\EmailStudio\Webhooks\EmailStudioWebhookProvider;
use Capell\Tests\AbstractTestCase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

it('receives provider events through Core on the same URI and name, with a throttle', function (): void {
    $route = Route::getRoutes()->getByName('capell-email-studio.provider-events');

    throw_if($route === null, RuntimeException::class, 'Expected email provider events route to be registered.');

    expect($route->uri())->toBe('mail/provider-events/{token}')
        ->and($route->methods())->toContain('POST')
        ->and($route->getActionName())->toBe(ReceiveInboundWebhookController::class)
        ->and($route->defaults[ReceiveInboundWebhookController::PROVIDER_ROUTE_DEFAULT] ?? null)->toBe(EmailStudioWebhookProvider::class)
        ->and(collect($route->gatherMiddleware())->contains(static fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'throttle:120,1,capell-webhook-')))->toBeTrue();
});

it('records provider webhooks and updates matching recipients', function (): void {
    [$profile, $recipient] = webhookRouteRecipient(EmailProviderType::Fake, ['webhook_secret' => 'provider-secret']);
    $messageId = EmailMessage::query()->sole()->getKey();

    postSignedEmailStudioWebhook($this, 'route-token', webhookRouteJson(['id' => 'provider-event-1', 'event' => 'delivered', 'message_id' => 'message-1']), 'provider-secret')
        ->assertStatus(Response::HTTP_ACCEPTED);

    $event = EmailEvent::query()->sole();
    $recipient->refresh();

    expect($event->email_profile_id)->toBe($profile->getKey())
        ->and($event->email_message_id)->toBe($messageId)
        ->and($event->email_recipient_id)->toBe($recipient->getKey())
        ->and($event->type)->toBe(EmailEventType::Delivered)
        ->and($recipient->status)->toBe(EmailRecipientStatus::Delivered)
        ->and($recipient->getAttribute('delivered_at'))->not->toBeNull()
        ->and(InboundWebhookEvent::query()->sole()->event_id)->toBe($profile->id . ':fake:provider-event-1');
});

it('keeps the same provider event id apart for two profiles', function (): void {
    webhookRouteRecipient(EmailProviderType::Fake, ['webhook_secret' => 'provider-secret'], 'first-token');
    webhookRouteRecipient(EmailProviderType::Fake, ['webhook_secret' => 'provider-secret'], 'second-token');
    $body = webhookRouteJson(['id' => 'shared-id', 'event' => 'delivered', 'message_id' => 'message-1']);

    postSignedEmailStudioWebhook($this, 'first-token', $body, 'provider-secret')->assertStatus(Response::HTTP_ACCEPTED);
    postSignedEmailStudioWebhook($this, 'second-token', $body, 'provider-secret')->assertStatus(Response::HTTP_ACCEPTED);

    expect(InboundWebhookEvent::query()->count())->toBe(2)
        ->and(EmailEvent::query()->count())->toBe(2);
});

it('answers 404 for an unknown endpoint token and stores nothing', function (): void {
    $this->postJson(route('capell-email-studio.provider-events', ['token' => 'missing-token']), ['id' => 'provider-event-3', 'event' => 'delivered'])
        ->assertNotFound();

    expect(InboundWebhookEvent::query()->count())->toBe(0);
});

it('rejects unsigned webhooks, and any webhook for a profile with no secret, before storing anything', function (): void {
    webhookRouteRecipient(EmailProviderType::Fake, [], 'unsigned-token');
    webhookRouteRecipient(EmailProviderType::Fake, ['webhook_secret' => 'provider-secret'], 'signed-token');
    $body = webhookRouteJson(['id' => 'provider-event-4', 'event' => 'delivered']);

    postSignedEmailStudioWebhook($this, 'unsigned-token', $body, 'provider-secret')->assertStatus(Response::HTTP_BAD_REQUEST);
    $this->postJson(route('capell-email-studio.provider-events', ['token' => 'signed-token']), ['id' => 'provider-event-4', 'event' => 'delivered'])
        ->assertStatus(Response::HTTP_BAD_REQUEST);
    postSignedEmailStudioWebhook($this, 'signed-token', $body, 'wrong-secret')->assertStatus(Response::HTTP_BAD_REQUEST);
    postSignedEmailStudioWebhook($this, 'signed-token', $body, 'provider-secret', now()->subMinutes(10)->getTimestamp())->assertStatus(Response::HTTP_BAD_REQUEST);

    expect(InboundWebhookEvent::query()->count())->toBe(0)
        ->and(EmailEvent::query()->count())->toBe(0);

    postSignedEmailStudioWebhook($this, 'signed-token', $body, 'provider-secret')->assertStatus(Response::HTTP_ACCEPTED);
});

it('verifies Postmark Basic auth and keeps its credentials encrypted', function (): void {
    [$profile, $recipient] = webhookRouteRecipient(EmailProviderType::Postmark, ['webhook_username' => 'postmark-user', 'webhook_password' => 'postmark-pass']);
    $payload = ['RecordType' => 'Delivery', 'MessageID' => 'message-1', 'Recipient' => 'reader@example.test', 'DeliveredAt' => '2026-07-12T09:00:00Z'];

    $this->withHeader('Authorization', 'Basic ' . base64_encode('postmark-user:wrong'))
        ->postJson(route('capell-email-studio.provider-events', ['token' => 'route-token']), $payload)
        ->assertStatus(Response::HTTP_BAD_REQUEST);

    $this->withHeader('Authorization', 'Basic ' . base64_encode('postmark-user:postmark-pass'))
        ->postJson(route('capell-email-studio.provider-events', ['token' => 'route-token']), $payload)
        ->assertStatus(Response::HTTP_ACCEPTED);

    expect($recipient->refresh()->status)->toBe(EmailRecipientStatus::Delivered)
        ->and(EmailEvent::query()->sole()->type)->toBe(EmailEventType::Delivered)
        ->and($profile->getRawOriginal('provider_settings'))->toBeString()->not->toContain('postmark-pass');
});

it('does not let delayed sent events regress bounced recipients', function (): void {
    [, $recipient] = webhookRouteRecipient(EmailProviderType::Fake, ['webhook_secret' => 'provider-secret']);

    foreach ([['id' => 'bounce-first', 'event' => 'bounce'], ['id' => 'sent-late', 'event' => 'sent']] as $payload) {
        postSignedEmailStudioWebhook($this, 'route-token', webhookRouteJson([...$payload, 'message_id' => 'message-1']), 'provider-secret')->assertSuccessful();
    }

    expect($recipient->refresh()->status)->toBe(EmailRecipientStatus::Bounced);
});

it('stores a delivery once, acknowledges a redelivery as a duplicate and changes nothing on a forced replay', function (string $service): void {
    $delivery = webhookRouteDelivery($service);
    [, $recipient] = webhookRouteRecipient($delivery['provider'], $delivery['settings']);
    $second = EmailRecipient::factory()->for($recipient->message, 'message')->create([
        'email' => 'second@example.test',
        'normalized_email' => 'second@example.test',
        'email_hash' => hash('sha256', 'second@example.test'),
        'provider_message_id' => 'message-1',
        'status' => EmailRecipientStatus::Sent,
    ]);

    $delivery['send']($this)->assertStatus(Response::HTTP_ACCEPTED);
    $applied = webhookRouteState();

    expect(InboundWebhookEvent::query()->sole()->status)->toBe(InboundWebhookEventStatus::Processed)
        ->and($applied['events'])->toBe($delivery['events'])
        ->and(EmailSuppression::query()->count())->toBe($delivery['events'])
        ->and($recipient->refresh()->status)->toBe(EmailRecipientStatus::Bounced);

    if ($delivery['events'] === 2) {
        expect($second->refresh()->status)->toBe(EmailRecipientStatus::Bounced);
    }

    $delivery['send']($this)->assertOk()->assertJson(['ok' => true, 'duplicate' => true]);
    expect(webhookRouteState())->toBe($applied);

    expect(ReplayInboundWebhookEventAction::run(InboundWebhookEvent::query()->sole(), force: true))->toBe(InboundWebhookReplayOutcome::Queued)
        ->and(InboundWebhookEvent::query()->sole()->status)->toBe(InboundWebhookEventStatus::Processed)
        ->and(webhookRouteState())->toBe($applied)
        ->and(InboundWebhookEvent::query()->count())->toBe(1);
})->with(['fake', 'postmark', 'mailgun', 'resend', 'ses-batch']);

it('applies every supported event type twice with no change the second time', function (string $type): void {
    [, $recipient] = webhookRouteRecipient(EmailProviderType::Fake, ['webhook_secret' => 'provider-secret']);
    Queue::fake();

    postSignedEmailStudioWebhook($this, 'route-token', webhookRouteJson(['id' => 'twice-' . $type, 'event' => $type, 'message_id' => 'message-1']), 'provider-secret')
        ->assertStatus(Response::HTTP_ACCEPTED);

    $event = InboundWebhookEvent::query()->sole();
    $handler = new EmailStudioWebhookHandler;
    $handler->handle($event);
    $applied = webhookRouteState();
    $recipientAfterFirst = $recipient->refresh()->getAttributes();

    $handler->handle($event->refresh());

    expect(webhookRouteState())->toBe($applied)
        ->and($applied['events'])->toBe(1)
        ->and($recipient->refresh()->getAttributes())->toBe($recipientAfterFirst);
})->with(['sent', 'delivered', 'deferred', 'bounce', 'complained', 'unsubscribed', 'opened', 'clicked', 'replied', 'failed']);

it('rolls a part-applied event back so the retry applies its suppression', function (): void {
    [, $recipient] = webhookRouteRecipient(EmailProviderType::Fake, ['webhook_secret' => 'provider-secret']);
    Queue::fake();
    postSignedEmailStudioWebhook($this, 'route-token', webhookRouteJson(['id' => 'retry-bounce', 'event' => 'bounce', 'message_id' => 'message-1']), 'provider-secret')
        ->assertStatus(Response::HTTP_ACCEPTED);
    $event = InboundWebhookEvent::query()->sole();
    $suppression = new EmailSuppression;
    $connection = $suppression->getConnection();
    $table = $connection->getQueryGrammar()->wrapTable($suppression->getTable());
    $failed = false;
    $connection->beforeExecuting(static function (string $sql) use ($table, &$failed): void {
        if (! $failed && str_starts_with($sql, 'insert into ' . $table . ' ')) {
            $failed = true;

            throw new RuntimeException('Storage unavailable');
        }
    });

    expect(static fn () => (new EmailStudioWebhookHandler)->handle($event))->toThrow(RuntimeException::class, 'Storage unavailable')
        ->and(EmailEvent::query()->count())->toBe(0)
        ->and($recipient->refresh()->status)->toBe(EmailRecipientStatus::Sent);

    (new EmailStudioWebhookHandler)->handle($event);

    expect(EmailEvent::query()->count())->toBe(1)
        ->and($recipient->refresh()->status)->toBe(EmailRecipientStatus::Bounced)
        ->and(EmailSuppression::query()->where('email_hash', hash('sha256', 'reader@example.test'))->exists())->toBeTrue();
});

it('accepts SNS JSON labelled text/plain and confirms a subscription on the queue, harmlessly twice', function (): void {
    webhookRouteRecipient(EmailProviderType::Ses, ['sns_topic_arn' => WEBHOOK_ROUTE_TOPIC]);
    $signer = webhookRouteSnsSigner();
    $certUrl = 'https://sns.eu-west-1.amazonaws.com/route-subscription.pem';
    $subscribeUrl = 'https://sns.eu-west-1.amazonaws.com/?Action=ConfirmSubscription&Token=route';
    Http::fake([$certUrl => Http::response($signer['certificate']), $subscribeUrl => Http::response('confirmed')]);
    $message = [
        'Type' => 'SubscriptionConfirmation',
        'MessageId' => 'route-confirm',
        'TopicArn' => WEBHOOK_ROUTE_TOPIC,
        'Timestamp' => gmdate('Y-m-d\\TH:i:s.000\\Z'),
        'Message' => 'Confirm the subscription',
        'Token' => 'route-token',
        'SubscribeURL' => $subscribeUrl,
        'SignatureVersion' => '2',
        'SigningCertURL' => $certUrl,
    ];
    $message['Signature'] = $signer['sign']($message);

    postSnsRouteWebhook($this, json_encode($message, JSON_THROW_ON_ERROR))->assertStatus(Response::HTTP_ACCEPTED);
    Http::assertSent(static fn ($request): bool => $request->url() === $subscribeUrl);

    $event = InboundWebhookEvent::query()->sole();
    (new EmailStudioWebhookHandler)->handle($event);

    expect($event->type)->toBe('ses.SubscriptionConfirmation')
        ->and($event->status)->toBe(InboundWebhookEventStatus::Processed)
        ->and(EmailEvent::query()->count())->toBe(0);
});

it('exports and erases Core webhook events for a person, keeping events that are not yet processed', function (): void {
    webhookRouteRecipient(EmailProviderType::Fake, ['webhook_secret' => 'provider-secret']);
    postSignedEmailStudioWebhook($this, 'route-token', webhookRouteJson(['id' => 'privacy-done', 'event' => 'delivered', 'message_id' => 'message-1', 'recipient' => 'reader@example.test']), 'provider-secret')
        ->assertStatus(Response::HTTP_ACCEPTED);
    postSignedEmailStudioWebhook($this, 'route-token', webhookRouteJson(['id' => 'privacy-other', 'event' => 'delivered', 'recipient' => 'other@example.test']), 'provider-secret')
        ->assertStatus(Response::HTTP_ACCEPTED);
    Queue::fake();
    postSignedEmailStudioWebhook($this, 'route-token', webhookRouteJson(['id' => 'privacy-waiting', 'event' => 'bounce', 'message_id' => 'message-1', 'recipient' => 'reader@example.test']), 'provider-secret')
        ->assertStatus(Response::HTTP_ACCEPTED);
    $subject = PrivacySubject::forEmail('Reader@Example.test');

    $export = BuildEmailStudioPrivacyExportAction::run($subject);
    $exportedEvents = Arr::wrap(data_get($export, 'webhook_events'));
    $exportedIds = array_map(static fn (mixed $exported): string => is_array($exported) && is_string($exported['event_id'] ?? null) ? $exported['event_id'] : '', $exportedEvents);
    sort($exportedIds);

    expect($exportedIds)->toHaveCount(2)
        ->and(implode(' ', $exportedIds))->not->toContain('privacy-other')
        ->and(data_get($exportedEvents, '0.payload.body.recipient'))->toBe('reader@example.test');

    EraseEmailStudioPrivacyDataAction::run($subject);

    $remaining = [];

    foreach (InboundWebhookEvent::query()->get() as $webhookEvent) {
        $remaining[explode(':', $webhookEvent->event_id, 3)[2]] = $webhookEvent->status;
    }

    expect($remaining)->toBe([
        'privacy-other' => InboundWebhookEventStatus::Processed,
        'privacy-waiting' => InboundWebhookEventStatus::Received,
    ]);
});

const WEBHOOK_ROUTE_TOPIC = 'arn:aws:sns:eu-west-1:123:ses-events';

/**
 * @param  array<string, string>  $settings
 * @return array{0: EmailProfile, 1: EmailRecipient}
 */
function webhookRouteRecipient(EmailProviderType $provider, array $settings, string $token = 'route-token'): array
{
    $profile = EmailProfile::factory()->create([
        'provider' => $provider,
        'webhook_endpoint_token_hash' => hash('sha256', $token),
        'provider_settings' => $settings,
    ]);
    $message = EmailMessage::factory()->for($profile, 'profile')->create(['site_scope_key' => 'global']);
    $recipient = EmailRecipient::factory()->for($message, 'message')->create([
        'email' => 'reader@example.test',
        'normalized_email' => 'reader@example.test',
        'email_hash' => hash('sha256', 'reader@example.test'),
        'provider_message_id' => 'message-1',
        'site_scope_key' => 'global',
        'status' => EmailRecipientStatus::Sent,
    ]);

    return [$profile, $recipient];
}

/** @param array<string, mixed> $payload */
function webhookRouteJson(array $payload): string
{
    return json_encode($payload, JSON_THROW_ON_ERROR);
}

/** @return array{events: int, recipients: list<array<string, mixed>>, suppressions: list<array<string, mixed>>} */
function webhookRouteState(): array
{
    return [
        'events' => EmailEvent::query()->count(),
        'recipients' => array_values(EmailRecipient::query()->orderBy('id')->get()->map(static fn (EmailRecipient $recipient): array => $recipient->getAttributes())->all()),
        'suppressions' => array_values(EmailSuppression::query()->orderBy('id')->get()->map(static fn (EmailSuppression $suppression): array => $suppression->getAttributes())->all()),
    ];
}

/**
 * A permanent bounce from each provider, signed its own way. SES reports both recipients in one
 * notification; the others report one.
 *
 * @return array{provider: EmailProviderType, settings: array<string, string>, events: int, send: Closure(AbstractTestCase): TestResponse<Response>}
 */
function webhookRouteDelivery(string $service): array
{
    return match ($service) {
        'fake' => [
            'provider' => EmailProviderType::Fake,
            'settings' => ['webhook_secret' => 'provider-secret'],
            'events' => 1,
            'send' => static fn (AbstractTestCase $test): TestResponse => postSignedEmailStudioWebhook($test, 'route-token', webhookRouteJson(['id' => 'fake-bounce', 'event' => 'bounce', 'message_id' => 'message-1', 'recipient' => 'reader@example.test']), 'provider-secret'),
        ],
        'postmark' => [
            'provider' => EmailProviderType::Postmark,
            'settings' => ['webhook_username' => 'hook', 'webhook_password' => 'secret'],
            'events' => 1,
            'send' => static fn (AbstractTestCase $test): TestResponse => $test->call('POST', route('capell-email-studio.provider-events', ['token' => 'route-token']), server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('hook:secret'),
            ], content: webhookRouteJson(['RecordType' => 'Bounce', 'Type' => 'HardBounce', 'MessageID' => 'message-1', 'Email' => 'reader@example.test', 'BouncedAt' => '2026-11-16T09:00:00Z'])),
        ],
        'mailgun' => [
            'provider' => EmailProviderType::Mailgun,
            'settings' => ['webhook_signing_key' => 'mg-key'],
            'events' => 1,
            'send' => static function (AbstractTestCase $test): TestResponse {
                // Each Mailgun retry carries a fresh signature token; the event id stays the same.
                $timestamp = (string) now()->getTimestamp();
                $token = bin2hex(random_bytes(8));

                return $test->call('POST', route('capell-email-studio.provider-events', ['token' => 'route-token']), server: ['CONTENT_TYPE' => 'application/json'], content: webhookRouteJson([
                    'signature' => ['timestamp' => $timestamp, 'token' => $token, 'signature' => hash_hmac('sha256', $timestamp . $token, 'mg-key')],
                    'event-data' => ['id' => 'mg-bounce', 'event' => 'failed', 'severity' => 'permanent', 'timestamp' => (float) $timestamp, 'recipient' => 'reader@example.test', 'message' => ['headers' => ['message-id' => 'message-1']]],
                ]));
            },
        ],
        'resend' => [
            'provider' => EmailProviderType::Resend,
            'settings' => ['webhook_secret' => 'whsec_' . base64_encode('resend-key')],
            'events' => 1,
            'send' => static function (AbstractTestCase $test): TestResponse {
                $body = webhookRouteJson(['type' => 'email.bounced', 'created_at' => '2026-11-16T09:00:00Z', 'data' => ['email_id' => 'message-1', 'to' => ['reader@example.test'], 'bounce' => ['type' => 'Permanent']]]);
                $timestamp = (string) now()->getTimestamp();

                return $test->call('POST', route('capell-email-studio.provider-events', ['token' => 'route-token']), server: [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_SVIX_ID' => 'msg_route_bounce',
                    'HTTP_SVIX_TIMESTAMP' => $timestamp,
                    'HTTP_SVIX_SIGNATURE' => 'v1,' . base64_encode(hash_hmac('sha256', 'msg_route_bounce.' . $timestamp . '.' . $body, 'resend-key', true)),
                ], content: $body);
            },
        ],
        'ses-batch' => (static function (): array {
            $signer = webhookRouteSnsSigner();
            $certUrl = 'https://sns.eu-west-1.amazonaws.com/route-batch.pem';
            Http::fake([$certUrl => Http::response($signer['certificate'])]);
            $message = [
                'Type' => 'Notification',
                'MessageId' => 'sns-route-batch',
                'TopicArn' => WEBHOOK_ROUTE_TOPIC,
                'Timestamp' => gmdate('Y-m-d\\TH:i:s.000\\Z'),
                'Message' => webhookRouteJson(['eventType' => 'Bounce', 'mail' => ['messageId' => 'message-1'], 'bounce' => ['bounceType' => 'Permanent', 'bouncedRecipients' => [['emailAddress' => 'reader@example.test'], ['emailAddress' => 'second@example.test']]]]),
                'SignatureVersion' => '2',
                'SigningCertURL' => $certUrl,
            ];
            $message['Signature'] = $signer['sign']($message);
            $body = webhookRouteJson($message);

            return [
                'provider' => EmailProviderType::Ses,
                'settings' => ['sns_topic_arn' => WEBHOOK_ROUTE_TOPIC],
                'events' => 2,
                'send' => static fn (AbstractTestCase $test): TestResponse => postSnsRouteWebhook($test, $body),
            ];
        })(),
        default => throw new InvalidArgumentException('Unknown service ' . $service),
    };
}

/** @return TestResponse<Response> */
function postSnsRouteWebhook(AbstractTestCase $testCase, string $body): TestResponse
{
    // Amazon SNS posts its JSON labelled text/plain.
    return $testCase->call('POST', route('capell-email-studio.provider-events', ['token' => 'route-token']), server: ['CONTENT_TYPE' => 'text/plain; charset=UTF-8'], content: $body);
}

/**
 * @return array{certificate: string, sign: Closure(array<string, string>): string}
 */
function webhookRouteSnsSigner(): array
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
            $fields = ($message['Type'] ?? null) === 'Notification'
                ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
                : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
            $string = '';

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

/** @return TestResponse<Response> */
function postSignedEmailStudioWebhook(AbstractTestCase $testCase, string $token, string $body, string $secret, ?int $timestamp = null): TestResponse
{
    $timestamp ??= now()->getTimestamp();

    return $testCase->call(
        method: 'POST',
        uri: route('capell-email-studio.provider-events', ['token' => $token]),
        server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CAPELL_EMAIL_STUDIO_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_CAPELL_EMAIL_STUDIO_SIGNATURE' => hash_hmac('sha256', $timestamp . '.' . $body, $secret),
        ],
        content: $body,
    );
}
