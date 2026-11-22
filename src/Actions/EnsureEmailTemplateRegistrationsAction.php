<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Writes the in-memory template definitions to the registrations table when the template list is
 * opened, so the provider never queries the database while the application boots.
 */
class EnsureEmailTemplateRegistrationsAction
{
    use AsFake;
    use AsObject;

    public function handle(): void
    {
        resolve(EmailTemplateRegistry::class)->persist();
    }
}
