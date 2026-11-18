<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Webhooks;

use Capell\Core\Contracts\Webhooks\AcceptsTextPlainJsonWebhooks;
use Capell\Core\Data\Webhooks\InboundWebhookData;
use Capell\Core\Exceptions\InboundWebhookRejectedException;
use Capell\EmailStudio\Actions\RecordProviderEventAction;
use Capell\EmailStudio\Contracts\EmailProviderAdapter;
use Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches;
use Capell\EmailStudio\Contracts\VerifiesProviderWebhooks;
use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Support\EmailAddressNormalizer;
use Capell\EmailStudio\Support\EmailProviderRegistry;
use Capell\EmailStudio\Support\Providers\ProviderWebhookTimestamp;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;
use Override;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Receives provider events for every Email Studio profile through Core's webhook receiver.
 *
 * One provider serves every sending service because the endpoint belongs to a profile, not to a
 * service: the URL's token names the profile, and that profile's adapter checks the service's own
 * scheme, unchanged:
 *
 * - SES: Amazon SNS signature (versions 1 and 2) with a certificate fetched only from an
 *   `sns.<region>.amazonaws.com` host, plus the profile's topic ARN. SNS signs named fields
 *   inside the body rather than the raw bytes, so its adapter decodes the body to verify it.
 *   SNS posts JSON labelled `text/plain`, hence AcceptsTextPlainJsonWebhooks. The signed
 *   timestamp window is `sns_tolerance_seconds` (a day), because SNS retries with the
 *   original publish time.
 * - Resend: Svix-style `v1` signatures over `id.timestamp.body`, inside `webhook_tolerance_seconds`.
 * - Mailgun: HMAC of the signed timestamp and token, inside `webhook_tolerance_seconds`.
 * - Postmark: Basic auth only. Postmark signs nothing and sends no timestamp, so there is no
 *   replay window; replay protection is Core's dedupe on a hash of the body plus the unique
 *   (profile, idempotency key) on email events, which outlives Core's pruning.
 * - SMTP, Fake and custom adapters: Capell's HMAC-SHA256 of `timestamp.body`, inside
 *   `webhook_tolerance_seconds`.
 *
 * Event ids are namespaced by profile and service so two profiles never collide. One SES
 * notification can name several recipients; it is stored as one event, keyed by the SNS
 * message id that stays the same across SNS retries, and the handler records each recipient
 * under its own idempotency key.
 */
final class EmailStudioWebhookProvider implements AcceptsTextPlainJsonWebhooks
{
    public const string KEY = 'email-studio';

    public const string SUBSCRIPTION_CONFIRMATION = 'SubscriptionConfirmation';

    /** Raw provider event types the handler acts on, per service. Everything else is stored as ignored. */
    private const array HANDLED_TYPES = [
        'ses' => [self::SUBSCRIPTION_CONFIRMATION, 'Send', 'Delivery', 'Bounce', 'Complaint', 'DeliveryDelay', 'Reject', 'Open', 'Click', 'Subscription'],
        'resend' => ['email.sent', 'email.delivered', 'email.delivery_delayed', 'email.bounced', 'email.complained', 'email.failed', 'email.opened', 'email.clicked'],
        'mailgun' => ['accepted', 'delivered', 'failed', 'rejected', 'complained', 'unsubscribed', 'opened', 'clicked'],
        'postmark' => ['delivery', 'bounce', 'spamcomplaint', 'subscriptionchange', 'open', 'click'],
    ];

    /** Headers an adapter reads when it normalises an event; nothing else is stored. */
    private const array STORED_HEADERS = ['svix-id'];

    #[Override]
    public function key(): string
    {
        return self::KEY;
    }

    #[Override]
    public function verify(Request $request): InboundWebhookData
    {
        $token = $request->route('token');
        $profile = is_string($token) && $token !== ''
            ? EmailProfile::query()->where('webhook_endpoint_token_hash', hash('sha256', $token))->first()
            : null;

        if (! $profile instanceof EmailProfile) {
            // An unknown endpoint is a 404, as before, so the provider stops retrying a URL that was replaced.
            throw new HttpResponseException(new JsonResponse(['ok' => false], Response::HTTP_NOT_FOUND));
        }

        $service = $profile->provider;
        $registry = resolve(EmailProviderRegistry::class);

        throw_unless(in_array($service->value, $registry->supportedProviders(), true), InboundWebhookRejectedException::because(InboundWebhookRejectedException::REASON_SIGNATURE, 'the profile has no registered provider adapter'));

        $adapter = $registry->adapter($service);
        $headers = $this->headers($request);
        $body = $request->getContent();

        throw_unless($this->signatureIsValid($adapter, $profile, $body, $headers), InboundWebhookRejectedException::because(InboundWebhookRejectedException::REASON_SIGNATURE, 'the provider signature did not verify'));

        try {
            $payload = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InboundWebhookRejectedException::because(InboundWebhookRejectedException::REASON_MALFORMED, 'the body is not valid JSON');
        }

        throw_unless(is_array($payload), InboundWebhookRejectedException::because(InboundWebhookRejectedException::REASON_MALFORMED, 'the body is not a JSON object'));

        /** @var array<string, mixed> $payload */
        $storedHeaders = array_intersect_key($headers, array_flip(self::STORED_HEADERS));

        return new InboundWebhookData(
            eventId: sprintf('%d:%s:%s', $profile->id, $service->value, $this->providerEventId($service, $payload, $storedHeaders, $body)),
            type: $service->value . '.' . $this->rawType($service, $payload),
            occurredAt: $this->occurredAt($service, $payload),
            payload: [
                'profile_id' => $profile->id,
                'service' => $service->value,
                'headers' => $storedHeaders,
                'body' => $payload,
                // Lets privacy export and erasure find this event without the adapter.
                'recipient_hashes' => $this->recipientHashes($adapter, $service, $payload, $storedHeaders),
            ],
        );
    }

