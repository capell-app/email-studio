<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Policies;

final class EmailTemplateThemePolicy extends AbstractEmailStudioResourcePolicy
{
    protected static function subject(): string
    {
        return 'EmailTemplateTheme';
    }
}
