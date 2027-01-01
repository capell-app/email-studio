<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailVariantStatus;
use Capell\EmailStudio\Models\EmailTemplate;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * A new draft with the words of a version that people receive, or received before. The version itself stays as it is.
 *
 * @method static EmailTemplateVariant run(EmailTemplateVariant $variant, ?EmailTemplate $into = null)
 */
final class CopyEmailTemplateVariantAction
{
    use AsFake;
    use AsObject;

    /**
     * @param  EmailTemplate|null  $into  the template of a site that starts from the version for all sites
     */
    public function handle(EmailTemplateVariant $variant, ?EmailTemplate $into = null): EmailTemplateVariant
    {
        return DB::transaction(static function () use ($variant, $into): EmailTemplateVariant {
            $templateId = $into->id ?? $variant->email_template_id;
            $siteScopeKey = $into->site_scope_key ?? $variant->site_scope_key;
            $latest = EmailTemplateVariant::query()
                ->where('email_template_id', $templateId)
                ->where('site_scope_key', $siteScopeKey)
                ->lockForUpdate()
                ->max('version');

            $draft = $variant->replicate();
            $draft->forceFill([
                'email_template_id' => $templateId,
                'site_id' => $into instanceof EmailTemplate ? $into->site_id : $variant->site_id,
                'site_scope_key' => $siteScopeKey,
                'status' => EmailVariantStatus::Draft,
                'version' => (is_numeric($latest) ? (int) $latest : 0) + 1,
                'approved_at' => null,
                'approved_by' => null,
            ])->save();

            return $draft;
        });
    }
}
