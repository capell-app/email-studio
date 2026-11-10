<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Contracts;

/**
 * A provider whose signed webhook can be replayed within its freshness window. The controller asks
 * before recording and marks a delivery only after its events are stored, so a provider retry after
 * a failure is still processed while a replay of a processed delivery is ignored.
 */
interface TracksProcessedProviderWebhooks
{
    /** @param array<string, mixed> $payload */
    public function hasProcessedWebhook(array $payload): bool;

    /** @param array<string, mixed> $payload */
    public function markWebhookProcessed(array $payload): void;
}
