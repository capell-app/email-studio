<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Policies;

use Capell\EmailStudio\Support\EmailSuppressionSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Override;

final class EmailSuppressionPolicy extends AbstractEmailStudioResourcePolicy
{
    #[Override]
    public function viewAny(User $user): bool
    {
        return EmailSuppressionSite::withPermissionTeam(fn (): bool => parent::viewAny($user));
    }

    #[Override]
    public function view(User $user, Model $record): bool
    {
        return EmailSuppressionSite::withPermissionTeam(fn (): bool => parent::view($user, $record));
    }

    #[Override]
    public function create(User $user): bool
    {
        return EmailSuppressionSite::withPermissionTeam(fn (): bool => EmailSuppressionSite::currentId() !== null && parent::create($user));
    }

    #[Override]
    public function update(User $user, Model $record): bool
    {
        return EmailSuppressionSite::withPermissionTeam(fn (): bool => parent::update($user, $record));
    }

    #[Override]
    protected static function subject(): string
    {
        return 'EmailSuppression';
    }

    #[Override]
    protected function canUseRecordSite(User $user, Model $record): bool
    {
        $siteId = EmailSuppressionSite::currentId();

        return $siteId !== null
            && $this->recordSiteId($record) === $siteId
            && $record->getAttribute('site_scope_key') === 'site:' . $siteId
            && parent::canUseRecordSite($user, $record);
    }
}
