<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Console\Commands;

use Capell\EmailStudio\Actions\ReconcileUncertainEmailDeliveriesAction;
use Illuminate\Console\Command;

final class ReconcileUncertainEmailDeliveriesCommand extends Command
{
    protected $signature = 'capell-email-studio:reconcile-uncertain
        {--minutes= : Mark a message failed when no provider evidence settles it within this many minutes}';

    protected $description = 'Settle Email Studio messages whose delivery outcome is unknown.';

    public function handle(): int
    {
        $minutes = $this->option('minutes');

        if ($minutes !== null && (! is_string($minutes) || ! ctype_digit($minutes) || (int) $minutes < 1)) {
            $this->error((string) __('capell-email-studio::package.commands.positive_integer', ['option' => '--minutes']));

            return self::INVALID;
        }

        $result = ReconcileUncertainEmailDeliveriesAction::run($minutes === null ? null : (int) $minutes);

        $this->components->info((string) __('capell-email-studio::package.commands.reconcile_uncertain.summary', $result));

        return self::SUCCESS;
    }
}
