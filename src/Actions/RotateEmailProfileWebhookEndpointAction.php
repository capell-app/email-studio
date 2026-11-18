<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Data\EmailProfileWebhookEndpointData;
use Capell\EmailStudio\Models\EmailProfile;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Issues a new provider-event URL. Only the token's hash is stored, so the previous URL stops working at once and
 * the new one can be shown only this once.
 *
 * @method static EmailProfileWebhookEndpointData run(EmailProfile $profile)
 */
final class RotateEmailProfileWebhookEndpointAction
{
    use AsFake;
    use AsObject;

    public function handle(EmailProfile $profile): EmailProfileWebhookEndpointData
    {
        AuthorizeEmailProfileSiteAction::run($profile->site_id);

        $token = Str::random(48);

        $profile->forceFill(['webhook_endpoint_token_hash' => hash('sha256', $token)])->save();

        return new EmailProfileWebhookEndpointData(
            token: $token,
            url: route('capell-email-studio.provider-events', ['token' => $token]),
        );
    }
}
