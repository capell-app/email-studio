<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Providers;

use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Core\Support\Packages\RouteGroupIsolation;
use Capell\Core\Support\Settings\SettingsGroupMetadata;
use Capell\Core\Support\TableName;
use Capell\EmailStudio\Actions\ApplyMailTrackerSettingsAction;
use Capell\EmailStudio\Actions\BuildEmailStudioPrivacyExportAction;
use Capell\EmailStudio\Actions\CreateDefaultEmailTemplateThemeAction;
use Capell\EmailStudio\Actions\EraseEmailStudioPrivacyDataAction;
use Capell\EmailStudio\Actions\RegisterAuthEmailTemplatesAction;
use Capell\EmailStudio\Console\Commands\PruneEmailBodiesCommand;
use Capell\EmailStudio\Console\Commands\PurgeTrackedEmailsCommand;
use Capell\EmailStudio\Console\Commands\ReconcileUncertainEmailDeliveriesCommand;
use Capell\EmailStudio\Console\Commands\SeedEmailStudioScreenshotFixtureCommand;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Filament\Settings\EmailStudioSettingsSchema;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailReply;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\EmailTemplate;
use Capell\EmailStudio\Models\EmailTemplateRegistration;
use Capell\EmailStudio\Models\EmailTemplateTheme;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Capell\EmailStudio\Models\EmailTrackingToken;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Models\SentEmailUrlClicked;
use Capell\EmailStudio\Settings\EmailStudioSettings;
use Capell\EmailStudio\Settings\EmailStudioSettingsMigrationProvider;
use Capell\EmailStudio\Support\EmailProviderRegistry;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Capell\EmailStudio\Support\Providers\FakeEmailProviderAdapter;
use Capell\EmailStudio\Support\Providers\MailgunEmailProviderAdapter;
use Capell\EmailStudio\Support\Providers\PostmarkEmailProviderAdapter;
use Capell\EmailStudio\Support\Providers\ResendEmailProviderAdapter;
use Capell\EmailStudio\Support\Providers\SesEmailProviderAdapter;
use Capell\EmailStudio\Support\Providers\SmtpEmailProviderAdapter;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Override;
use Spatie\LaravelPackageTools\Package;

final class EmailStudioServiceProvider extends AbstractPackageServiceProvider
{
    /** How many times the per-message open limit one address may reach across all messages. */
    private const int OPEN_ADDRESS_CEILING_MULTIPLIER = 20;

    public static string $name = 'capell-email-studio';

    public static string $packageName = 'capell-app/email-studio';

