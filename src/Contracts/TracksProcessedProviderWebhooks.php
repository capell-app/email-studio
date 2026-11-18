<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Contracts;

/**
 * @deprecated Email Studio no longer consults this contract. Provider webhooks are received by
 * Core's inbound webhook receiver, which stores each delivery once per provider event id and
 * ignores a redelivery or replay. The interface remains so an adapter that implements it still
 * loads; remove the implementation, and this interface goes in the next major release.
 */
interface TracksProcessedProviderWebhooks
{
    /** @param array<string, mixed> $payload */
    public function hasProcessedWebhook(array $payload): bool;

    /** @param array<string, mixed> $payload */
    public function markWebhookProcessed(array $payload): void;
}
