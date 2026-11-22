<?php

declare(strict_types=1);

use Capell\Core\Actions\RuntimeRefresh\RefreshInstalledPackageRuntimeAction;
use Capell\Core\Facades\CapellCore;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Boots the provider as an installed runtime and returns every query it ran while doing so.
 *
 * @return list<string>
 */
function emailStudioBootQueries(): array
{
    $queries = [];

    InstalledRuntimeState::run(function () use (&$queries): void {
        $application = InstalledRuntimeTestCase::boot(InstalledRuntimeParity::manifest('email-studio'), false, sourceRoot: dirname(__DIR__, 2));
        InstalledRuntimeTestCase::prepareLateInstallMigrations($application);

        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        CapellCore::markPackageInstalled(EmailStudioServiceProvider::$packageName);
        RefreshInstalledPackageRuntimeAction::run(CapellCore::getPackage(EmailStudioServiceProvider::$packageName));
    });

    return $queries;
}

it('boots the provider without reading or writing the template tables', function (): void {
    $touching = array_values(array_filter(
        emailStudioBootQueries(),
        static fn (string $sql): bool => preg_match('~email_template_(registrations|themes)~', $sql) === 1,
    ));

    expect($touching)->toBe([]);
});
