<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailVariantStatus;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class ResolveEmailTemplateTestVariantAction
{
    use AsFake;
    use AsObject;

    public function handle(int $variantId, string $templateKey, ?int $siteId, string $siteScopeKey, ?string $locale): EmailTemplateVariant
    {
        $variant = EmailTemplateVariant::query()->with(['template', 'theme'])->findOrFail($variantId);
        Gate::authorize('update', $variant);

        abort_unless(
            $variant->status === EmailVariantStatus::Draft
            && $variant->site_id === $siteId
            && $variant->site_scope_key === $siteScopeKey
            && $variant->locale === $locale
            && $variant->template?->key === $templateKey
            && $variant->template->site_id === $siteId
            && $variant->template->site_scope_key === $siteScopeKey
            && ($variant->theme === null || in_array($variant->theme->site_scope_key, [$siteScopeKey, 'global'], true)),
            403,
        );

        return $variant;
    }
}
