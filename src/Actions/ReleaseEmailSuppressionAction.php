<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\Core\Support\Activity\ActivityLogCompat;
use Capell\Core\Support\TableName;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Support\EmailSuppressionSite;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

final class ReleaseEmailSuppressionAction
{
    use AsFake;
    use AsObject;

    public function handle(EmailSuppression $suppression, ?string $reviewedRevision = null): bool
    {
        return $suppression->getConnection()->transaction(function () use ($suppression, $reviewedRevision): bool {
            $record = $suppression->newQuery()->whereKey($suppression->getKey())->lockForUpdate()->firstOrFail();
            $siteId = EmailSuppressionSite::currentId();
            throw_if($siteId === null || $record->site_id !== $siteId || $record->site_scope_key !== 'site:' . $siteId, AuthorizationException::class);
            Gate::authorize('update', $record);

            if ($reviewedRevision !== null && $reviewedRevision !== $record->revisionToken()) {
                return false;
            }

            if ($record->released_at !== null) {
                return true;
            }

            throw_unless($record->update(['released_at' => now()->toImmutable()]), RuntimeException::class, 'Could not release email suppression.');
            $this->recordRelease($record, $siteId);

            return true;
        });
    }

    private function recordRelease(EmailSuppression $record, int $siteId): void
    {
        $actor = auth()->user();
        throw_unless($actor instanceof Model, AuthorizationException::class);

        $activityModel = ActivityLogCompat::activityModelClass();
        $activity = new $activityModel;
        $connection = $record->getConnection();
        if ($activity->getConnection() !== $connection) {
            // A separate activity database cannot commit atomically with the release.
            $saved = $connection->table(TableName::resolve('email_suppression_releases'))->insert([
                'suppression_id' => $record->id,
                'site_id' => $siteId,
                'causer_type' => $actor->getMorphClass(),
                'causer_id' => $actor->getKey(),
                'reason' => $record->reason->value,
                'released_at' => $record->released_at,
            ]);
            throw_unless($saved, RuntimeException::class, 'Could not save the email suppression release audit.');

            return;
        }

        $activity->forceFill([
            'log_name' => 'email-suppressions',
            'event' => 'released',
            'description' => __('capell-email-studio::suppressions.released'),
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'causer_type' => $actor->getMorphClass(),
            'causer_id' => $actor->getKey(),
            'properties' => [
                'site_id' => $siteId,
                'reason' => $record->reason->value,
            ],
            'created_at' => $record->released_at,
        ]);

        throw_unless($activity->save(), RuntimeException::class, 'Could not save the email suppression release audit.');
    }
}
