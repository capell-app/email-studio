<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\Core\Support\Permissions\SiteAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Refuses a signed-in administrator who may not manage profiles of the given site. A profile without a site is
 * global and can be managed only by a global administrator. Console and queue work has no signed-in actor and is
 * not restricted here.
 *
 * @method static void run(int|null $siteId)
 */
final class AuthorizeEmailProfileSiteAction
{
    use AsFake;
    use AsObject;

    /**
     * @throws AuthorizationException
     */
    public function handle(?int $siteId): void
    {
        $actor = auth()->user();

        if ($actor === null) {
            return;
        }

        $access = SiteAccess::forActor($actor);

        if ($access->isGlobal()) {
            return;
        }

        throw_if($siteId === null || ! $access->canSiteId($siteId), AuthorizationException::class);
    }
}
