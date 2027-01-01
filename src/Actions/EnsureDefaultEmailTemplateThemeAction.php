<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Models\EmailTemplateTheme;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Creates the global default theme the first time something needs it, so the provider never queries
 * the database while the application boots.
 */
class EnsureDefaultEmailTemplateThemeAction
{
    use AsFake;
    use AsObject;

    public function handle(): void
    {
        if (! Schema::hasTable((new EmailTemplateTheme)->getTable())) {
            return;
        }

        $exists = EmailTemplateTheme::query()
            ->where('site_scope_key', 'global')
            ->where(static fn (Builder $query): Builder => $query->where('is_default', true)->orWhere('key', 'default'))
            ->exists();

        if (! $exists) {
            CreateDefaultEmailTemplateThemeAction::run();
        }
    }
}
