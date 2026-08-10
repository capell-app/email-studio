<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Policies;

final class EmailMessagePolicy extends AbstractEmailStudioResourcePolicy
{
    protected static function subject(): string
    {
        return 'EmailMessage';
    }
}
