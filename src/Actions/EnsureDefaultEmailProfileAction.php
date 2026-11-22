<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\DefaultEmailProfileOutcome;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Models\EmailProfile;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Transactional mail needs a default delivery profile for all sites. When the application already
 * has a sender address, this creates one that sends through the application's default mailer.
 * With no usable sender it creates nothing, so the caller can tell the administrator what to set.
 *
 * @method static DefaultEmailProfileOutcome run()
 */
final class EnsureDefaultEmailProfileAction
{
    use AsFake;
    use AsObject;

    /** The sender address a fresh Laravel application ships with; it is not a real mailbox. */
    private const string FRAMEWORK_PLACEHOLDER_SENDER = 'hello@example.com';

    public static function hasDefaultProfile(): bool
    {
        return EmailProfile::query()
            ->where('site_scope_key', 'global')
            ->where('is_default', true)
            ->exists();
    }

    public function handle(): DefaultEmailProfileOutcome
    {
        if (self::hasDefaultProfile()) {
            return DefaultEmailProfileOutcome::AlreadyConfigured;
        }

        $address = config('mail.from.address');

        if (! is_string($address) || mb_trim($address) === '' || mb_strtolower(mb_trim($address)) === self::FRAMEWORK_PLACEHOLDER_SENDER) {
            return DefaultEmailProfileOutcome::NeedsSender;
        }

        $name = config('mail.from.name');

        EmailProfile::query()->create([
            'site_id' => null,
            'site_scope_key' => 'global',
            'name' => 'Application mailer',
            'provider' => EmailProviderType::Smtp,
            'webhook_endpoint_token_hash' => hash('sha256', Str::random(64)),
            'from_email' => mb_trim($address),
            'from_name' => is_string($name) && mb_trim($name) !== '' ? mb_trim($name) : null,
            'is_default' => true,
            'track_opens' => false,
            'track_clicks' => false,
            'provider_settings' => [],
        ]);

        return DefaultEmailProfileOutcome::Created;
    }
}
