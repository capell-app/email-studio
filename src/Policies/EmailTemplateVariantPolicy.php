<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Policies;

final class EmailTemplateVariantPolicy extends AbstractEmailStudioResourcePolicy
{
    protected static function subject(): string
    {
        return 'EmailTemplateVariant';
    }
}
