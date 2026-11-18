<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailProfiles\Support;

use Capell\EmailStudio\Data\EmailProfileData;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Models\EmailProfile;

/**
 * Translates between the profile form and the stored profile. Webhook credentials only travel one way: from the
 * form into storage.
 */
final class EmailProfileFormState
{
    /**
     * @return array<string, mixed>
     */
    public static function fromRecord(EmailProfile $profile): array
    {
        $stored = is_array($profile->provider_settings) ? $profile->provider_settings : [];
        $settings = [];

        foreach ($profile->provider->plainSettingKeys() as $key) {
            $value = $stored[$key] ?? null;

            if (is_string($value)) {
                $settings[$key] = $value;
            }
        }

        return [
            'name' => $profile->name,
            'site_id' => $profile->site_id,
            'provider' => $profile->provider->value,
            'from_email' => $profile->from_email,
            'from_name' => $profile->from_name,
            'reply_to_email' => $profile->reply_to_email,
            'reply_to_name' => $profile->reply_to_name,
            'is_default' => $profile->is_default,
            'track_opens' => $profile->track_opens,
            'track_clicks' => $profile->track_clicks,
            'settings' => $settings,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function toData(array $state): EmailProfileData
    {
        $provider = $state['provider'] ?? null;

        return new EmailProfileData(
            name: self::string($state['name'] ?? null) ?? '',
            siteId: is_numeric($state['site_id'] ?? null) ? (int) $state['site_id'] : null,
            provider: $provider instanceof EmailProviderType ? $provider : EmailProviderType::from(is_string($provider) ? $provider : ''),
            fromEmail: self::string($state['from_email'] ?? null) ?? '',
            fromName: self::string($state['from_name'] ?? null),
            replyToEmail: self::string($state['reply_to_email'] ?? null),
            replyToName: self::string($state['reply_to_name'] ?? null),
            isDefault: (bool) ($state['is_default'] ?? false),
            trackOpens: (bool) ($state['track_opens'] ?? true),
            trackClicks: (bool) ($state['track_clicks'] ?? true),
            settings: self::strings($state['settings'] ?? null),
            secrets: self::strings($state['secrets'] ?? null),
        );
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * @return array<string, string|null>
     */
    private static function strings(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $strings = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && (is_string($item) || $item === null)) {
                $strings[$key] = $item;
            }
        }

        return $strings;
    }
}
