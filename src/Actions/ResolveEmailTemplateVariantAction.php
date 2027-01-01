<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailVariantStatus;
use Capell\EmailStudio\Models\EmailTemplate;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class ResolveEmailTemplateVariantAction
{
    use AsFake;
    use AsObject;

    public function handle(EmailTemplate $template, string $siteScopeKey = 'global', ?string $locale = null): ?EmailTemplateVariant
    {
        $variant = $template->variants()
            ->where('status', EmailVariantStatus::Active)
            ->whereIn('site_scope_key', [$siteScopeKey, 'global'])
            ->orderByRaw('case when site_scope_key = ? then 0 else 1 end', [$siteScopeKey])
            ->when($locale !== null, fn (Builder $query): Builder => $query
                ->where(static fn (Builder $query): Builder => $query->where('locale', $locale)->orWhereNull('locale'))
                ->orderByRaw('case when locale = ? then 0 when locale is null then 1 else 2 end', [$locale]))
            ->when($locale === null, fn (Builder $query): Builder => $query->whereNull('locale'))
            ->latest('version')
            ->first();

        return $variant instanceof EmailTemplateVariant ? $variant : null;
    }
}
