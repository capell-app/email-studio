<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Console\Commands;

use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Install\ConsoleProgressReporter;
use Capell\EmailStudio\Actions\InstallEmailStudioPackageAction;
use Illuminate\Console\Command;

final class InstallEmailStudioCommand extends Command
{
    protected $signature = 'capell-email-studio:install';

    protected $description = 'Create the default delivery profile Email Studio needs before it can send transactional mail, or explain what is missing.';

    public function handle(): int
    {
        InstallEmailStudioPackageAction::run(CapellCore::getPackage('capell-app/email-studio'), [], new ConsoleProgressReporter($this));

        return self::SUCCESS;
    }
}