    #[Override]
    public function handlerFor(string $type): ?string
    {
        [$service, $rawType] = array_pad(explode('.', $type, 2), 2, '');

        $handled = match ($service) {
            EmailProviderType::Ses->value, EmailProviderType::Resend->value, EmailProviderType::Mailgun->value, EmailProviderType::Postmark->value => in_array($rawType, self::HANDLED_TYPES[$service], true),
            EmailProviderType::Smtp->value, EmailProviderType::Fake->value => RecordProviderEventAction::recognises($rawType),
            default => false,
        };

        return $handled ? EmailStudioWebhookHandler::class : null;
    }

    /** @param array<string, string> $headers */
    private function signatureIsValid(EmailProviderAdapter $adapter, EmailProfile $profile, string $body, array $headers): bool
    {
        if ($adapter instanceof VerifiesProviderWebhooks) {
            return $adapter->verifyWebhook($profile, $body, $headers);
        }

        $secret = $profile->provider_settings['webhook_secret'] ?? null;
        $signature = $headers['x-capell-email-studio-signature'] ?? null;
        $timestamp = $headers['x-capell-email-studio-timestamp'] ?? null;

        if (! is_string($secret) || $secret === '' || ! is_string($signature) || $signature === '') {
            return false;
        }

        // The signature covers the timestamp, so a captured request stops working once it is stale.
        if (! is_string($timestamp) || ! ctype_digit($timestamp) || ! ProviderWebhookTimestamp::isFresh((int) $timestamp)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp . '.' . $body, $secret), $signature);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function providerEventId(EmailProviderType $service, array $payload, array $headers, string $body): string
    {
        $id = match ($service) {
            // The SNS message id is the same on every SNS retry of one notification.
            EmailProviderType::Ses => $payload['MessageId'] ?? null,
            EmailProviderType::Resend => $headers['svix-id'] ?? null,
            EmailProviderType::Mailgun => data_get($payload, 'event-data.id'),
            // Postmark sends no delivery id and retries the same body.
            EmailProviderType::Postmark => null,
            EmailProviderType::Smtp, EmailProviderType::Fake => $payload['id'] ?? null,
        };

        return is_string($id) && $id !== '' && mb_strlen($id) <= 128 ? $id : hash('sha256', $body);
    }

    /** @param array<string, mixed> $payload */
    private function rawType(EmailProviderType $service, array $payload): string
    {
        $type = match ($service) {
            EmailProviderType::Ses => $this->sesType($payload),
            EmailProviderType::Resend => $payload['type'] ?? null,
            EmailProviderType::Mailgun => data_get($payload, 'event-data.event'),
            EmailProviderType::Postmark => is_string($payload['RecordType'] ?? null) ? mb_strtolower($payload['RecordType']) : null,
            EmailProviderType::Smtp => $payload['event'] ?? 'sent',
            EmailProviderType::Fake => $payload['event'] ?? 'delivered',
        };

        return is_string($type) && $type !== '' ? mb_substr($type, 0, 150) : 'unknown';
    }

    /** @param array<string, mixed> $payload */
    private function sesType(array $payload): ?string
    {
        $type = $payload['Type'] ?? null;

        if ($type !== 'Notification') {
            return is_string($type) ? $type : null;
        }

        $message = is_string($payload['Message'] ?? null) ? json_decode($payload['Message'], true) : null;
        $eventType = is_array($message) ? ($message['eventType'] ?? $message['notificationType'] ?? null) : null;

        return is_string($eventType) ? $eventType : null;
    }

    /** @param array<string, mixed> $payload */
    private function occurredAt(EmailProviderType $service, array $payload): CarbonImmutable
    {
        $value = match ($service) {
            EmailProviderType::Ses => $payload['Timestamp'] ?? null,
            EmailProviderType::Resend => $payload['created_at'] ?? null,
            EmailProviderType::Mailgun => data_get($payload, 'event-data.timestamp'),
            EmailProviderType::Postmark => $payload['DeliveredAt'] ?? $payload['BouncedAt'] ?? $payload['ReceivedAt'] ?? $payload['ChangedAt'] ?? null,
            EmailProviderType::Smtp, EmailProviderType::Fake => null,
        };

        try {
            return match (true) {
                is_int($value), is_float($value) => CarbonImmutable::createFromTimestamp($value),
                is_string($value) && $value !== '' => CarbonImmutable::parse($value),
                default => CarbonImmutable::now(),
            };
        } catch (Throwable) {
            return CarbonImmutable::now();
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @return list<string>
     */
    private function recipientHashes(EmailProviderAdapter $adapter, EmailProviderType $service, array $payload, array $headers): array
    {
        if ($service === EmailProviderType::Ses && ($payload['Type'] ?? null) !== 'Notification') {
            return [];
        }

        $events = $adapter instanceof NormalizesProviderWebhookBatches
            ? $adapter->normalizeWebhookEvents($payload, $headers)
            : [$adapter->normalizeWebhookPayload($payload, $headers)];
        $normalizer = new EmailAddressNormalizer;
        $hashes = [];

        foreach ($events as $event) {
            if ($event instanceof ProviderWebhookEventData && is_string($event->recipientEmail) && $event->recipientEmail !== '') {
                $hashes[] = $normalizer->hash($event->recipientEmail);
            }
        }

        return array_values(array_unique($hashes));
    }

    /** @return array<string, string> lower-case header names */
    private function headers(Request $request): array
    {
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $value = $values[0] ?? null;

            if (is_string($value)) {
                $headers[mb_strtolower($name)] = $value;
            }
        }

        return $headers;
    }
}
