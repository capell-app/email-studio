<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Contracts;

use Capell\EmailStudio\Models\EmailProfile;

/**
 * A provider that signs its webhooks its own way. Adapters without this interface use
 * Capell's timestamped HMAC signature.
 */
interface VerifiesProviderWebhooks
{
    /**
     * @param  array<string, string>  $headers  lower-case header names
     */
    public function verifyWebhook(EmailProfile $profile, string $payload, array $headers): bool;
}
