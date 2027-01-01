<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailTemplateStatus;
use Capell\EmailStudio\Enums\EmailVariantStatus;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static EmailTemplateVariant run(EmailTemplateVariant $variant, ?int $approvedBy = null)
 */
class ActivateEmailTemplateVariantAction
{
    use AsFake;
    use AsObject;

    /** Account mails that are of no use without their link. */
    private const array MAILS_WITH_A_LINK = ['auth.reset-password', 'auth.verify-email'];

    public function handle(EmailTemplateVariant $variant, ?int $approvedBy = null): EmailTemplateVariant
    {
        return DB::transaction(function () use ($variant, $approvedBy): EmailTemplateVariant {
            $variant->loadMissing('template');
            $this->assertCarriesItsLink($variant);

            EmailTemplateVariant::query()
                ->where('email_template_id', $variant->email_template_id)
                ->where('site_scope_key', $variant->site_scope_key)
                ->when(
                    $variant->locale === null,
                    static fn (Builder $query): Builder => $query->whereNull('locale'),
                    static fn (Builder $query): Builder => $query->where('locale', $variant->locale),
                )
                ->where('status', EmailVariantStatus::Active)
                ->whereKeyNot($variant->getKey())
                ->update(['status' => EmailVariantStatus::Retired]);

            $variant->forceFill([
                'status' => EmailVariantStatus::Active,
                'approved_at' => now()->toImmutable(),
                'approved_by' => $approvedBy,
            ])->save();

            $variant->template?->forceFill([
                'status' => EmailTemplateStatus::Approved,
            ])->save();

            return $variant->refresh();
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertCarriesItsLink(EmailTemplateVariant $variant): void
    {
        if (! in_array($variant->template?->key, self::MAILS_WITH_A_LINK, true)) {
            return;
        }

        foreach ([$variant->html_body, $variant->text_body] as $index => $body) {
            // A plain text part that is empty is left out of the mail.
            if ($index === 1 && blank($body)) {
                continue;
            }

            if (preg_match('/\{\{\s*action_url\s*\}\}/', $body) !== 1) {
                throw ValidationException::withMessages([
                    'html_body' => __('capell-email-studio::templates.messages.link_missing', ['link' => '{{ action_url }}']),
                ]);
            }
        }
    }
}
