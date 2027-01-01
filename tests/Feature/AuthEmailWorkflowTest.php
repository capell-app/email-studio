<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Core\Facades\CapellCore;
use Capell\EmailStudio\Actions\BuildAuthEmailMailMessageAction;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Jobs\SendEmailJob;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Providers\AuthEmailServiceProvider;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Capell\EmailStudio\Settings\EmailStudioSettings;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Fixtures\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Override;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class AuthEmailWorkflowTest extends EmailStudioTestCase
{
    /** @var array{(Closure(mixed, string): (MailMessage|Mailable))|null, Closure|null, (Closure(mixed, string): (MailMessage|Mailable))|null, (Closure(mixed, string): string)|null} */
    private array $originalCallbacks;

    #[Test]
    public function verification_and_password_reset_notifications_render_the_registered_templates(): void
    {
        $user = new User(['name' => 'Morgan', 'email' => 'morgan@example.test']);
        $verification = (new VerifyEmail)->toMail($user);
        $reset = new ResetPassword('token-sentinel')->toMail($user);

        $this->assertInstanceOf(MailMessage::class, $verification);
        $this->assertInstanceOf(MailMessage::class, $reset);
        $this->assertSame('Verify your email address for Workflow site', $verification->subject);
        $this->assertStringContainsString('Morgan', (string) $verification->viewData['html']);
        $this->assertStringContainsString('<html lang="en">', (string) $verification->viewData['html']);
        $this->assertStringContainsString('https://example.test/verify/signed', (string) $verification->viewData['html']);
        $this->assertSame('Reset your Workflow site password', $reset->subject);
        $this->assertStringContainsString('https://example.test/reset/token-sentinel', (string) $reset->viewData['html']);
        $this->assertSame(0, EmailMessage::query()->count());
    }

    #[Test]
    public function a_person_who_works_in_german_gets_the_sign_in_mails_in_german(): void
    {
        app()->setLocale('de');

        $user = new User(['name' => 'Morgan', 'email' => 'morgan@example.test']);
        $mails = [
            'https://example.test/verify/signed' => (new VerifyEmail)->toMail($user),
            'https://example.test/reset/token-sentinel' => new ResetPassword('token-sentinel')->toMail($user),
        ];

        foreach ($mails as $link => $mail) {
            $this->assertInstanceOf(MailMessage::class, $mail);
            $html = (string) $mail->viewData['html'];

            $this->assertStringContainsString($link, $html);
            $this->assertStringContainsString('Guten Tag Morgan', $html);
            $this->assertStringContainsString('<html lang="de">', $html);
            $this->assertStringNotContainsString('Hello', $html);
            $this->assertStringNotContainsString('This link', $html . $mail->viewData['text']);
            $this->assertStringNotContainsString('your', $mail->subject);
        }
    }

    #[Test]
    public function disabled_replacements_keep_laravel_notification_actions(): void
    {
        $settings = resolve(EmailStudioSettings::class);
        $settings->auth_replace_verification = false;
        $settings->auth_replace_password_reset = false;
        $settings->save();

        $user = new User(['email' => 'morgan@example.test']);

        $verification = (new VerifyEmail)->toMail($user);
        $reset = new ResetPassword('disabled-token')->toMail($user);

        $this->assertInstanceOf(MailMessage::class, $verification);
        $this->assertInstanceOf(MailMessage::class, $reset);
        $this->assertSame('https://example.test/verify/signed', $verification->actionUrl);
        $this->assertSame('https://example.test/reset/disabled-token', $reset->actionUrl);
        $this->assertSame('Verify your email address', $verification->subject);
        $this->assertSame('Reset your password', $reset->subject);
    }

    #[Test]
    public function rendering_errors_fall_back_to_working_notification_links(): void
    {
        BuildAuthEmailMailMessageAction::mock()->shouldReceive('handle')->twice()->andThrow(new RuntimeException('Template unavailable.'));
        $user = new User(['email' => 'morgan@example.test']);

        $verification = (new VerifyEmail)->toMail($user);
        $reset = new ResetPassword('fallback-token')->toMail($user);
        $this->assertInstanceOf(MailMessage::class, $verification);
        $this->assertInstanceOf(MailMessage::class, $reset);
        $this->assertSame('https://example.test/verify/signed', $verification->actionUrl);
        $this->assertSame('https://example.test/reset/fallback-token', $reset->actionUrl);
    }

    #[Test]
    public function enabled_auth_events_queue_frozen_messages_for_the_account_address(): void
    {
        Queue::fake();
        EmailProfile::factory()->create(['provider' => EmailProviderType::Fake, 'is_default' => true]);
        $settings = resolve(EmailStudioSettings::class);
        $settings->auth_send_welcome = true;
        $settings->auth_send_verified = true;
        $settings->auth_send_login = true;
        $settings->auth_send_lockout = true;
        $settings->auth_send_password_reset_success = true;
        $settings->save();

        $user = User::factory()->create(['name' => 'Morgan', 'email' => 'morgan@example.test']);

        $this->dispatchLifecycleEvents($user);

        $messages = EmailMessage::query()->with('recipients')->get();
        $this->assertCount(5, $messages);
        $this->assertEqualsCanonicalizing([
            'Welcome to Workflow site',
            'Your Workflow site email is verified',
            'New login to Workflow site',
            'Login temporarily locked for Workflow site',
            'Your Workflow site password was reset',
        ], $messages->pluck('subject')->all());
        foreach ($messages as $message) {
            $this->assertSame(EmailMessageStatus::Queued, $message->status);
            $this->assertSame(['morgan@example.test'], $message->recipients->pluck('email')->all());
            $this->assertSame('auth', $message->triggered_by_type);
            $this->assertInstanceOf(CarbonImmutable::class, $message->queued_at);
            $this->assertStringContainsString('Workflow site', $message->subject);
            $this->assertStringNotContainsString('{{', (string) $message->rendered_html);
        }

        Queue::assertPushed(SendEmailJob::class, 5);
    }

    #[Test]
    public function auth_events_queue_no_mail_while_email_studio_is_disabled_and_resume_once_re_enabled(): void
    {
        Queue::fake();
        EmailProfile::factory()->create(['provider' => EmailProviderType::Fake, 'is_default' => true]);
        $settings = resolve(EmailStudioSettings::class);
        $settings->auth_send_welcome = true;
        $settings->save();

        $user = User::factory()->create(['email' => 'morgan@example.test']);

        CapellCore::markPackageDisabled(EmailStudioServiceProvider::$packageName);
        Event::dispatch(new Registered($user));

        $this->assertSame(0, EmailMessage::query()->count());
        Queue::assertNothingPushed();

        CapellCore::markPackageInstalled(EmailStudioServiceProvider::$packageName);
        Event::dispatch(new Registered($user));

        $this->assertSame(1, EmailMessage::query()->count());
        Queue::assertPushed(SendEmailJob::class, 1);
    }

    #[Test]
    public function disabled_auth_events_and_lockouts_without_an_address_do_not_queue_mail(): void
    {
        Queue::fake();
        $this->dispatchLifecycleEvents(User::factory()->create(['email' => 'morgan@example.test']));
        $settings = resolve(EmailStudioSettings::class);
        $settings->auth_send_lockout = true;
        $settings->save();
        Event::dispatch(new Lockout(Request::create('/login', 'POST')));

        $this->assertSame(0, EmailMessage::query()->count());
        Queue::assertNothingPushed();
    }

    #[Test]
    public function lifecycle_email_failure_does_not_break_the_auth_event(): void
    {
        $settings = resolve(EmailStudioSettings::class);
        $settings->auth_send_welcome = true;
        $settings->save();

        Event::dispatch(new Registered(User::factory()->create(['email' => 'morgan@example.test'])));

        $this->assertSame(0, EmailMessage::query()->count());
    }

    #[Before(100)]
    protected function preserveNotificationCallbacks(): void
    {
        $this->originalCallbacks = [VerifyEmail::$toMailCallback, VerifyEmail::$createUrlCallback, ResetPassword::$toMailCallback, ResetPassword::$createUrlCallback];
    }

    #[Before(-100)]
    protected function configureNotificationLinks(): void
    {
        VerifyEmail::createUrlUsing(static fn (): string => 'https://example.test/verify/signed');
        ResetPassword::createUrlUsing(static fn (mixed $user, string $token): string => 'https://example.test/reset/' . $token);
        config(['app.name' => 'Workflow site']);
    }

    #[After(-100)]
    protected function restoreNotificationCallbacks(): void
    {
        [VerifyEmail::$toMailCallback, VerifyEmail::$createUrlCallback, ResetPassword::$toMailCallback, ResetPassword::$createUrlCallback] = $this->originalCallbacks;
    }

    /** @return array<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), AuthEmailServiceProvider::class];
    }

    private function dispatchLifecycleEvents(User $user): void
    {
        Event::dispatch(new Registered($user));
        $verifiable = new class extends User implements MustVerifyEmail {};
        $verifiable->setRawAttributes($user->getAttributes(), true);
        Event::dispatch(new Verified($verifiable));
        Event::dispatch(new Login('web', $user, false));
        Event::dispatch(new PasswordReset($user));
        Event::dispatch(new Lockout(Request::create('/login', 'POST', ['email' => $user->email])));
    }
}
