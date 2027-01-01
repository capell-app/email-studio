<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support;

use Capell\Core\Models\Site;
use Capell\Core\Support\Permissions\PermissionTeamContext;
use Capell\Core\Support\Permissions\SiteAccess;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\PermissionRegistrar;

final class EmailSuppressionSite
{
    public static function currentId(): ?int
    {
        return self::current()?->id;
    }

    /** A site chosen in the switcher shows its own blocks, "all sites" the blocks that count for every site. */
    public static function isOnScreen(Model $suppression): bool
    {
        $siteId = self::currentId();
        $recordSiteId = $suppression->getAttribute('site_id');

        return $suppression->getAttribute('site_scope_key') === ($siteId === null ? 'global' : 'site:' . $siteId)
            && ($siteId === null ? $recordSiteId === null : is_numeric($recordSiteId) && (int) $recordSiteId === $siteId);
    }

    public static function current(): ?Site
    {
        return self::withPermissionTeam(function (): ?Site {
            $access = SiteAccess::current();
            $selected = session()->get('capell.current_site_id');
            if ($selected === null && ! $access->isGlobal()) {
                $selected = resolve(PermissionRegistrar::class)->getPermissionsTeamId();
            }

            return self::resolveSite($access, $selected);
        });
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $operation
     * @return TResult
     */
    public static function withPermissionTeam(Closure $operation): mixed
    {
        $registrar = resolve(PermissionRegistrar::class);
        $actor = auth()->user();
        if (! $registrar->teams || $registrar->getPermissionsTeamId() !== null || ! $actor instanceof Model || ! request()->routeIs('*livewire.update')) {
            return $operation();
        }

        // Persistent middleware restores its team before Livewire authorises the hydrated page.
        // Revalidate the session selection against current membership and scope this check only.
        $access = SiteAccess::forActor($actor, acrossAssignedSites: true);
        $siteId = $access->isGlobal() ? null : self::resolveSite($access, session()->get('capell.current_site_id'))?->id;

        return $siteId === null ? $operation() : PermissionTeamContext::run($siteId, $operation, $actor);
    }

    private static function resolveSite(SiteAccess $access, mixed $selected): ?Site
    {
        if (is_numeric($selected) && (int) $selected > 0) {
            return $access->query(Site::class)->find((int) $selected);
        }

        $ids = $access->allowedSiteIds();

        return is_array($ids) && count($ids) === 1 ? $access->query(Site::class)->find($ids[0]) : null;
    }
}
