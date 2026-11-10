<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Contracts\VerifiesProviderWebhooks;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Support\EmailProviderRegistry;
use Capell\EmailStudio\Support\Providers\ProviderWebhookTimestamp;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static bool run(EmailProfile $profile, string $payload, array<string, string> $headers)
 */
final class ValidateProviderWebhookSignatureAction
{
    use AsFake;
    use AsObject;

    /**
     * @param  array<string, string>  $headers  lower-case header names
     */
    public function handle(EmailProfile $profile, string $payload, array $headers): bool
    {
        $provider = $profile->provider;

        if ($provider === EmailProviderType::Postmark) {
            $username = $profile->provider_settings['webhook_username'] ?? null;
            $password = $profile->provider_settings['webhook_password'] ?? null;
            $signature = $headers['authorization'] ?? null;
            $expected = is_string($username) && is_string($password)
                ? 'Basic ' . base64_encode($username . ':' . $password)
                : null;

            return is_string($expected) && is_string($signature) && hash_equals($expected, $signature);
        }

        $adapter = in_array($provider->value, resolve(EmailProviderRegistry::class)->supportedProviders(), true)
            ? resolve(EmailProviderRegistry::class)->adapter($provider)
            : null;

        if ($adapter instanceof VerifiesProviderWebhooks) {
            return $adapter->verifyWebhook($profile, $payload, $headers);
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

        return hash_equals(hash_hmac('sha256', $timestamp . '.' . $payload, $secret), $signature);
    }
}
