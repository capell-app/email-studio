<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Data\EmailContextData;
use Capell\EmailStudio\Data\EmailTemplateDefinitionData;
use Capell\EmailStudio\Data\EmailTemplatePreviewData;
use Capell\EmailStudio\Data\RenderedEmailData;
use Capell\EmailStudio\Models\EmailTemplateRegistration;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

class BuildEmailTemplatePreviewAction
{
    use AsFake;
    use AsObject;

    public function handle(EmailTemplateRegistration|EmailTemplateVariant $registration): EmailTemplatePreviewData
    {
        $variant = $registration instanceof EmailTemplateVariant
            ? ResolveEmailTemplateTestVariantAction::run($registration->id, $registration->template->key ?? '', $registration->site_id, $registration->site_scope_key, $registration->locale)
            : null;
        $templateKey = $registration instanceof EmailTemplateRegistration ? $registration->template_key : ($variant?->template->key ?? '');
        $definition = resolve(EmailTemplateRegistry::class)->findDefinition($templateKey, $variant?->locale);
        $sampleData = $definition instanceof EmailTemplateDefinitionData ? $definition->sampleVariables() : [];

        try {
            $rendered = $variant instanceof EmailTemplateVariant
                ? RenderEmailTemplateAction::run($variant, new EmailContextData(variables: $sampleData, preview: true))
                : RenderResolvedEmailTemplateAction::run(
                    templateKey: $templateKey,
                    context: new EmailContextData(variables: $sampleData, preview: true),
                    siteId: $registration->site_id,
                    siteScopeKey: $registration->site_scope_key,
                )->rendered;
        } catch (Throwable $throwable) {
            return new EmailTemplatePreviewData(
                rendered: null,
                sampleData: $sampleData,
                error: $throwable->getMessage(),
            );
        }

        return new EmailTemplatePreviewData(
            rendered: $rendered,
            sampleData: $sampleData,
            missingVariables: $this->missingVariables($rendered),
        );
    }

    /**
     * @return list<string>
     */
    private function missingVariables(RenderedEmailData $rendered): array
    {
        $renderedText = implode(' ', array_filter([
            $rendered->subject,
            $rendered->previewText,
            $rendered->html,
            $rendered->text,
        ]));

        preg_match_all('/{{\s*([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*)\s*}}/', $renderedText, $missingMatches);

        return array_values(array_unique($missingMatches[1]));
    }
}
