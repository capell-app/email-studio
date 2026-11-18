<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Data\EmailProfileData;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Models\EmailProfile;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static EmailProfile run(EmailProfile|null $profile, EmailProfileData $data)
 */
final class SaveEmailProfileAction
{
    use AsFake;
    use AsObject;

    public function handle(?EmailProfile $profile, EmailProfileData $data): EmailProfile
    {
        if ($profile instanceof EmailProfile) {
            AuthorizeEmailProfileSiteAction::run($profile->site_id);
        }

        AuthorizeEmailProfileSiteAction::run($data->siteId);

        return DB::transaction(function () use ($profile, $data): EmailProfile {
            $profile ??= new EmailProfile;

            $profile->fill([
                'name' => $data->name,
                'site_id' => $data->siteId,
                'site_scope_key' => $this->siteScopeKey($profile, $data),
                'provider' => $data->provider,
                'from_email' => $data->fromEmail,
                'from_name' => $this->blankToNull($data->fromName),
                'reply_to_email' => $this->blankToNull($data->replyToEmail),
                'reply_to_name' => $this->blankToNull($data->replyToName),
                'is_default' => $data->isDefault,
                'track_opens' => $data->trackOpens,
                'track_clicks' => $data->trackClicks,
                'provider_settings' => $this->providerSettings($profile, $data),
            ]);
            $profile->save();

            if ($data->isDefault) {
                EmailProfile::query()
                    ->where('site_scope_key', $profile->site_scope_key)
                    ->whereKeyNot($profile->getKey())
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return $profile;
        });
    }

    /**
     * Keys the provider does not use are dropped, so switching provider never leaves a stale credential behind.
     * Keys this action does not manage (set by an integration) are preserved.
     *
     * @return array<string, mixed>
     */
    private function providerSettings(EmailProfile $profile, EmailProfileData $data): array
    {
        $existing = is_array($profile->provider_settings) ? $profile->provider_settings : [];
        $previousProvider = $profile->getOriginal('provider');
        $managed = array_merge(...array_map(
            static fn (EmailProviderType $provider): array => [...$provider->webhookSecretKeys(), ...$provider->plainSettingKeys()],
            EmailProviderType::cases(),
        ));
        $settings = array_diff_key($existing, array_flip($managed));

        foreach ($data->provider->plainSettingKeys() as $key) {
            $value = $this->blankToNull($data->settings[$key] ?? null);

            if ($value !== null) {
                $settings[$key] = $value;
            }
        }

        $sameProvider = $previousProvider === null || $previousProvider === $data->provider;

        foreach ($data->provider->webhookSecretKeys() as $key) {
            $entered = $this->blankToNull($data->secrets[$key] ?? null);
            $kept = $sameProvider && is_string($existing[$key] ?? null) && $existing[$key] !== '' ? $existing[$key] : null;
            $value = $entered ?? $kept;

            if ($value !== null) {
                $settings[$key] = $value;
            }
        }

        return $settings;
    }

    /**
     * A site profile's scope key follows its site. A global profile keeps a custom scope key set by an integration.
     */
    private function siteScopeKey(EmailProfile $profile, EmailProfileData $data): string
    {
        if ($data->siteId !== null) {
            return 'site:' . $data->siteId;
        }

        $existing = $profile->site_scope_key;

        return $profile->exists && $profile->getOriginal('site_id') === null && is_string($existing) && $existing !== '' ? $existing : 'global';
    }

    private function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : mb_trim($value);

        return $value === '' ? null : $value;
    }
}
