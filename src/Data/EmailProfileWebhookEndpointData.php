<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Data;

use SensitiveParameter;
use Spatie\LaravelData\Data;

/**
 * The only moment a webhook endpoint token exists in plain text. Only its hash is stored.
 */
final class EmailProfileWebhookEndpointData extends Data
{
    public function __construct(
        #[SensitiveParameter]
        public string $token,
        public string $url,
    ) {}
}
