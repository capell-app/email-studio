<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support\Providers;

use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Models\EmailMessage;
use Override;

class PostmarkEmailProviderAdapter extends SmtpEmailProviderAdapter
{
    public function normalizeWebhookPayload(array $payload, array $headers = []): ProviderWebhookEventData
    {
        $payloadRecordType = $payload['RecordType'] ?? 'sent';
        $recordType = mb_strtolower(is_string($payloadRecordType) ? $payloadRecordType : 'sent');
        $eventType = match ($recordType) {
            'delivery' => 'delivered',
            'bounce' => 'bounced',
            'spamcomplaint' => 'complained',
            'open' => 'opened',
            'click' => 'clicked',
            default => $recordType,
        };

        return new ProviderWebhookEventData(
            provider: 'postmark',
            eventType: $eventType,
            providerMessageId: is_string($payload['MessageID'] ?? null) ? $payload['MessageID'] : null,
            recipientEmail: is_string($payload['Recipient'] ?? null) ? $payload['Recipient'] : (is_string($payload['Email'] ?? null) ? $payload['Email'] : null),
            idempotencyKey: hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
            payload: $payload,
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
