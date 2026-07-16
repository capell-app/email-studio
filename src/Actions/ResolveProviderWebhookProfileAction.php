<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Models\EmailProfile;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static EmailProfile|null run(string $token)
 */
final class ResolveProviderWebhookProfileAction
{
    use AsFake;
    use AsObject;

    public function handle(string $token): ?EmailProfile
    {
        if ($token === '') {
            return null;
        }

        return EmailProfile::query()
            ->where('webhook_endpoint_token_hash', hash('sha256', $token))
            ->first();
    }
}
