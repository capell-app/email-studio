<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\BuildAuthEmailMailMessageAction;
use Capell\EmailStudio\Actions\CreateDefaultEmailTemplateThemeAction;
use Capell\EmailStudio\Actions\CreateEmailTemplateOverrideAction;
use Capell\EmailStudio\Actions\EnsureDefaultEmailTemplateThemeAction;
use Capell\EmailStudio\Models\EmailTemplateTheme;

// Red before: templates looked for the theme whose key is "default" and never read the default flag.
it('dresses emails and new drafts in the theme the owner made the default', function (): void {
    CreateDefaultEmailTemplateThemeAction::run(null, 'global', 'default', 'Plain theme');
    $chosen = CreateDefaultEmailTemplateThemeAction::run(null, 'global', 'brand', 'Brand theme');

    $mail = BuildAuthEmailMailMessageAction::run('auth.reset-password', [
        'name' => 'Reader',
        'email' => 'reader@example.test',
        'action_url' => 'https://example.test/reset',
        'expires_minutes' => 60,
    ]);

    expect($mail->viewData['html'])->toContain('Brand theme')->not->toContain('Plain theme')
        ->and(CreateEmailTemplateOverrideAction::run('auth.reset-password')->email_template_theme_id)->toBe($chosen->getKey());
});

it('keeps the chosen default when no theme has the key "default"', function (): void {
    $chosen = CreateDefaultEmailTemplateThemeAction::run(null, 'global', 'brand', 'Brand theme');

    EnsureDefaultEmailTemplateThemeAction::run();

    expect(EmailTemplateTheme::query()->where('is_default', true)->sole()->is($chosen))->toBeTrue();
});
