<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support\Providers;

use Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks;
use Capell\EmailStudio\Contracts\VerifiesProviderWebhooks;
use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Illuminate\Support\Facades\Cache;
use Override;

/** Sends through Laravel's Mailgun mailer and reads Mailgun's signed event webhooks. */
class MailgunEmailProviderAdapter extends SmtpEmailProviderAdapter implements TracksProcessedProviderWebhooks, VerifiesProviderWebhooks
{
    public function verifyWebhook(EmailProfile $profile, string $payload, array $headers): bool
    {
        $signingKey = $profile->provider_settings['webhook_signing_key'] ?? null;
        $body = json_decode($payload, true);
        $signature = is_array($body) && is_array($body['signature'] ?? null) ? $body['signature'] : [];
        $timestamp = $signature['timestamp'] ?? null;
        $token = $signature['token'] ?? null;
        $expected = $signature['signature'] ?? null;

        if (! is_string($signingKey) || $signingKey === '' || ! is_string($token) || ! is_string($expected)
            || (! is_string($timestamp) && ! is_int($timestamp)) || ! ProviderWebhookTimestamp::isFresh((int) $timestamp)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp . $token, $signingKey), $expected);
    }

    public function hasProcessedWebhook(array $payload): bool
    {
        $key = $this->nonceKey($payload);

        return $key !== null && Cache::has($key);
    }

    public function markWebhookProcessed(array $payload): void
    {
        $key = $this->nonceKey($payload);

        if ($key !== null) {
            Cache::put($key, true, now()->addSeconds(ProviderWebhookTimestamp::toleranceSeconds()));
        }
    }

    #[Override]
    public function normalizeWebhookPayload(array $payload, array $headers = []): ProviderWebhookEventData
    {
        $event = is_array($payload['event-data'] ?? null) ? $payload['event-data'] : [];
        $type = is_string($event['event'] ?? null) ? $event['event'] : '';
        $severity = is_string($event['severity'] ?? null) ? $event['severity'] : null;
        $messageId = data_get($event, 'message.headers.message-id');

        return new ProviderWebhookEventData(
            provider: 'mailgun',
            eventType: match ($type) {
                'accepted' => 'sent',
                'delivered' => 'delivered',
                // Mailgun reports every failure as `failed`; only a permanent one is a bounce.
                'failed' => $severity === 'temporary' ? 'deferred' : 'bounced',
                'rejected' => 'failed',
                'complained' => 'complained',
                'unsubscribed' => 'unsubscribed',
                'opened' => 'opened',
                'clicked' => 'clicked',
                default => 'ignored',
            },
            providerMessageId: is_string($messageId) ? $messageId : null,
            recipientEmail: is_string($event['recipient'] ?? null) ? $event['recipient'] : null,
            idempotencyKey: is_string($event['id'] ?? null) ? 'mailgun:' . $event['id'] : null,
            payload: $event,
            permanentBounce: $type === 'failed' ? $severity !== 'temporary' : null,
        );
    }

    #[Override]
    protected function mailerName(EmailMessage $message): ?string
    {
        $mailerName = $message->profile->provider_settings['mailer'] ?? 'mailgun';

        return is_string($mailerName) ? $mailerName : 'mailgun';
    }

    #[Override]
    protected function providerKey(): string
    {
        return 'mailgun';
    }

    /** @param array<string, mixed> $payload */
    private function nonceKey(array $payload): ?string
    {
        $token = data_get($payload, 'signature.token');

        return is_string($token) && $token !== '' ? 'capell-email-studio:mailgun-token:' . hash('sha256', $token) : null;
    }
}
