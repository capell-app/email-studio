<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests;

use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Core\Actions\RuntimeRefresh\RefreshInstalledPackageRuntimeAction;
use Capell\Core\Facades\CapellCore;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Capell\EmailStudio\Settings\EmailStudioSettingsMigrationProvider;
use Capell\Frontend\Providers\FrontendServiceProvider;
use Capell\Tests\AbstractTestCase;
use Capell\Tests\Support\ManifestProviders;
use Illuminate\Foundation\Application;
use jdavidbakr\MailTracker\MailTrackerServiceProvider;
use Livewire\LivewireServiceProvider;
use Override;

abstract class EmailStudioTestCase extends AbstractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Record the enabled lifecycle state an installed application holds; forcing the
        // install flag alone leaves runtime package-state checks reporting it disabled.
        CapellCore::markPackageInstalled(EmailStudioServiceProvider::$packageName);

        /** @var EmailStudioSettingsMigrationProvider $emailStudioSettingsMigrationProvider */
        $emailStudioSettingsMigrationProvider = resolve(EmailStudioSettingsMigrationProvider::class);

        $this->registerAndMigrateSettings(
            $emailStudioSettingsMigrationProvider->getSettingMigrations(),
            $emailStudioSettingsMigrationProvider->path(),
        );
    }

    /**
     * Mail Tracker's tables are migrated with the package's own, in date order, as they are in
     * an application, so the package migrations that change them find them in place.
     *
     * @return list<string>
     */
    #[Override]
    protected function dependencyMigrationSourceFiles(): array
    {
        $files = glob(dirname(__DIR__, 3) . '/vendor/jdavidbakr/mail-tracker/database/migrations/*.php') ?: [];
        sort($files);

        return $files;
    }

    protected function getPackageServiceName(): string
    {
        return 'capell-email-studio';
    }

    /**
     * @param  Application  $app
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [
            ...parent::getPackageProviders($app),
            AdminServiceProvider::class,
            FrontendServiceProvider::class,
            MailTrackerServiceProvider::class,
            ...ManifestProviders::for('email-studio'),
            LivewireServiceProvider::class,
        ];
    }

    /**
     * @param  Application  $app
     */
    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);

        CapellCore::forcePackageInstalled(AdminServiceProvider::$packageName);
        CapellCore::forcePackageInstalled(FrontendServiceProvider::$packageName);
        CapellCore::forcePackageInstalled(EmailStudioServiceProvider::$packageName);
        $app->booted(function (): void {
            RefreshInstalledPackageRuntimeAction::run(CapellCore::getPackage(EmailStudioServiceProvider::$packageName));
        });
    }
}
