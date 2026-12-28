<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Message;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

function sendPlainSiteMail(): string
{
    $sent = Mail::mailer('array')->html('<p>Your booking is confirmed.</p>', static function (Message $message): void {
        $message->from('site@example.test')->to('visitor@example.test')->subject('Booking');
    });
    throw_unless($sent instanceof SentMessage, RuntimeException::class, 'The message must be sent.');

    return $sent->toString();
}

it('neither records nor marks mail while Email Studio is off', function (Closure $turnOff): void {
    config()->set(['capell-email-studio.mail_tracker.inject_pixel' => true, 'capell-email-studio.mail_tracker.track_links' => true]);
    $turnOff();

    $mail = sendPlainSiteMail();

    expect($mail)->toContain('Your booking is confirmed.')
        ->not->toContain('<img')
        ->not->toContain('X-No-Track')
        ->not->toContain('X-Mailer-Hash')
        ->and(SentEmail::query()->count())->toBe(0);
})->with([
    'uninstalled' => [static fn () => CapellCore::markPackageUninstalled(EmailStudioServiceProvider::$packageName)],
    'disabled' => [static fn () => CapellCore::markPackageDisabled(EmailStudioServiceProvider::$packageName)],
]);

it('still sends mail when the package is only downloaded and its tables were never made', function (): void {
    CapellCore::markPackageUninstalled(EmailStudioServiceProvider::$packageName);
    Schema::drop('sent_emails_url_clicked');
    Schema::drop('sent_emails');

    expect(sendPlainSiteMail())->toContain('Your booking is confirmed.');
});

it('leaves no mark on an account email when the package is only downloaded', function (): void {
    CapellCore::markPackageUninstalled(EmailStudioServiceProvider::$packageName);
    Schema::drop('sent_emails_url_clicked');
    Schema::drop('sent_emails');

    $sent = Mail::mailer('array')->send([], ['__laravel_notification' => ResetPassword::class], static function (Message $message): void {
        $message->from('site@example.test')->to('editor@example.test')->subject('Reset your password')->html('<p>Reset it here.</p>');
    });

    expect($sent?->toString())->toContain('Reset it here.')->not->toContain('X-No-Track');
});

it('still deletes tracked mail past its retention period while Email Studio is off', function (): void {
    sendPlainSiteMail();
    SentEmail::query()->update(['created_at' => now()->subYear()]);
    CapellCore::markPackageUninstalled(EmailStudioServiceProvider::$packageName);

    sendPlainSiteMail();

    expect(SentEmail::query()->count())->toBe(0);
});

it('still records mail while Email Studio is on', function (): void {
    sendPlainSiteMail();

    expect(SentEmail::query()->count())->toBe(1);
});
