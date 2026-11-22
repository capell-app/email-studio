<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\ServiceProvider;
use Override;

final class MigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/capell-email-studio.php', 'capell-email-studio');

        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/email-studio', __DIR__ . '/../../database/migrations', [
                '2026_05_10_190847_01_create_email_profiles_table' => 'email_profiles',
                '2026_05_10_190847_02_create_email_templates_table' => 'email_templates',
                '2026_05_10_190847_03_create_email_template_variants_table' => 'email_template_variants',
                '2026_05_10_190847_04_create_email_messages_table' => 'email_messages',
                '2026_05_10_190847_05_create_email_recipients_table' => 'email_recipients',
                '2026_05_10_190847_06_create_email_events_table' => 'email_events',
                '2026_05_10_190847_07_create_email_replies_table' => 'email_replies',
                '2026_05_10_190847_08_create_email_suppressions_table' => 'email_suppressions',
                '2026_05_10_190847_09_create_email_template_registrations_table' => 'email_template_registrations',
                '2026_05_10_190847_10_create_email_tracking_tokens_table' => 'email_tracking_tokens',
                '2026_06_13_000001_add_email_template_authoring_tables' => self::baseTableName('capell-email-studio.tables.template_themes', 'email_template_themes'),
                '2026_11_19_000002_create_email_suppression_releases_table' => 'email_suppression_releases',
            ]);
        });
    }

    private static function baseTableName(string $key, string $fallback): string
    {
        $name = config($key);

        return is_string($name) && $name !== '' ? $name : $fallback;
    }
}
