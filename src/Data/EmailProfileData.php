<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Data;

use Capell\EmailStudio\Enums\EmailProviderType;
use SensitiveParameter;
use Spatie\LaravelData\Data;

final class EmailProfileData extends Data
{
    /**
     * @param  array<string, string|null>  $settings  Provider settings that may be shown back (for example the mailer name).
     * @param  array<string, string|null>  $secrets  Webhook credentials. A blank value keeps the stored one.
     */
    public function __construct(
        public string $name,
        public ?int $siteId,
        public EmailProviderType $provider,
        public string $fromEmail,
        public ?string $fromName,
        public ?string $replyToEmail,
        public ?string $replyToName,
        public bool $isDefault,
        public bool $trackOpens,
        public bool $trackClicks,
        public array $settings = [],
        #[SensitiveParameter]
        public array $secrets = [],
    ) {}
}
