<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Webhooks;

use Capell\Core\Contracts\Webhooks\InboundWebhookHandler;
use Capell\Core\Models\InboundWebhookEvent;
use Capell\EmailStudio\Actions\RecordProviderEventAction;
use Capell\EmailStudio\Contracts\NormalizesProviderWebhookBatches;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Support\EmailProviderRegistry;
use Capell\EmailStudio\Support\Providers\SesEmailProviderAdapter;
use Override;

/**
 * Records one stored provider event against its profile. Core may run it more than once (a
 * retry after a failure, or an operator's replay), so every effect is keyed: each recipient's
 * email event is unique per (profile, idempotency key), and its status and suppression are
 * applied in the same transaction as that event, never again once it exists. Confirming an SNS
 * subscription twice is harmless.
 */
final class EmailStudioWebhookHandler implements InboundWebhookHandler
{
    #[Override]
    public function handle(InboundWebhookEvent $event): void
    {
        $payload = $event->payload;
        $profileId = $payload['profile_id'] ?? null;
        $service = EmailProviderType::tryFrom(is_string($payload['service'] ?? null) ? $payload['service'] : '');
        $body = is_array($payload['body'] ?? null) ? $payload['body'] : [];
        $headers = array_filter(is_array($payload['headers'] ?? null) ? $payload['headers'] : [], is_string(...));
        $profile = is_int($profileId) ? EmailProfile::query()->find($profileId) : null;
        $registry = resolve(EmailProviderRegistry::class);

        // A deleted profile has nothing left to update.
        if (! $profile instanceof EmailProfile || ! $service instanceof EmailProviderType || ! in_array($service->value, $registry->supportedProviders(), true)) {
            return;
        }

        /** @var array<string, mixed> $body */
        /** @var array<string, string> $headers */
        $adapter = $registry->adapter($service);

        if ($adapter instanceof SesEmailProviderAdapter && ($body['Type'] ?? null) === EmailStudioWebhookProvider::SUBSCRIPTION_CONFIRMATION) {
            $adapter->confirmSubscription($body);

            return;
        }

        $events = $adapter instanceof NormalizesProviderWebhookBatches
            ? $adapter->normalizeWebhookEvents($body, $headers)
            : [$adapter->normalizeWebhookPayload($body, $headers)];

        foreach ($events as $eventData) {
            // The event's own time is the provider's, parsed when the webhook was received.
            RecordProviderEventAction::run($profile, $eventData, $event->occurred_at);
        }
    }
}
