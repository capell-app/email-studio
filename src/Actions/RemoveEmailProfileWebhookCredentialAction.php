<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Models\EmailProfile;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Removes one stored webhook credential. Provider events for the profile are rejected until a new one is saved.
 *
 * @method static EmailProfile run(EmailProfile $profile, string $key)
 */
final class RemoveEmailProfileWebhookCredentialAction
{
    use AsFake;
    use AsObject;

    public function handle(EmailProfile $profile, string $key): EmailProfile
    {
        AuthorizeEmailProfileSiteAction::run($profile->site_id);

        $settings = is_array($profile->provider_settings) ? $profile->provider_settings : [];

        if (in_array($key, $profile->provider->webhookSecretKeys(), true) && array_key_exists($key, $settings)) {
            unset($settings[$key]);
            $profile->forceFill(['provider_settings' => $settings])->save();
        }

        return $profile;
    }
}
