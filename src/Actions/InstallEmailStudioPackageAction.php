<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\Core\Contracts\PackageLifecycleAction;
use Capell\Core\Contracts\ProgressReporter;
use Capell\Core\Data\PackageData;
use Capell\Core\Support\Install\NullProgressReporter;
use Capell\EmailStudio\Enums\DefaultEmailProfileOutcome;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class InstallEmailStudioPackageAction implements PackageLifecycleAction
{
    use AsFake;
    use AsObject;

    public function handle(PackageData $package, array $arguments = [], ?ProgressReporter $reporter = null): void
    {
        $reporter ??= new NullProgressReporter;

        $reporter->report(match (EnsureDefaultEmailProfileAction::run()) {
            DefaultEmailProfileOutcome::Created => (string) __('capell-email-studio::package.install.profile_created'),
            DefaultEmailProfileOutcome::AlreadyConfigured => (string) __('capell-email-studio::package.install.profile_exists'),
            DefaultEmailProfileOutcome::NeedsSender => (string) __('capell-email-studio::package.install.profile_needed'),
        });
    }
}
