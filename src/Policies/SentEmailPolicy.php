<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Policies;

final class SentEmailPolicy extends AbstractEmailStudioResourcePolicy
{
    protected static function subject(): string
    {
        return 'SentEmail';
    }
}
