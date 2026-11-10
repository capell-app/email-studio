<?php

declare(strict_types=1);

use Capell\EmailStudio\Enums\EmailEventType;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\Tests\AbstractTestCase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

it('throttles provider webhook events', function (): void {
    $route = Route::getRoutes()->getByName('capell-email-studio.provider-events');

    throw_if($route === null, RuntimeException::class, 'Expected email provider events route to be registered.');

    expect($route->gatherMiddleware())->toContain('throttle:capell-email-studio-provider-events');
});

it('records provider webhooks and updates matching recipients', function (): void {
    $token = 'provider-token';
    $profile = EmailProfile::factory()->create([
        'provider' => EmailProviderType::Fake,
        'webhook_endpoint_token_hash' => hash('sha256', $token),
        'provider_settings' => ['webhook_secret' => 'provider-secret'],
    ]);
    $message = EmailMessage::factory()->for($profile, 'profile')->create();
    $recipient = EmailRecipient::factory()->for($message, 'message')->create([
        'email' => 'buyer@example.test',
        'normalized_email' => 'buyer@example.test',
        'email_hash' => hash('sha256', 'buyer@example.test'),
        'provider_message_id' => 'provider-message-1',
        'status' => EmailRecipientStatus::Sent,
    ]);

    $payload = [
        'id' => 'provider-event-1',
        'event' => 'delivered',
        'message_id' => 'provider-message-1',
        'recipient' => 'buyer@example.test',
    ];
    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    postSignedEmailStudioWebhook($this, $token, $body, 'provider-secret')->assertOk();

    $event = EmailEvent::query()->firstOrFail();
    $recipient->refresh();

    expect($event->email_profile_id)->toBe($profile->getKey())
        ->and($event->email_message_id)->toBe($message->getKey())
        ->and($event->email_recipient_id)->toBe($recipient->getKey())
        ->and($event->type)->toBe(EmailEventType::Delivered)
        ->and($recipient->status)->toBe(EmailRecipientStatus::Delivered)
        ->and($recipient->delivered_at)->not->toBeNull();
});

it('keeps provider webhook event ingestion idempotent per profile', function (): void {
    $token = 'idempotent-provider-token';
    $profile = EmailProfile::factory()->create([
        'provider' => EmailProviderType::Fake,
        'webhook_endpoint_token_hash' => hash('sha256', $token),
        'provider_settings' => ['webhook_secret' => 'provider-secret'],
    ]);
    $message = EmailMessage::factory()->for($profile, 'profile')->create();
    EmailRecipient::factory()->for($message, 'message')->create([
        'provider_message_id' => 'provider-message-2',
    ]);
    $payload = [
        'id' => 'provider-event-2',
        'event' => 'bounce',
        'message_id' => 'provider-message-2',
    ];
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    postSignedEmailStudioWebhook($this, $token, $body, 'provider-secret')->assertOk();
    postSignedEmailStudioWebhook($this, $token, $body, 'provider-secret')->assertOk();

    expect(EmailEvent::query()->where('email_profile_id', $profile->getKey())->count())->toBe(1);
});

it('suppresses recipients automatically after provider bounce events', function (): void {
    $token = 'bounce-provider-token';
    $profile = EmailProfile::factory()->create([
        'provider' => EmailProviderType::Fake,
        'webhook_endpoint_token_hash' => hash('sha256', $token),
        'provider_settings' => ['webhook_secret' => 'provider-secret'],
    ]);
    $message = EmailMessage::factory()->for($profile, 'profile')->create([
        'site_scope_key' => 'global',
    ]);
    $recipient = EmailRecipient::factory()->for($message, 'message')->create([
        'email' => 'bounce@example.test',
        'normalized_email' => 'bounce@example.test',
        'email_hash' => hash('sha256', 'bounce@example.test'),
        'provider_message_id' => 'provider-message-3',
        'site_scope_key' => 'global',
    ]);

    $payload = [
        'id' => 'provider-event-bounce',
        'event' => 'bounce',
        'message_id' => 'provider-message-3',
    ];
    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    postSignedEmailStudioWebhook($this, $token, $body, 'provider-secret')->assertOk();

    $recipient->refresh();

    expect($recipient->status)->toBe(EmailRecipientStatus::Bounced)
        ->and(EmailSuppression::query()->where('email_hash', hash('sha256', 'bounce@example.test'))->exists())->toBeTrue();
});

