<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\ResolveEmailTemplateVariantAction;
use Capell\EmailStudio\Models\EmailTemplate;
use Capell\EmailStudio\Models\EmailTemplateVariant;

// Red before: `locale in ('de', null)` never matches an empty language in SQL.
it('uses the version without a language for a language that has none of its own', function (): void {
    $template = EmailTemplate::factory()->create();
    $everyLanguage = EmailTemplateVariant::factory()->for($template, 'template')->create(['locale' => null, 'version' => 2]);
    $english = EmailTemplateVariant::factory()->for($template, 'template')->create(['locale' => 'en', 'version' => 1]);

    expect(data_get(ResolveEmailTemplateVariantAction::run($template, 'global', 'de'), 'id'))->toBe($everyLanguage->id)
        ->and(data_get(ResolveEmailTemplateVariantAction::run($template, 'global', 'en'), 'id'))->toBe($english->id);
});
