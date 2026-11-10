<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Contracts;

use Capell\EmailStudio\Data\ProviderWebhookEventData;

/** A provider whose single webhook can report several recipients, such as one SES bounce. */
interface NormalizesProviderWebhookBatches
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @return list<ProviderWebhookEventData>
     */
    public function normalizeWebhookEvents(array $payload, array $headers = []): array;
}
