<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Console\Commands;

use Capell\EmailStudio\Actions\SeedEmailStudioScreenshotFixtureAction;
use Illuminate\Console\Command;
use Throwable;

final class SeedEmailStudioScreenshotFixtureCommand extends Command
{
    protected $signature = 'capell:email-studio-screenshot-fixture {--force : Confirm an intentional disposable screenshot seed} {--templates-only : Prepare template variants without altering sent snapshots}';

    protected $description = 'Seed Email Studio record state for an explicit disposable screenshot run';

    public function handle(): int
    {
        if (! $this->option('force')) {
            $this->error('Refusing to seed screenshot fixtures without --force.');

            return self::FAILURE;
        }

        try {
            if ($this->option('templates-only')) {
                SeedEmailStudioScreenshotFixtureAction::seedTemplateVariant();
            } else {
                SeedEmailStudioScreenshotFixtureAction::run();
            }
        } catch (Throwable $throwable) {
            $this->error($throwable->getMessage());

            return self::FAILURE;
        }

        $this->info('Email Studio screenshot fixture initialized.');

        return self::SUCCESS;
    }
}
