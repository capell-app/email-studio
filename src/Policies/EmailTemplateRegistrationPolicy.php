<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Policies;

use Capell\Admin\Support\SiteScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Override;

final class EmailTemplateRegistrationPolicy extends AbstractEmailStudioResourcePolicy
{
    protected static function subject(): string
    {
        return 'EmailTemplateRegistration';
    }

    /**
     * A registration without a site is global, and only a global administrator may use it.
     */
    #[Override]
    protected function canUseRecordSite(User $user, Model $record): bool
    {
        if ($this->recordSiteId($record) === null) {
            return SiteScope::isGlobalActor($user);
        }

        return parent::canUseRecordSite($user, $record);
    }
}
