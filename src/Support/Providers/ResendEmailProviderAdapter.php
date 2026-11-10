<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support\Providers;

use Capell\EmailStudio\Contracts\VerifiesProviderWebhooks;
use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Override;

/** Sends through Laravel's Resend mailer and reads Resend's Svix-signed webhooks. */
class ResendEmailProviderAdapter extends SmtpEmailProviderAdapter implements VerifiesProviderWebhooks
{
    public function verifyWebhook(EmailProfile $profile, string $payload, array $headers): bool
    {
        $secret = $profile->provider_settings['webhook_secret'] ?? null;
        $id = $headers['svix-id'] ?? null;
        $timestamp = $headers['svix-timestamp'] ?? null;
        $signatures = $headers['svix-signature'] ?? null;

        if (! is_string($secret) || ! str_starts_with($secret, 'whsec_') || ! is_string($id) || ! is_string($signatures)
            || ! is_string($timestamp) || ! ctype_digit($timestamp) || ! ProviderWebhookTimestamp::isFresh((int) $timestamp)) {
            return false;
        }

        $key = base64_decode(substr($secret, 6), true);

        if ($key === false) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $payload, $key, true));

        // The header lists one or more space-separated `v1,<signature>` entries during key rotation.
        foreach (explode(' ', $signatures) as $entry) {
            [$version, $signature] = array_pad(explode(',', $entry, 2), 2, '');

            if ($version === 'v1' && hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    #[Override]
    public function normalizeWebhookPayload(array $payload, array $headers = []): ProviderWebhookEventData
    {
        $type = is_string($payload['type'] ?? null) ? $payload['type'] : '';
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $recipients = is_array($data['to'] ?? null) ? $data['to'] : [];
        $bounceType = data_get($data, 'bounce.type');

        return new ProviderWebhookEventData(
            provider: 'resend',
            eventType: match ($type) {
                'email.sent' => 'sent',
                'email.delivered' => 'delivered',
                'email.delivery_delayed' => 'deferred',
                'email.bounced' => 'bounced',
                'email.complained' => 'complained',
                'email.failed' => 'failed',
                'email.opened' => 'opened',
                'email.clicked' => 'clicked',
                default => 'ignored',
            },
            providerMessageId: is_string($data['email_id'] ?? null) ? $data['email_id'] : null,
            recipientEmail: is_string($recipients[0] ?? null) ? $recipients[0] : null,
            idempotencyKey: is_string($headers['svix-id'] ?? null) ? 'resend:' . $headers['svix-id'] : null,
            payload: $payload,
            // Resend names transient bounces; anything else it reports is permanent.
            permanentBounce: $type === 'email.bounced' ? $bounceType !== 'Transient' : null,
        );
    }

    #[Override]
    protected function mailerName(EmailMessage $message): ?string
    {
        $mailerName = $message->profile->provider_settings['mailer'] ?? 'resend';

        return is_string($mailerName) ? $mailerName : 'resend';
    }

    #[Override]
    protected function providerKey(): string
    {
        return 'resend';
    }
}
