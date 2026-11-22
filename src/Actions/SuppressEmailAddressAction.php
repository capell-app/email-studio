<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\SuppressionReason;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Support\EmailAddressNormalizer;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class SuppressEmailAddressAction
{
    use AsFake;
    use AsObject;

    public function handle(
        string $email,
        SuppressionReason $reason = SuppressionReason::Manual,
        ?int $siteId = null,
        string $siteScopeKey = 'global',
        string $source = 'manual',
        ?string $notes = null,
    ): EmailSuppression {
        $normalizer = resolve(EmailAddressNormalizer::class);
        $identity = [
            'site_scope_key' => $siteScopeKey,
            'email_hash' => $normalizer->hash($email),
            'reason' => $reason->value,
            'source' => $source,
        ];
        $suppression = new EmailSuppression([
            ...$identity,
            'site_id' => $siteId,
            'email' => $email,
            'normalized_email' => $normalizer->normalize($email),
            'notes' => $notes,
            'suppressed_at' => now()->toImmutable(),
            'released_at' => null,
        ]);
        $suppression->revision = (string) Str::uuid();

        return $suppression->getConnection()->transaction(static function () use ($suppression, $identity): EmailSuppression {
            // Always clear the release and change the revision in the same write. A dirty-field
            // save can omit released_at when a release commits after the suppression was read.
            $suppression->newQuery()->upsert($suppression->getAttributes(), array_keys($identity), [
                'site_id',
                'email',
                'normalized_email',
                'notes',
                'suppressed_at',
                'released_at',
                'revision',
            ]);

            return $suppression->newQuery()->where($identity)->firstOrFail();
        });
    }
}
