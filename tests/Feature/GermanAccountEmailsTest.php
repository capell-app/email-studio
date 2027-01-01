<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\BuildAuthEmailMailMessageAction;
use Capell\EmailStudio\Actions\RegisterAuthEmailTemplatesAction;
use Capell\EmailStudio\Support\EmailTemplateRegistry;

// Red before: the built-in texts existed in English only, so a German reader got an English email.
it("writes the built-in password reset email in the reader's language", function (): void {
    $variables = [
        'name' => 'Reader',
        'email' => 'reader@example.test',
        'action_url' => 'https://example.test/reset',
        'expires_minutes' => 60,
    ];

    app()->setLocale('de');
    $german = BuildAuthEmailMailMessageAction::run('auth.reset-password', $variables);

    app()->setLocale('fr');
    $other = BuildAuthEmailMailMessageAction::run('auth.reset-password', $variables);

    expect($german->subject)->toContain('Passwort')
        ->and($german->viewData['html'])->toContain('Passwort zurücksetzen')->toContain('https://example.test/reset')
        ->and($other->subject)->toContain('password');
});

it('has every built-in account email in German with the same variables', function (): void {
    RegisterAuthEmailTemplatesAction::run();
    $registry = resolve(EmailTemplateRegistry::class);

    foreach ($registry->definitions('en') as $key => $english) {
        if (! str_starts_with($key, 'auth.')) {
            continue;
        }

        $german = $registry->findDefinition($key, 'de');

        expect($german?->defaultLocale)->toBe('de')
            ->and($german?->variableNames())->toBe($english->variableNames());
    }
});
