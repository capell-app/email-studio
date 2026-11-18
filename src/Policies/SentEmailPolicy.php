<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Policies;

use Capell\Admin\Support\SiteScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Override;

/**
 * Tracked copies carry no site, so a site-scoped user could not be limited to their own site's mail.
 * Only global actors may list or open them.
 */
final class SentEmailPolicy extends AbstractEmailStudioResourcePolicy
{
    #[Override]
    public function viewAny(User $user): bool
    {
        return SiteScope::isGlobalActor($user) && parent::viewAny($user);
    }

    #[Override]
    public function view(User $user, Model $record): bool
    {
        return SiteScope::isGlobalActor($user) && parent::view($user, $record);
    }

    #[Override]
    public function update(User $user, Model $record): bool
    {
        return SiteScope::isGlobalActor($user) && parent::update($user, $record);
    }

    #[Override]
    public function delete(User $user, Model $record): bool
    {
        return SiteScope::isGlobalActor($user) && parent::delete($user, $record);
    }

    #[Override]
    public function deleteAny(User $user): bool
    {
        return SiteScope::isGlobalActor($user) && parent::deleteAny($user);
    }

    #[Override]
    public function forceDelete(User $user, Model $record): bool
    {
        return SiteScope::isGlobalActor($user) && parent::forceDelete($user, $record);
    }

    #[Override]
    public function forceDeleteAny(User $user): bool
    {
        return SiteScope::isGlobalActor($user) && parent::forceDeleteAny($user);
    }

    protected static function subject(): string
    {
        return 'SentEmail';
    }
}
