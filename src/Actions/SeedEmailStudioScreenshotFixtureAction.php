<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Models\EmailTemplateVariant;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Models\SentEmailUrlClicked;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Capell\ScreenshotFixtures\FixtureState;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

final class SeedEmailStudioScreenshotFixtureAction
{
    private const string ClickHash = 'c5a4385d8e8d4f90a7d0e4f5b2c1a390';

    private const string EmailHash = '7a8d1f40c3e64b5d9f7a2c1b6e4d8092';

    private const int SentEmailId = 1;

    public static function run(): SentEmail
    {
        self::assertDisposableScreenshotEnvironment();

        require_once (str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/scripts/screenshots/FixtureState.php';
        FixtureState::boot();

        return (new SentEmail)->getConnection()->transaction(static function (): SentEmail {
            self::seedTemplateVariant();

            $sentEmail = SentEmail::query()->find(self::SentEmailId);

            throw_if(
                $sentEmail instanceof SentEmail && $sentEmail->hash !== self::EmailHash,
                RuntimeException::class,
                'Sent email row 1 is already owned by another record.',
            );

            if (! $sentEmail instanceof SentEmail) {
                $sentEmail = new SentEmail;
                $sentEmail->id = self::SentEmailId;
            }

            $sentEmail->fill([
                'hash' => self::EmailHash,
                'headers' => "From: Capell <notifications@example.test>\r\nTo: Morgan Lee <morgan@example.test>\r\nSubject: Your publishing request is ready",
                'sender_name' => 'Capell',
                'sender_email' => 'notifications@example.test',
                'recipient_name' => 'Morgan Lee',
                'recipient_email' => 'morgan@example.test',
                'subject' => 'Your publishing request is ready',
                'content' => '<h1>Your publishing request is ready</h1><p>Review the approved changes and publish when you are ready.</p>',
                'opens' => 2,
                'clicks' => 1,
                'message_id' => '<capell-screenshot-record-state@example.test>',
                'meta' => collect(['capell.screenshot_fixture' => 'record-state']),
                'opened_at' => now()->subMinutes(15),
                'clicked_at' => now()->subMinutes(5),
            ])->save();

            SentEmailUrlClicked::query()->updateOrCreate(
                ['hash' => self::ClickHash],
                [
                    'sent_email_id' => $sentEmail->getKey(),
                    'url' => 'https://example.test/admin/publishing-studio',
                    'clicks' => 1,
                ],
            );

            foreach (['Confirm your studio account', 'Your workshop booking is confirmed'] as $offset => $subject) {
                $hash = hash('sha256', 'capell-screenshot-email:' . $subject);
                SentEmail::query()->updateOrCreate(['hash' => $hash], [
                    'sender_name' => 'Studio team', 'sender_email' => 'studio@example.test',
                    'recipient_name' => 'Morgan Lee', 'recipient_email' => 'morgan@example.test',
                    'subject' => $subject, 'content' => '<h1>' . $subject . '</h1><p>Your next step is ready.</p>',
                    'headers' => 'Subject: ' . $subject,
                    'message_id' => '<' . $hash . '@example.test>',
                    'opens' => $offset + 1, 'clicks' => 0,
                    'meta' => collect(['capell.screenshot_fixture' => 'record-state']),
                ]);
            }

            return $sentEmail->refresh();
        });
    }

    public static function seedTemplateVariant(): EmailTemplateVariant
    {
        self::assertDisposableScreenshotEnvironment();

        require_once (str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/scripts/screenshots/FixtureState.php';
        FixtureState::boot();

        self::registerTemplateSamplesIfDisposable();
        RegisterEmailTemplateAction::run('auth.verify-email', 'Verify email address', ['name', 'email', 'action_url', 'expires_minutes', 'config.app.name'], isStaticRenderable: true);

        $variant = EmailTemplateVariant::query()
            ->whereHas('template', static fn (Builder $query): Builder => $query->where('key', 'auth.verify-email'))
            ->where('site_scope_key', 'global')
            ->where('locale', 'en')
            ->first();

        if (! $variant instanceof EmailTemplateVariant) {
            $variant = CreateEmailTemplateOverrideAction::run('auth.verify-email', locale: 'en');
        }

        $variant->update(['subject' => 'Confirm your studio account', 'preview_text' => 'Finish setting up your publishing account.']);

        return $variant->refresh();
    }

    // Definitions are process-local: the workbench providers also apply these
    // samples on browser requests, after the normal customer defaults boot.
    public static function registerTemplateSamplesIfDisposable(): void
    {
        if (! self::isDisposableScreenshotEnvironment()) {
            return;
        }

        RegisterAuthEmailTemplatesAction::run();
        $definition = resolve(EmailTemplateRegistry::class)->findDefinition('auth.verify-email');
        if ($definition === null) {
            throw new RuntimeException('The verification email screenshot definition is missing.');
        }

        $definition->sampleData = array_replace($definition->sampleData, [
            'name' => 'Morgan Lee',
            'email' => 'morgan@example.test',
            'action_url' => 'https://example.test/email/verify/signed-url',
        ]);
    }

    private static function assertDisposableScreenshotEnvironment(): void
    {
        throw_unless(
            self::isDisposableScreenshotEnvironment(),
            RuntimeException::class,
            'Email Studio screenshot fixtures require the explicit disposable local screenshot environment.',
        );
    }

    private static function isDisposableScreenshotEnvironment(): bool
    {
        $configuredAppPath = getenv('CAPELL_SCREENSHOT_APP_PATH');
        $basePath = realpath(base_path());
        $appPath = is_string($configuredAppPath) ? realpath($configuredAppPath) : false;

        return self::isLocalOrTestingEnvironment()
            && in_array(getenv('CAPELL_SCREENSHOT_FIXTURE'), ['1', 'true', 'record-state'], true)
            && is_string($basePath)
            && is_string($appPath)
            && $basePath === $appPath
                && ($basePath === realpath((str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/vendor/orchestra/testbench-core/laravel')
                    || str_starts_with($basePath, (str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/tmp/testbench-skeletons/'));
    }

    private static function isLocalOrTestingEnvironment(): bool
    {
        $environment = app()->bound('config') ? config('app.env') : getenv('APP_ENV');

        return in_array($environment, ['local', 'testing'], true);
    }
}
