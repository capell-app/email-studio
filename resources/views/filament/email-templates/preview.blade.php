@php
    use Capell\EmailStudio\Actions\RenderResolvedEmailTemplateAction;
    use Capell\EmailStudio\Data\EmailContextData;
    use Capell\EmailStudio\Support\EmailTemplateRegistry;

    $definition = resolve(EmailTemplateRegistry::class)->findDefinition($record->template_key);
    $sampleData = $definition?->sampleVariables() ?? [];
    $rendered = null;
    $error = null;

    try {
        $rendered = RenderResolvedEmailTemplateAction::run(
            templateKey: $record->template_key,
            context: new EmailContextData(variables: $sampleData, preview: true),
            siteId: $record->site_id,
            siteScopeKey: $record->site_scope_key,
        )->rendered;
    } catch (Throwable $throwable) {
        $error = $throwable->getMessage();
    }

    $renderedText = implode(' ', array_filter([
        $rendered?->subject,
        $rendered?->previewText,
        $rendered?->html,
        $rendered?->text,
    ]));

    preg_match_all('/{{\s*([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*)\s*}}/', $renderedText, $missingMatches);
    $missingVariables = array_values(array_unique($missingMatches[1] ?? []));
@endphp

<div class="space-y-4">
    @if ($error !== null)
        <div class="rounded-md border border-danger-200 bg-danger-50 p-3 text-sm text-danger-700">{{ $error }}</div>
    @else
        @if ($missingVariables !== [])
            <div class="rounded-md border border-warning-200 bg-warning-50 p-3 text-sm text-warning-700">
                {{ __('capell-email-studio::templates.messages.missing_variables', ['variables' => implode(', ', $missingVariables)]) }}
            </div>
        @endif

        <div class="space-y-1">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ __('capell-email-studio::templates.fields.subject') }}</div>
            <div class="text-sm font-semibold text-gray-950 dark:text-white">{{ $rendered?->subject }}</div>
        </div>

        @if ($rendered?->previewText !== null)
            <div class="space-y-1">
                <div class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ __('capell-email-studio::templates.fields.preview_text') }}</div>
                <div class="text-sm text-gray-700 dark:text-gray-200">{{ $rendered->previewText }}</div>
            </div>
        @endif

        <iframe
            title="{{ __('capell-email-studio::templates.actions.preview') }}"
            sandbox
            srcdoc="{{ e($rendered?->html ?? '') }}"
            style="width:100%;min-height:520px;border:1px solid #d1d5db;border-radius:8px;background:white;"
        ></iframe>
    @endif
</div>
