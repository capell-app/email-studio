<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Models\SentEmailUrlClicked;
use RuntimeException;

final class SeedEmailStudioScreenshotFixtureAction
{
    private const string ClickHash = 'c5a4385d8e8d4f90a7d0e4f5b2c1a390';

    private const string EmailHash = '7a8d1f40c3e64b5d9f7a2c1b6e4d8092';

    private const int SentEmailId = 1;

    public static function run(): SentEmail
    {
        self::assertDisposableScreenshotEnvironment();

        return (new SentEmail)->getConnection()->transaction(static function (): SentEmail {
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

            return $sentEmail->refresh();
        });
    }

    private static function assertDisposableScreenshotEnvironment(): void
    {
        $configuredAppPath = getenv('CAPELL_SCREENSHOT_APP_PATH');
        $basePath = realpath(base_path());
        $appPath = is_string($configuredAppPath) ? realpath($configuredAppPath) : false;

        throw_unless(
            self::isLocalOrTestingEnvironment()
                && in_array(getenv('CAPELL_SCREENSHOT_FIXTURE'), ['1', 'true', 'record-state'], true)
                && is_string($basePath)
                && is_string($appPath)
                && $basePath === $appPath,
            RuntimeException::class,
            'Email Studio screenshot fixtures require the explicit disposable local screenshot environment.',
        );
    }

    private static function isLocalOrTestingEnvironment(): bool
    {
        $environment = app()->bound('config') ? config('app.env') : getenv('APP_ENV');

        return in_array($environment, ['local', 'testing'], true);
    }
}
