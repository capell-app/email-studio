<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support\Providers;

use Capell\EmailStudio\Contracts\VerifiesProviderWebhooks;
use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Override;

/**
 * Sends through Laravel's Postmark mailer and reads Postmark's webhooks. Postmark authenticates
 * a webhook only with the Basic-auth credentials configured on it: it signs nothing and sends no
 * timestamp, so there is no replay window. A replayed delivery is stopped by Core's dedupe on a
 * hash of the body and, after Core prunes its events, by the unique idempotency key on each
 * email event.
 */
class PostmarkEmailProviderAdapter extends SmtpEmailProviderAdapter implements VerifiesProviderWebhooks
{
    /** Bounce types after which Postmark will not deliver to the address again. */
    private const array PERMANENT_BOUNCE_TYPES = ['HardBounce', 'BadEmailAddress', 'ManuallyDeactivated'];

    /** Bounce records that report something other than a failed delivery. */
    private const array NON_FAILURE_BOUNCE_TYPES = ['AutoResponder', 'Subscribe', 'OpenRelayTest', 'ChallengeVerification', 'VirusNotification'];

    public function verifyWebhook(EmailProfile $profile, string $payload, array $headers): bool
    {
        $username = $profile->provider_settings['webhook_username'] ?? null;
        $password = $profile->provider_settings['webhook_password'] ?? null;
        $authorization = $headers['authorization'] ?? null;

        if (! is_string($username) || $username === '' || ! is_string($password) || $password === '' || ! is_string($authorization)) {
            return false;
        }

        return hash_equals('Basic ' . base64_encode($username . ':' . $password), $authorization);
    }

    public function normalizeWebhookPayload(array $payload, array $headers = []): ProviderWebhookEventData
    {
        $payloadRecordType = $payload['RecordType'] ?? null;
        $recordType = mb_strtolower(is_string($payloadRecordType) ? $payloadRecordType : '');
        $bounceType = is_string($payload['Type'] ?? null) ? $payload['Type'] : null;
        $permanentBounce = null;

        if ($recordType === 'bounce') {
            // Postmark marks an address Inactive when it will never accept mail again.
            $permanentBounce = ($payload['Inactive'] ?? null) === true
                || in_array($bounceType, self::PERMANENT_BOUNCE_TYPES, true);
        }

        $eventType = match ($recordType) {
            'delivery' => 'delivered',
            'bounce' => match (true) {
                $bounceType === 'Unsubscribe' => 'unsubscribed',
                in_array($bounceType, self::NON_FAILURE_BOUNCE_TYPES, true) => 'ignored',
                default => 'bounced',
            },
            'spamcomplaint' => 'complained',
            'subscriptionchange' => ($payload['SuppressSending'] ?? null) === true ? 'unsubscribed' : 'ignored',
            'open' => 'opened',
            'click' => 'clicked',
            default => 'ignored',
        };

        return new ProviderWebhookEventData(
            provider: 'postmark',
            eventType: $eventType,
            providerMessageId: is_string($payload['MessageID'] ?? null) ? $payload['MessageID'] : null,
            recipientEmail: is_string($payload['Recipient'] ?? null) ? $payload['Recipient'] : (is_string($payload['Email'] ?? null) ? $payload['Email'] : null),
            idempotencyKey: hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
            payload: $payload,
            permanentBounce: $permanentBounce,
        );
    }

    #[Override]
    protected function mailerName(EmailMessage $message): ?string
    {
        $mailerName = $message->profile->provider_settings['mailer'] ?? 'postmark';

        return is_string($mailerName) ? $mailerName : 'postmark';
    }

    #[Override]
    protected function providerKey(): string
    {
        return 'postmark';
    }
}
