<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\RegisterAuthEmailTemplatesAction;
use Capell\EmailStudio\Actions\SendEmailAction;
use Capell\EmailStudio\Data\EmailAddressData;
use Capell\EmailStudio\Data\EmailHeaderData;
use Capell\EmailStudio\Data\SendEmailData;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Exceptions\EmailStudioSendingException;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Spatie\LaravelData\DataCollection;

function sendAccountEmail(): void
{
    RegisterAuthEmailTemplatesAction::run();

    SendEmailAction::run(new SendEmailData(
        templateKey: 'auth.welcome',
        to: new DataCollection(EmailAddressData::class, [new EmailAddressData('morgan@example.test')]),
        cc: new DataCollection(EmailAddressData::class, []),
        bcc: new DataCollection(EmailAddressData::class, []),
        siteId: null,
        siteScopeKey: 'global',
        emailProfileId: null,
        variables: ['name' => 'Morgan', 'email' => 'morgan@example.test', 'action_url' => 'https://example.test/login'],
        headers: new DataCollection(EmailHeaderData::class, []),
        triggeredByType: 'auth',
        triggeredById: null,
        queue: true,
    ));
}

// Bug: a fresh install has no delivery profile, so every transactional send throws until an admin finds and creates one.
it('creates a default delivery profile on install so a fresh install can send', function (): void {
    Queue::fake();
    config(['mail.from.address' => 'noreply@shop.example', 'mail.from.name' => 'Shop']);

    expect(EmailProfile::query()->count())->toBe(0)
        ->and(fn () => sendAccountEmail())->toThrow(EmailStudioSendingException::class);

    $exitCode = Artisan::call('capell-email-studio:install');

    $profile = EmailProfile::query()->sole();

    $output = Artisan::output();

    expect($exitCode)->toBe(Command::SUCCESS)
        ->and($output)->toContain('created a default delivery profile')
        ->and($profile->is_default)->toBeTrue()
        ->and($profile->site_scope_key)->toBe('global')
        ->and($profile->from_email)->toBe('noreply@shop.example')
        ->and($profile->from_name)->toBe('Shop');

    sendAccountEmail();

    expect(EmailMessage::query()->sole()->status)->toBe(EmailMessageStatus::Queued);
});

// Bug: with no real sender address the install must say what is missing instead of inventing a profile or staying silent.
it('explains the missing sender instead of creating a profile when the app has no real sender address', function (): void {
    config(['mail.from.address' => 'hello@example.com']);

    $exitCode = Artisan::call('capell-email-studio:install');

    $output = Artisan::output();

    expect($exitCode)->toBe(Command::SUCCESS)
        ->and(EmailProfile::query()->count())->toBe(0)
        ->and($output)->toContain('MAIL_FROM_ADDRESS')
        ->and($output)->toContain('Delivery profiles');
});

// Bug: re-running install must not replace or duplicate a profile an admin already configured.
it('leaves an existing default profile alone when install runs again', function (): void {
    config(['mail.from.address' => 'noreply@shop.example']);
    $existing = EmailProfile::factory()->create(['is_default' => true, 'from_email' => 'team@custom.example']);

    Artisan::call('capell-email-studio:install');

    expect(EmailProfile::query()->count())->toBe(1)
        ->and($existing->refresh()->from_email)->toBe('team@custom.example')
        ->and(Artisan::output())->toContain('already has a default delivery profile');
});