    /**
     * @return list<string>
     */
    public static function getSettingMigrations(): array
    {
        return [
            '2026_06_05_000001_create_email_studio_settings',
            '2026_06_13_000001_add_email_template_authoring_settings',
        ];
    }

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile('capell-email-studio')
            ->hasTranslations()
            ->hasViews(self::$name)
            ->hasRoute('web')
            ->hasMigrations([
                '2026_05_10_190847_01_create_email_profiles_table',
                '2026_05_10_190847_02_create_email_templates_table',
                '2026_05_10_190847_03_create_email_template_variants_table',
                '2026_05_10_190847_04_create_email_messages_table',
                '2026_05_10_190847_05_create_email_recipients_table',
                '2026_05_10_190847_06_create_email_events_table',
                '2026_05_10_190847_07_create_email_replies_table',
                '2026_05_10_190847_08_create_email_suppressions_table',
                '2026_05_10_190847_09_create_email_template_registrations_table',
                '2026_05_10_190847_10_create_email_tracking_tokens_table',
                '2026_05_21_000001_add_site_foreign_keys_to_email_studio_tables',
                '2026_06_13_000001_add_email_template_authoring_tables',
                '2026_07_12_000001_encrypt_email_studio_sensitive_data',
                '2026_08_28_000002_change_encrypted_email_studio_columns_to_text',
                '2026_11_03_000001_encrypt_tracked_email_copies',
                '2026_11_03_000002_allow_erased_email_suppressions',
            ])
            ->hasCommands([
                PruneEmailBodiesCommand::class,
                PurgeTrackedEmailsCommand::class,
                ReconcileUncertainEmailDeliveriesCommand::class,
                SeedEmailStudioScreenshotFixtureCommand::class,
            ]);
    }

    #[Override]
    public function registeringPackage(): void
    {
        parent::registeringPackage();

        $this->app->register(AdminServiceProvider::class);
        $this->app->register(FrontendServiceProvider::class);
    }

    #[Override]
    public function packageRegistered(): void
    {
        // Disable the tracker admin routes before its provider boots. Leave
        // public route configuration at its established boot-time value: sent
        // pixels and signed links depend on those exact URLs.
        config(['mail-tracker.admin-route.enabled' => false]);
        $this->registerSettingsMigrations();

        $this->app->singleton(EmailTemplateRegistry::class);
        $this->app->singleton(EmailProviderRegistry::class, static fn (): EmailProviderRegistry => (new EmailProviderRegistry)
            ->register(EmailProviderType::Fake, new FakeEmailProviderAdapter)
            ->register(EmailProviderType::Smtp, new SmtpEmailProviderAdapter)
            ->register(EmailProviderType::Postmark, new PostmarkEmailProviderAdapter)
            ->register(EmailProviderType::Mailgun, new MailgunEmailProviderAdapter)
            ->register(EmailProviderType::Ses, new SesEmailProviderAdapter)
            ->register(EmailProviderType::Resend, new ResendEmailProviderAdapter));

    }

    #[Override]
    public function packageBooted(): void
    {
        ApplyMailTrackerSettingsAction::run();
        $this->registerRateLimiters();

        if ($this->app->runningInConsole()) {
            /** @var EmailStudioSettingsMigrationProvider $provider */
            $provider = $this->app->make(EmailStudioSettingsMigrationProvider::class);

            $this->publishes([
                $provider->path() . '/2026_06_05_000001_create_email_studio_settings.php' => database_path('settings/2026_06_05_000001_create_email_studio_settings.php'),
                $provider->path() . '/2026_06_13_000001_add_email_template_authoring_settings.php' => database_path('settings/2026_06_13_000001_add_email_template_authoring_settings.php'),
            ], 'capell-email-studio-settings');
        }
    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        RouteGroupIsolation::run($this->app->make(Router::class), function (): void {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/web.php');
        });

        $this
            ->registerModels()
            ->registerSettings()
            ->registerDefaultTemplateDefinitions()
            ->registerDefaultTheme()
            ->registerPrivacyCenterContributors()
            ->registerProtectedTables();

        $this->registerSchedule(static function (Schedule $schedule): void {
            $schedule->command('capell-email-studio:prune-bodies')
                ->daily()
                ->withoutOverlapping()
                ->onOneServer();

            $schedule->command('capell-email-studio:purge-tracked-emails')
                ->daily()
                ->withoutOverlapping()
                ->onOneServer();

            $schedule->command('capell-email-studio:reconcile-uncertain')
                ->everyFifteenMinutes()
                ->withoutOverlapping()
                ->onOneServer();
        });
    }

    private function registerModels(): self
    {
        $this->surface()->models([
            EmailProfile::class,
            EmailTemplate::class,
            EmailTemplateTheme::class,
            EmailTemplateVariant::class,
            EmailMessage::class,
            EmailRecipient::class,
            EmailEvent::class,
            EmailReply::class,
            EmailSuppression::class,
            EmailTemplateRegistration::class,
            EmailTrackingToken::class,
            SentEmail::class,
            SentEmailUrlClicked::class,
        ]);

        return $this;
    }

    private function registerSettings(): self
    {
        $this->surface()->settingsClass(EmailStudioSettings::group(), EmailStudioSettings::class);
        $this->surface()->settingsMetadata(new SettingsGroupMetadata(
            group: EmailStudioSettings::group(),
            label: 'capell-email-studio::settings.title',
            icon: Heroicon::OutlinedEnvelope,
            navigationGroup: 'capell-admin::navigation.group_system',
            navigationSort: 94,
            packageName: self::$packageName,
        ));
        $this->surface()->settingsSchema(EmailStudioSettings::group(), EmailStudioSettingsSchema::class);

        return $this;
    }

    private function registerSettingsMigrations(): self
    {
        $this->app->singleton(EmailStudioSettingsMigrationProvider::class);

        return $this;
    }

    private function registerProtectedTables(): self
    {
        $tables = config('capell-email-studio.tables', []);

        if (! is_array($tables)) {
            return $this;
        }

        foreach ($tables as $tableName) {
            if (! is_string($tableName)) {
                continue;
            }

            if ($tableName === '') {
                continue;
            }

            CapellCore::registerProtectedTable(static fn (): string => $tableName);
        }

        CapellCore::registerProtectedTable(static fn (): string => 'sent_emails');
        CapellCore::registerProtectedTable(static fn (): string => 'sent_emails_url_clicked');
        CapellCore::registerProtectedTable(static fn (): string => TableName::resolve('email_template_themes'));

        return $this;
    }

    private function registerPrivacyCenterContributors(): self
    {
        $eraserRegistryClass = implode('\\', ['Capell', 'PrivacyCenter', 'Support', 'PrivacySubjectEraserRegistry']);
        $exporterRegistryClass = implode('\\', ['Capell', 'PrivacyCenter', 'Support', 'PrivacySubjectExporterRegistry']);

        if (class_exists($eraserRegistryClass) && $this->app->bound($eraserRegistryClass)) {
            $eraserRegistry = $this->app->make($eraserRegistryClass);

            if (is_object($eraserRegistry) && method_exists($eraserRegistry, 'register')) {
                $eraserRegistry->register(
                    'email-studio',
                    static fn (Model $subject): int => EraseEmailStudioPrivacyDataAction::run($subject),
                );
            }
        }

        if (class_exists($exporterRegistryClass) && $this->app->bound($exporterRegistryClass)) {
            $exporterRegistry = $this->app->make($exporterRegistryClass);

            if (is_object($exporterRegistry) && method_exists($exporterRegistry, 'register')) {
                $exporterRegistry->register(
                    'email-studio',
                    static fn (Model $subject): array => BuildEmailStudioPrivacyExportAction::run($subject),
                );
            }
        }

        return $this;
    }

    private function registerDefaultTemplateDefinitions(): self
    {
        RegisterAuthEmailTemplatesAction::run();

        if (
            Schema::hasTable((new EmailTemplateRegistration)->getTable())
            && ! EmailTemplateRegistration::query()->where('template_key', 'auth.verify-email')->exists()
        ) {
            resolve(EmailTemplateRegistry::class)->persist();
        }

        return $this;
    }

    private function registerDefaultTheme(): self
    {
        if (
            Schema::hasTable((new EmailTemplateTheme)->getTable())
            && ! EmailTemplateTheme::query()
                ->where('site_scope_key', 'global')
                ->where('key', 'default')
                ->exists()
        ) {
            CreateDefaultEmailTemplateThemeAction::run();
        }

        return $this;
    }

    private function registerRateLimiters(): self
    {
        RateLimiter::for('capell-email-studio-tracking', static function (Request $request): Limit|array {
            $configured = config('capell-email-studio.tracking_rate_limit', 300);
            $perMinute = is_numeric($configured) ? max(1, (int) $configured) : 300;
            $route = $request->route();
            $name = $route instanceof Route ? $route->getName() : null;

            // The click redirect is the recipient's way to the page they asked for, and many people
            // share one address behind a corporate gateway, so ordinary use never reaches these
            // ceilings. A signed link has no expiry, so one replayed endlessly is still stopped.
            if ($name === 'mailTracker_n') {
                return [
                    Limit::perMinute($perMinute * self::OPEN_ADDRESS_CEILING_MULTIPLIER)->by('click|' . hash('sha256', (string) $request->query('h')) . '|' . $request->ip()),
                    Limit::perMinute($perMinute * self::OPEN_ADDRESS_CEILING_MULTIPLIER * 5)->by('click-address|' . $request->ip()),
                ];
            }

            // Image proxies fetch every open from a shared address. One message from one address is
            // limited tightly; the address as a whole gets a ceiling far above that.
            if ($name === 'mailTracker_t') {
                return [
                    Limit::perMinute($perMinute)->by('open|' . hash('sha256', (string) $request->route('hash')) . '|' . $request->ip()),
                    Limit::perMinute($perMinute * self::OPEN_ADDRESS_CEILING_MULTIPLIER)->by('open-address|' . $request->ip()),
                ];
            }

            return Limit::perMinute($perMinute)->by((string) $request->ip());
        });

        RateLimiter::for('capell-email-studio-provider-events', static function (Request $request): Limit {
            $perMinute = config('capell-email-studio.webhook_rate_limit', 120);

            return Limit::perMinute(is_numeric($perMinute) ? max(1, (int) $perMinute) : 120)
                ->by(hash('sha256', $request->route('token') . '|' . $request->ip()));
        });

        return $this;
    }
}
