<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\RegisterAuthEmailTemplatesAction;
use Capell\EmailStudio\Actions\SeedEmailStudioScreenshotFixtureAction;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Models\SentEmailUrlClicked;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Illuminate\Support\Facades\Artisan;

function withEmailStudioScreenshotFixtureEnvironment(Closure $callback): void
{
    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());
    putenv('APP_ENV=testing');

    try {
        $callback();
    } finally {
        putenv('CAPELL_SCREENSHOT_FIXTURE');
        putenv('CAPELL_SCREENSHOT_APP_PATH');
        putenv('APP_ENV');
    }
}

it('seeds the exact sent email detail row with stored content and one tracked click', function (): void {
    withEmailStudioScreenshotFixtureEnvironment(function (): void {
        $first = SeedEmailStudioScreenshotFixtureAction::run();
        $second = SeedEmailStudioScreenshotFixtureAction::run();

        expect($first->getKey())->toBe(1)
            ->and($second->getKey())->toBe(1)
            ->and(SentEmail::query()->count())->toBe(3)
            ->and(EmailTemplateVariant::query()->count())->toBe(1)
            ->and(EmailTemplateVariant::query()->sole()->subject)->toBe('Confirm your studio account')
            ->and($second->content)->toContain('publishing request')
            ->and(SentEmailUrlClicked::query()->where('sent_email_id', 1)->count())->toBe(1);
    });
});

it('prepares sent email detail and filters the template index using the declared capture manifest', function (): void {
    $manifest = capell_json_file_array(dirname(__DIR__, 2) . '/docs/screenshots.json');
    withEmailStudioScreenshotFixtureEnvironment(function () use ($manifest): void {
        expect(SentEmail::query()->count())->toBe(0);
        $commands = $manifest['fixtureCommands'] ?? null;
        if (! is_array($commands)) {
            throw new LogicException('Screenshot fixture commands must be an array.');
        }

        foreach ($commands as $command) {
            if (! is_string($command)) {
                throw new LogicException('Screenshot fixture commands must be strings.');
            }

            expect(Artisan::call($command . ' --force'))->toBe(0, Artisan::output());
        }

        expect(SentEmail::query()->findOrFail(1)->content)->toContain('publishing request')
            ->and(SentEmail::query()->count())->toBe(3);
    });
    $entries = $manifest['entries'] ?? null;
    if (! is_array($entries)) {
        throw new LogicException('Screenshot entries must be an array.');
    }

    $capture = collect($entries)->firstWhere('id', 'email-template-preview-send-test');
    if (! is_array($capture)) {
        throw new LogicException('The email template preview capture must exist.');
    }

    $steps = $capture['beforeWait'] ?? null;
    if (! is_array($steps)) {
        throw new LogicException('The preview capture must declare its preparation steps.');
    }

    $search = $steps[0] ?? null;
    $preview = $steps[1] ?? null;
    if (! is_array($search) || ! is_array($preview)) {
        throw new LogicException('The preview capture must search before opening Preview.');
    }

    expect($search)->toMatchArray([
        'type' => 'fill', 'selector' => '.fi-ta-search-field input', 'value' => 'Verify email address',
    ])->and($preview['type'] ?? null)->toBe('click');
});

it('refuses to overwrite a non-fixture sent email detail row', function (): void {
    SentEmail::query()->forceCreate([
        'id' => 1,
        'hash' => 'not-the-screenshot-fixture-record',
        'subject' => 'Human mail',
    ]);

    withEmailStudioScreenshotFixtureEnvironment(function (): void {
        expect(fn (): SentEmail => SeedEmailStudioScreenshotFixtureAction::run())
            ->toThrow(RuntimeException::class, 'row 1 is already owned');
    });
});

it('refuses to seed outside the explicit disposable screenshot environment', function (): void {
    expect(fn (): SentEmail => SeedEmailStudioScreenshotFixtureAction::run())
        ->toThrow(RuntimeException::class, 'explicit disposable local screenshot environment');
});

it('prepares a real template variant without altering existing sent snapshots', function (): void {
    SentEmail::query()->forceCreate(['id' => 1, 'hash' => 'existing-delivery', 'subject' => 'Existing snapshot']);
    withEmailStudioScreenshotFixtureEnvironment(function (): void {
        $first = SeedEmailStudioScreenshotFixtureAction::seedTemplateVariant();
        $second = SeedEmailStudioScreenshotFixtureAction::seedTemplateVariant();
        expect($second->getKey())->toBe($first->getKey())
            ->and($second->subject)->toBe('Confirm your studio account')
            ->and(resolve(EmailTemplateRegistry::class)->findDefinition('auth.verify-email')?->sampleVariables())->toMatchArray([
                'name' => 'Morgan Lee',
                'email' => 'morgan@example.test',
                'action_url' => 'https://example.test/email/verify/signed-url',
            ])
            ->and(SentEmail::query()->sole()->subject)->toBe('Existing snapshot');
    });
});

it('applies fixture samples to a fresh request registry without persisting rows and preserves customer defaults outside capture', function (): void {
    RegisterAuthEmailTemplatesAction::run();
    SeedEmailStudioScreenshotFixtureAction::registerTemplateSamplesIfDisposable();
    expect(resolve(EmailTemplateRegistry::class)->findDefinition('auth.verify-email')?->sampleVariables()['email'])->toBe('ben@example.com');

    withEmailStudioScreenshotFixtureEnvironment(function (): void {
        SeedEmailStudioScreenshotFixtureAction::registerTemplateSamplesIfDisposable();
        expect(resolve(EmailTemplateRegistry::class)->findDefinition('auth.verify-email')?->sampleVariables()['email'])->toBe('morgan@example.test')
            ->and(EmailTemplateVariant::query()->count())->toBe(0);
    });
});
