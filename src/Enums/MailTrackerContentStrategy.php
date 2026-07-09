<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Enums;

use Filament\Support\Contracts\HasLabel;

enum MailTrackerContentStrategy: string implements HasLabel
{
    case Database = 'database';
    case Filesystem = 'filesystem';

    public function getLabel(): string
    {
        return __('capell-email-studio::settings.content_strategy_' . $this->value);
    }
}
