<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\RegisterAuthEmailTemplatesAction;
use Capell\EmailStudio\Actions\RenderEmailTemplateDefinitionAction;
use Capell\EmailStudio\Data\EmailContextData;
use Capell\EmailStudio\Data\EmailTemplateDefinitionData;
use Capell\EmailStudio\Support\EmailTemplateRegistry;

/*
 * Prettier's Blade plugin strips the space before an escaped `@{{ }}` echo, so
 * templates written that way render "HelloMorgan Lee," once formatted. The
 * templates keep their placeholders inside `@verbatim`; this renders each one
 * and reads the visible text the recipient actually sees.
 */
it('renders every auth email template with spaces around its placeholders', function (string $key, array $expectedPhrases): void {
    config([
        'app.name' => 'Northwind',
        'capell-email-studio.template_config_variables' => ['app.name'],
    ]);

    RegisterAuthEmailTemplatesAction::run();

    $definition = resolve(EmailTemplateRegistry::class)->findDefinition($key);

    expect($definition)->toBeInstanceOf(EmailTemplateDefinitionData::class);

    if (! $definition instanceof EmailTemplateDefinitionData) {
        return;
    }

    $rendered = RenderEmailTemplateDefinitionAction::run(
        definition: $definition,
        context: new EmailContextData(variables: [
            'name' => 'Morgan Lee',
            'email' => 'morgan@example.test',
            'action_url' => 'https://example.test/action',
            'expires_minutes' => 60,
            'login_time' => '2026-06-13 10:30',
            'ip_address' => '203.0.113.7',
        ]),
    );

    $visibleText = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($rendered->html))));

    expect($visibleText)->not->toContain('{{');

    foreach ($expectedPhrases as $phrase) {
        expect($visibleText)->toContain($phrase);
    }
})->with([
    'verify email' => ['auth.verify-email', ['Hello Morgan Lee,', 'Please verify morgan@example.test for Northwind.', 'This link expires in 60 minutes.']],
    'reset password' => ['auth.reset-password', ['Hello Morgan Lee,', 'reset your Northwind password.', 'This link expires in 60 minutes.']],
    'welcome' => ['auth.welcome', ['Hello Morgan Lee,', 'Welcome to Northwind. Your account is ready.']],
    'verified' => ['auth.verified', ['Hello Morgan Lee,', 'Your email address morgan@example.test has been verified for Northwind.']],
    'login' => ['auth.login', ['Hello Morgan Lee,', 'A login was recorded for morgan@example.test on Northwind.', 'Time: 2026-06-13 10:30 IP address: 203.0.113.7']],
    'lockout' => ['auth.lockout', ['Too many sign-in attempts were made for morgan@example.test on Northwind.', 'IP address: 203.0.113.7']],
    'password reset success' => ['auth.password-reset-success', ['Hello Morgan Lee,', 'Your Northwind password was reset successfully.']],
]);
