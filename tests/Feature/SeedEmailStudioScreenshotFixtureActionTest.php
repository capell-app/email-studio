<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\SeedEmailStudioScreenshotFixtureAction;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Models\SentEmailUrlClicked;
use RuntimeException;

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
            ->and(SentEmail::query()->count())->toBe(1)
            ->and($second->content)->toContain('publishing request')
            ->and(SentEmailUrlClicked::query()->where('sent_email_id', 1)->count())->toBe(1);
    });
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
