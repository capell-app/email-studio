<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\SuppressionReason;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Support\EmailSuppressionSite;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class AddEmailSuppressionAction
{
    use AsFake;
    use AsObject;

    public function handle(string $email, ?int $siteId, ?string $notes = null): EmailSuppression
    {
        Gate::authorize('create', EmailSuppression::class);
        throw_if($siteId === null || $siteId !== EmailSuppressionSite::currentId(), AuthorizationException::class);
        Validator::make(['email' => $email, 'notes' => $notes], [
            'email' => ['required', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        return SuppressEmailAddressAction::run(
            email: $email,
            reason: SuppressionReason::Manual,
            siteId: $siteId,
            siteScopeKey: 'site:' . $siteId,
            source: 'manual',
            notes: $notes,
        );
    }
}
