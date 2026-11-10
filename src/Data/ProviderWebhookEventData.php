<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Data;

use Spatie\LaravelData\Data;

class ProviderWebhookEventData extends Data
{
    /**
     * @param  string  $eventType  delivered, bounced, deferred, complained, unsubscribed, opened, clicked, replied, failed or sent; anything else is ignored
     * @param  bool|null  $permanentBounce  for a bounce, whether the provider says the address can never receive mail; null when it does not say
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $provider,
        public string $eventType,
        public ?string $providerMessageId = null,
        public ?string $recipientEmail = null,
        public ?string $idempotencyKey = null,
        public array $payload = [],
        public ?bool $permanentBounce = null,
    ) {}
}