it('rejects provider webhooks with unknown endpoint tokens', function (): void {
    $this->postJson(route('capell-email-studio.provider-events', ['token' => 'missing-token']), [
        'id' => 'provider-event-3',
        'event' => 'delivered',
    ])->assertNotFound();
});

it('rejects provider webhooks when the matching profile has no webhook secret', function (): void {
    $token = 'unsigned-provider-token';
    EmailProfile::factory()->create([
        'provider' => EmailProviderType::Fake,
        'webhook_endpoint_token_hash' => hash('sha256', $token),
        'provider_settings' => [],
    ]);

    $this->postJson(route('capell-email-studio.provider-events', ['token' => $token]), [
        'id' => 'provider-event-unsigned',
        'event' => 'delivered',
    ])->assertUnauthorized();
});

it('requires webhook signatures when the profile has a webhook secret', function (): void {
    $token = 'signed-provider-token';
    EmailProfile::factory()->create([
        'provider' => EmailProviderType::Fake,
        'webhook_endpoint_token_hash' => hash('sha256', $token),
        'provider_settings' => ['webhook_secret' => 'provider-secret'],
    ]);
    $payload = [
        'id' => 'provider-event-4',
        'event' => 'delivered',
    ];
    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    $this->postJson(route('capell-email-studio.provider-events', ['token' => $token]), $payload)
        ->assertUnauthorized();

    postSignedEmailStudioWebhook($this, $token, $body, 'provider-secret')->assertOk();
});

it('verifies and normalizes provider-native Postmark webhooks', function (): void {
    $token = 'postmark-token';
    $profile = EmailProfile::factory()->create([
        'provider' => EmailProviderType::Postmark,
        'webhook_endpoint_token_hash' => hash('sha256', $token),
        'provider_settings' => ['webhook_username' => 'postmark-user', 'webhook_password' => 'postmark-pass'],
    ]);
    $message = EmailMessage::factory()->for($profile, 'profile')->create();
    $recipient = EmailRecipient::factory()->for($message, 'message')->create([
        'provider_message_id' => 'postmark-message-1',
        'status' => EmailRecipientStatus::Sent,
    ]);
    $payload = ['RecordType' => 'Delivery', 'MessageID' => 'postmark-message-1', 'Recipient' => $recipient->email, 'DeliveredAt' => '2026-07-12T09:00:00Z'];

    $this->withHeader('Authorization', 'Basic ' . base64_encode('postmark-user:postmark-pass'))
        ->postJson(route('capell-email-studio.provider-events', ['token' => $token]), $payload)
        ->assertOk();

    expect($recipient->refresh()->status)->toBe(EmailRecipientStatus::Delivered)
        ->and(EmailEvent::query()->firstOrFail()->type)->toBe(EmailEventType::Delivered)
        ->and((string) $profile->getRawOriginal('provider_settings'))->not->toContain('postmark-pass')
        ->and($recipient->getRawOriginal('email'))->not->toBe($recipient->email);
});

it('does not let delayed sent events regress bounced recipients', function (): void {
    $token = 'precedence-token';
    $profile = EmailProfile::factory()->create([
        'provider' => EmailProviderType::Fake,
        'webhook_endpoint_token_hash' => hash('sha256', $token),
        'provider_settings' => ['webhook_secret' => 'provider-secret'],
    ]);
    $message = EmailMessage::factory()->for($profile, 'profile')->create();
    $recipient = EmailRecipient::factory()->for($message, 'message')->create(['provider_message_id' => 'precedence-message']);

    foreach ([['id' => 'bounce-first', 'event' => 'bounce'], ['id' => 'sent-late', 'event' => 'sent']] as $payload) {
        $payload['message_id'] = 'precedence-message';
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        postSignedEmailStudioWebhook($this, $token, $body, 'provider-secret')->assertOk();
    }

    expect($recipient->refresh()->status)->toBe(EmailRecipientStatus::Bounced);
});

/**
 * @return TestResponse<Response>
 */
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
