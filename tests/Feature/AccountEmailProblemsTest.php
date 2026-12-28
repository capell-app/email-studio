<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\EmailStudio\Actions\BuildAuthEmailMailMessageAction;
use Capell\EmailStudio\Exceptions\EmailTemplateRenderingException;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Providers\AuthEmailServiceProvider;
use Capell\EmailStudio\Settings\EmailStudioSettings;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\EmailStudio\Tests\Fixtures\MembersPanelProvider;
use Capell\EmailStudio\Tests\Fixtures\VerifiableUser;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Closure;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Override;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/** What happens when an account email cannot be built, and where its link leads outside a panel's own pages. */
final class AccountEmailProblemsTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    /** @var array{(Closure(mixed, string): (MailMessage|Mailable))|null, Closure|null, (Closure(mixed, string): (MailMessage|Mailable))|null, (Closure(mixed, string): string)|null} */
    private array $originalCallbacks;

    #[Test]
    public function a_reset_email_that_cannot_be_built_is_sent_plain_and_the_owner_is_told_why_once(): void
    {
        $owner = $this->createUserWithRole('super_admin');
        $person = User::factory()->create(['email' => 'morgan@example.test']);
        BuildAuthEmailMailMessageAction::mock()->shouldReceive('handle')->twice()->andThrow(EmailTemplateRenderingException::missingVariables(['shop_name']));
        $settings = resolve(EmailStudioSettings::class);
        $settings->mail_tracker_log_content = true;
        $settings->save();

        $person->notify(new ResetPassword('first-token'));
        $person->notify(new ResetPassword('second-token'));

        $emails = $this->emails();
        $this->assertCount(2, $emails);
        $this->assertSame('Reset your password', $emails[0]->getSubject());
        $this->assertStringContainsString('first-token', (string) $emails[0]->getHtmlBody());
        $this->assertSame(0, SentEmail::query()->count());

        $alerts = $owner->notifications()->get();
        $this->assertCount(1, $alerts);
        $alert = (string) json_encode($alerts->first()?->getAttribute('data'));
        $this->assertStringContainsString('sent without your template', $alert);
        $this->assertStringContainsString('shop_name', $alert);
        $this->assertStringNotContainsString('morgan@example.test', $alert);
        $this->assertStringNotContainsString('first-token', $alert);
        $this->assertSame(0, $person->notifications()->count());
    }

    #[Test]
    public function an_unexpected_error_is_not_quoted_to_the_owner(): void
    {
        $owner = $this->createUserWithRole('super_admin');
        VerifyEmail::createUrlUsing(static fn (): string => 'https://example.test/verify/signed');
        BuildAuthEmailMailMessageAction::mock()->shouldReceive('handle')->once()->andThrow(new RuntimeException('Failed for morgan@example.test'));

        $mail = (new VerifyEmail)->toMail(new User(['email' => 'morgan@example.test'])->forceFill(['id' => 40]));

        $this->assertInstanceOf(MailMessage::class, $mail);
        $this->assertSame('Verify your email address', $mail->subject);
        $alert = (string) json_encode($owner->notifications()->firstOrFail()->getAttribute('data'));
        $this->assertStringContainsString('application log', $alert);
        $this->assertStringNotContainsString('morgan@example.test', $alert);
    }

    #[Test]
    public function without_any_page_to_reset_a_password_the_error_is_kept_and_the_owner_is_told(): void
    {
        $owner = $this->createUserWithRole('super_admin');
        $this->panel('admin')->passwordReset(null, null);

        try {
            new ResetPassword('token-sentinel')->toMail(new User(['email' => 'morgan@example.test']));
            $this->fail('An email whose link leads nowhere was built.');
        } catch (RouteNotFoundException) {
            $alert = (string) json_encode($owner->notifications()->firstOrFail()->getAttribute('data'));
            $this->assertStringContainsString('was not sent', $alert);
            $this->assertStringNotContainsString('token-sentinel', $alert);
        }
    }

    #[Test]
    public function without_any_page_to_verify_an_address_the_error_is_kept_and_the_owner_is_told(): void
    {
        $owner = $this->createUserWithRole('super_admin');

        try {
            (new VerifyEmail)->toMail(new VerifiableUser(['email' => 'morgan@example.test'])->forceFill(['id' => 40]));
            $this->fail('An email whose link leads nowhere was built.');
        } catch (RouteNotFoundException) {
            $this->assertStringContainsString('was not sent', (string) json_encode($owner->notifications()->firstOrFail()->getAttribute('data')));
        }
    }

    #[Test]
    public function an_account_event_email_that_cannot_be_sent_is_reported_to_the_owner(): void
    {
        $owner = $this->createUserWithRole('super_admin');
        $this->sendWelcomeEmails();

        event(new Registered(User::factory()->create(['email' => 'morgan@example.test'])));

        $this->assertStringContainsString('was not sent', (string) json_encode($owner->notifications()->firstOrFail()->getAttribute('data')));
    }

    #[Test]
    public function laravels_own_notifications_use_the_applications_page_and_otherwise_the_panels(): void
    {
        $user = new VerifiableUser(['email' => 'morgan@example.test'])->forceFill(['id' => 40]);
        Filament::setCurrentPanel($this->panel('members'));

        $this->assertStringContainsString('/members/password-reset/reset', $this->htmlOf(new ResetPassword('token')->toMail($user)));
        $this->assertStringContainsString('/members/email-verification/verify/40', $this->htmlOf((new VerifyEmail)->toMail($user)));

        Route::get('/application/reset/{token}', static fn (): string => 'application')->name('password.reset');
        Route::get('/application/verify/{id}/{hash}', static fn (): string => 'application')->name('verification.verify');
        Route::getRoutes()->refreshNameLookups();

        $this->assertStringContainsString('/application/reset/token', $this->htmlOf(new ResetPassword('token')->toMail($user)));
        $this->assertStringContainsString('/application/verify/40', $this->htmlOf((new VerifyEmail)->toMail($user)));
    }

    #[Test]
    public function the_welcome_email_leads_to_the_sign_in_page_of_the_panel_someone_registered_on(): void
    {
        Queue::fake();
        EmailProfile::factory()->create(['is_default' => true]);
        $this->sendWelcomeEmails();
        Filament::setCurrentPanel($this->panel('members'));

        event(new Registered(User::factory()->create(['email' => 'morgan@example.test'])));

        $this->assertStringContainsString('/members/login', (string) EmailMessage::query()->firstOrFail()->rendered_html);
    }

    #[Before(100)]
    protected function preserveNotificationCallbacks(): void
    {
        $this->originalCallbacks = [VerifyEmail::$toMailCallback, VerifyEmail::$createUrlCallback, ResetPassword::$toMailCallback, ResetPassword::$createUrlCallback];
        VerifyEmail::$createUrlCallback = null;
        ResetPassword::$createUrlCallback = null;
    }

    #[Before(-100)]
    protected function prepareMail(): void
    {
        config(['mail.default' => 'array', 'queue.default' => 'sync', 'app.name' => 'Workflow site']);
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
        return [...parent::getPackageProviders($app), AuthEmailServiceProvider::class, AdminPanelProvider::class, MembersPanelProvider::class];
    }

    private function sendWelcomeEmails(): void
    {
        $settings = resolve(EmailStudioSettings::class);
        $settings->auth_send_welcome = true;
        $settings->save();
    }

    private function panel(string $id): Panel
    {
        $panel = Filament::getPanel($id);
        $this->assertInstanceOf(Panel::class, $panel);

        return $panel;
    }

    /** @return list<Email> */
    private function emails(): array
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $emails = [];

        foreach ($transport->messages() as $sent) {
            $this->assertInstanceOf(SentMessage::class, $sent);
            $email = $sent->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $email);
            $emails[] = $email;
        }

        return $emails;
    }

    private function htmlOf(mixed $mail): string
    {
        $this->assertInstanceOf(MailMessage::class, $mail);

        return (string) $mail->viewData['html'];
    }
}
