<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support\Providers;

use Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches;
use Capell\EmailStudio\Contracts\TracksProcessedProviderWebhooks;
use Capell\EmailStudio\Contracts\VerifiesProviderWebhooks;
use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Override;

/**
 * Sends through Laravel's SES mailer and reads SES events delivered by Amazon SNS. Each
 * SNS message is verified against Amazon's signing certificate and the configured topic.
 */
class SesEmailProviderAdapter extends SmtpEmailProviderAdapter implements NormalizesProviderWebhookBatches, TracksProcessedProviderWebhooks, VerifiesProviderWebhooks
{
    private const array SIGNED_NOTIFICATION_KEYS = ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'];

    private const array SIGNED_SUBSCRIPTION_KEYS = ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

    public function verifyWebhook(EmailProfile $profile, string $payload, array $headers): bool
    {
        $message = json_decode($payload, true);
        $topicArn = $profile->provider_settings['sns_topic_arn'] ?? null;

        if (! is_array($message) || ! is_string($topicArn) || $topicArn === '' || ($message['TopicArn'] ?? null) !== $topicArn) {
            return false;
        }

        $certificate = $this->certificate($message['SigningCertURL'] ?? null);
        $signature = is_string($message['Signature'] ?? null) ? base64_decode($message['Signature'], true) : false;
        $timestamp = is_string($message['Timestamp'] ?? null) ? strtotime($message['Timestamp']) : false;
        $algorithm = match ($message['SignatureVersion'] ?? null) {
            '1' => OPENSSL_ALGO_SHA1,
            '2' => OPENSSL_ALGO_SHA256,
            default => null,
        };

        if ($certificate === null || $signature === false || $algorithm === null || $timestamp === false || ! ProviderWebhookTimestamp::isFreshForSns($timestamp)) {
            return false;
        }

        // openssl reports malformed input as a PHP warning; it is a failed verification here.
        return rescue(fn (): bool => openssl_verify($this->stringToSign($message), $signature, $certificate, $algorithm) === 1, false, report: false);
    }

    public function hasProcessedWebhook(array $payload): bool
    {
        $key = $this->messageKey($payload);

        return $key !== null && Cache::has($key);
    }

    public function markWebhookProcessed(array $payload): void
    {
        $key = $this->messageKey($payload);

        if ($key !== null) {
            Cache::put($key, true, now()->addSeconds(ProviderWebhookTimestamp::snsToleranceSeconds()));
        }
    }

    #[Override]
    public function normalizeWebhookPayload(array $payload, array $headers = []): ProviderWebhookEventData
    {
        return $this->normalizeWebhookEvents($payload, $headers)[0]
            ?? new ProviderWebhookEventData(provider: 'ses', eventType: 'ignored', payload: $payload);
    }

    public function normalizeWebhookEvents(array $payload, array $headers = []): array
    {
        if (($payload['Type'] ?? null) === 'SubscriptionConfirmation') {
            // The signature and topic were verified before this point, so confirming is safe.
            $subscribeUrl = $payload['SubscribeURL'] ?? null;

            if (is_string($subscribeUrl) && $this->isAmazonUrl($subscribeUrl)) {
                Http::timeout(10)->withoutRedirecting()->get($subscribeUrl);
            }

            return [];
        }

        $event = is_string($payload['Message'] ?? null) ? json_decode($payload['Message'], true) : null;

        if (! is_array($event)) {
            return [];
        }

        $type = $event['eventType'] ?? $event['notificationType'] ?? null;
        $messageId = data_get($event, 'mail.messageId');
        $bounceType = data_get($event, 'bounce.bounceType');
        [$eventType, $recipients] = match ($type) {
            'Send' => ['sent', data_get($event, 'mail.destination', [])],
            'Delivery' => ['delivered', data_get($event, 'delivery.recipients', [])],
            'Bounce' => ['bounced', $this->addresses(data_get($event, 'bounce.bouncedRecipients'))],
            'Complaint' => ['complained', $this->addresses(data_get($event, 'complaint.complainedRecipients'))],
            'DeliveryDelay' => ['deferred', $this->addresses(data_get($event, 'deliveryDelay.delayedRecipients'))],
            'Reject' => ['failed', data_get($event, 'mail.destination', [])],
            'Open' => ['opened', data_get($event, 'mail.destination', [])],
            'Click' => ['clicked', data_get($event, 'mail.destination', [])],
            'Subscription' => ['unsubscribed', data_get($event, 'mail.destination', [])],
            default => ['ignored', []],
        };

        $events = [];

        foreach (is_array($recipients) ? $recipients : [] as $recipient) {
            if (! is_string($recipient) || $recipient === '') {
                continue;
            }

            $events[] = new ProviderWebhookEventData(
                provider: 'ses',
                eventType: $eventType,
                providerMessageId: is_string($messageId) ? $messageId : null,
                recipientEmail: $recipient,
                idempotencyKey: is_string($payload['MessageId'] ?? null) ? 'ses:' . $payload['MessageId'] . ':' . hash('sha256', mb_strtolower($recipient)) : null,
                payload: $event,
                // SES calls a bounce Permanent, Transient or Undetermined; only Permanent stops mail.
                permanentBounce: $type === 'Bounce' ? $bounceType === 'Permanent' : null,
            );
        }

        return $events;
    }

    #[Override]
    protected function mailerName(EmailMessage $message): ?string
    {
        $mailerName = $message->profile->provider_settings['mailer'] ?? 'ses';

        return is_string($mailerName) ? $mailerName : 'ses';
    }

    #[Override]
    protected function providerKey(): string
    {
        return 'ses';
    }

    /** @param array<string, mixed> $message */
    private function stringToSign(array $message): string
    {
        $keys = ($message['Type'] ?? null) === 'Notification' ? self::SIGNED_NOTIFICATION_KEYS : self::SIGNED_SUBSCRIPTION_KEYS;
        $signed = '';

        foreach ($keys as $key) {
            if (is_string($message[$key] ?? null)) {
                $signed .= $key . "\n" . $message[$key] . "\n";
            }
        }

        return $signed;
    }

    private function certificate(mixed $url): ?string
    {
        if (! is_string($url) || ! $this->isAmazonUrl($url) || ! str_ends_with((string) parse_url($url, PHP_URL_PATH), '.pem')) {
            return null;
        }

        $key = 'capell-email-studio:sns-certificate:' . hash('sha256', $url);
        $cached = Cache::get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        // Only a valid certificate is cached, so one failed fetch never blocks a day of events.
        $response = Http::timeout(10)->withoutRedirecting()->get($url);
        $certificate = $response->successful() ? $response->body() : '';

        if ($certificate === '' || ! rescue(static fn (): bool => openssl_x509_read($certificate) !== false, false, report: false)) {
            return null;
        }

        Cache::put($key, $certificate, now()->addDay());

        return $certificate;
    }

    /** @param array<string, mixed> $payload */
    private function messageKey(array $payload): ?string
    {
        $id = $payload['MessageId'] ?? null;

        return is_string($id) && $id !== '' ? 'capell-email-studio:sns-message:' . hash('sha256', $id) : null;
    }

    /** @return list<mixed> */
    private function addresses(mixed $recipients): array
    {
        if (! is_array($recipients)) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $recipient): mixed => is_array($recipient) ? ($recipient['emailAddress'] ?? null) : null,
            $recipients,
        ));
    }

    private function isAmazonUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return parse_url($url, PHP_URL_SCHEME) === 'https'
            && is_string($host)
            && preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/', $host) === 1;
    }
}
