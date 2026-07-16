<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Models\EmailProfile;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static bool run(EmailProfile $profile, string $payload, string|null $signature)
 */
final class ValidateProviderWebhookSignatureAction
{
    use AsFake;
    use AsObject;

    public function handle(EmailProfile $profile, string $payload, ?string $signature): bool
    {
        if ($profile->provider === EmailProviderType::Postmark) {
            $username = $profile->provider_settings['webhook_username'] ?? null;
            $password = $profile->provider_settings['webhook_password'] ?? null;
            $expected = is_string($username) && is_string($password)
                ? 'Basic ' . base64_encode($username . ':' . $password)
                : null;

            return is_string($expected) && is_string($signature) && hash_equals($expected, $signature);
        }

        $secret = $profile->provider_settings['webhook_secret'] ?? null;

        if (! is_string($secret) || $secret === '') {
            return false;
        }

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expectedSignature, $signature);
    }
}
