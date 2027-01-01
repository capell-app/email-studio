<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Actions\Auth\SendAddressConfirmationLinkAction;
use Capell\Admin\Actions\EnsureCapellPermissionsAction;
use Capell\Admin\Actions\SeedDefaultRolesAction;
use Capell\Admin\Enums\RolePreset;
use Capell\Admin\Filament\Pages\Auth\AcceptInvitation;
use Capell\Admin\Filament\Pages\Auth\RequestLoginLink;
use Capell\Admin\Filament\Pages\Auth\SignInWithLink;
use Capell\Admin\Filament\Resources\Users\Pages\ListUsers;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Providers\AuthEmailServiceProvider;
use Capell\EmailStudio\Settings\EmailStudioSettings;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\EmailStudio\Tests\Fixtures\MembersPanelProvider;
use Capell\EmailStudio\Tests\Fixtures\VerifiableUser;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Closure;
use Filament\Auth\Pages\EmailVerification\EmailVerificationPrompt;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword as ResetPasswordPage;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Iterator;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/**
 * Every email about someone's account is asked for on a panel's own page, delivered to a mailbox in
 * memory, and its link is opened and used, so an account email that cannot be sent or whose link
 * leads nowhere fails here.
 */
final class AccountEmailsThroughThePanelTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    private const string PASSWORD = 'a-long-new-password';

    /** @var array{(Closure(mixed, string): (MailMessage|Mailable))|null, Closure|null, (Closure(mixed, string): (MailMessage|Mailable))|null, (Closure(mixed, string): string)|null} */
    private array $originalCallbacks;

    /** @return Iterator<string, array{string, bool}> */
    public static function panelsAndRoutes(): Iterator
    {
        yield 'admin, no application routes' => ['admin', false];
        yield 'admin, the application has its own' => ['admin', true];
        yield 'another panel, no application routes' => ['members', false];
        yield 'another panel, the application has its own' => ['members', true];
    }

    /** @return Iterator<string, array{bool}> */
    public static function applicationRoutes(): Iterator
    {
        yield 'no application routes' => [false];
        yield 'the application has its own' => [true];
    }

    #[Test]
    #[DataProvider('panelsAndRoutes')]
    public function a_forgotten_password_is_reset_from_the_link_of_the_panel_that_was_asked(string $panel, bool $applicationRoutes): void
    {
        $this->addApplicationRoutes($applicationRoutes);
        $user = $this->createUserWithRole('super_admin', ['email' => 'owner@example.test']);
        Filament::setCurrentPanel($this->panel($panel));

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'owner@example.test'])
            ->call('request')
            ->assertHasNoFormErrors();

        $email = $this->onlyEmailTo('owner@example.test');
        $url = $this->linkIn($email);

        $this->assertSame('Reset your Workflow site password', $email->getSubject());
        $this->assertSame('/' . $this->panel($panel)->getPath() . '/password-reset/reset', parse_url($url, PHP_URL_PATH));
        $this->get($url)->assertSuccessful();

        Livewire::withQueryParams($this->queryOf($url))->test(ResetPasswordPage::class)
            ->fillForm(['password' => self::PASSWORD, 'passwordConfirmation' => self::PASSWORD])
            ->call('resetPassword')
            ->assertHasNoFormErrors();

        $this->assertTrue(auth()->attempt(['email' => 'owner@example.test', 'password' => self::PASSWORD]));
        $this->assertTrue($user->is(auth()->user()));
    }

    #[Test]
    #[DataProvider('applicationRoutes')]
    public function an_address_is_verified_from_the_link_of_the_panel_that_was_asked(bool $applicationRoutes): void
    {
        $this->addApplicationRoutes($applicationRoutes);
        $this->createUserWithRole('super_admin', ['email' => 'member@example.test', 'email_verified_at' => null]);
        config(['auth.providers.users.model' => VerifiableUser::class]);
        $member = VerifiableUser::query()->where('email', 'member@example.test')->firstOrFail();
        Filament::setCurrentPanel($this->panel('members'));
        $this->actingAs($member);

        Livewire::test(EmailVerificationPrompt::class)->callAction('resendNotification');

        $url = $this->linkIn($this->onlyEmailTo('member@example.test'));

        $this->assertStringStartsWith('/members/email-verification/verify/', (string) parse_url($url, PHP_URL_PATH));
        $this->get($url)->assertRedirect();
        $this->assertTrue($member->refresh()->hasVerifiedEmail());
    }

    #[Test]
    #[DataProvider('applicationRoutes')]
    public function an_invited_person_chooses_a_password_and_gets_in(bool $applicationRoutes): void
    {
        $this->addApplicationRoutes($applicationRoutes);
        $this->trackEverything();
        $this->actingAsAdmin();

        Livewire::test(ListUsers::class)
            ->callAction('inviteUser', ['name' => 'New Colleague', 'email' => 'colleague@example.test', 'preset' => RolePreset::Editor->value])
            ->assertHasNoActionErrors();

        $url = $this->linkIn($this->onlyEmailTo('colleague@example.test'));
        auth()->logout();

        $this->get($url)->assertSuccessful()->assertSee('colleague@example.test');
        Livewire::withQueryParams($this->queryOf($url))->test(AcceptInvitation::class)
            ->fillForm(['password' => self::PASSWORD, 'passwordConfirmation' => self::PASSWORD])
            ->call('accept')
            ->assertHasNoFormErrors();

        $this->assertSame('colleague@example.test', $this->authenticatedUser()->email);
        $this->assertNoCopyKept();
    }

    #[Test]
    #[DataProvider('applicationRoutes')]
    public function a_sign_in_link_signs_the_person_in(bool $applicationRoutes): void
    {
        $this->addApplicationRoutes($applicationRoutes);
        $this->trackEverything();
        config(['capell-admin.login_links.email_requests' => true]);
        $user = $this->createUserWithRole('super_admin', ['email' => 'owner@example.test']);

        Livewire::test(RequestLoginLink::class)
            ->fillForm(['email' => 'owner@example.test'])
            ->call('request')
            ->assertHasNoFormErrors();

        $url = $this->linkIn($this->onlyEmailTo('owner@example.test'));

        $this->get($url)->assertSuccessful();
        Livewire::withQueryParams($this->queryOf($url))->test(SignInWithLink::class)->call('signIn');

        $this->assertTrue($user->is(auth()->user()));
        $this->assertNoCopyKept();
    }

    #[Test]
    public function a_link_that_confirms_an_address_is_sent_like_the_other_account_mails(): void
    {
        $this->trackEverything();
        $person = $this->createUserWithRole('super_admin', ['email' => 'owner@example.test']);
        $person->forceFill(['email_verified_at' => null])->save();

        SendAddressConfirmationLinkAction::run($person->refresh(), $person);

        $this->get($this->linkIn($this->onlyEmailTo('owner@example.test')))->assertSuccessful();
        $this->assertNoCopyKept();
    }

    #[Before(100)]
    protected function preserveNotificationCallbacks(): void
    {
        $this->originalCallbacks = [VerifyEmail::$toMailCallback, VerifyEmail::$createUrlCallback, ResetPassword::$toMailCallback, ResetPassword::$createUrlCallback];
        VerifyEmail::$createUrlCallback = null;
        ResetPassword::$createUrlCallback = null;
    }

    #[Before(-100)]
    protected function prepareAccounts(): void
    {
        config([
            'mail.default' => 'array',
            'queue.default' => 'sync',
            'filament-shield.panel_user.enabled' => true,
            'app.name' => 'Workflow site',
        ]);
        // Laravel's own migration creates this in an application; the package test database leaves it out.
        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', static function (Blueprint $table): void {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        EnsureCapellPermissionsAction::run();
        SeedDefaultRolesAction::run();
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

    private function panel(string $id): Panel
    {
        $panel = Filament::getPanel($id);
        $this->assertInstanceOf(Panel::class, $panel);

        return $panel;
    }

    private function addApplicationRoutes(bool $present): void
    {
        $this->assertFalse(Route::has('password.reset'));

        if (! $present) {
            return;
        }

        Route::get('/application/reset/{token}', static fn (): string => 'application')->name('password.reset');
        Route::get('/application/verify/{id}/{hash}', static fn (): string => 'application')->name('verification.verify');
        Route::getRoutes()->refreshNameLookups();
    }

    private function trackEverything(): void
    {
        $settings = resolve(EmailStudioSettings::class);
        $settings->mail_tracker_inject_pixel = true;
        $settings->mail_tracker_track_links = true;
        $settings->mail_tracker_log_content = true;
        $settings->save();
    }

    /** An account link lets its holder in, so no copy of it may be readable in the admin. */
    private function assertNoCopyKept(): void
    {
        $this->assertSame(0, SentEmail::query()->count());
    }

    private function onlyEmailTo(string $address): Email
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $emails = [];

        foreach ($transport->messages() as $sent) {
            $this->assertInstanceOf(SentMessage::class, $sent);
            $email = $sent->getOriginalMessage();

            if ($email instanceof Email && $email->getTo()[0]->getAddress() === $address) {
                $emails[] = $email;
            }
        }

        $this->assertCount(1, $emails, 'One email to ' . $address . ' was expected.');

        return $emails[0];
    }

    /** The signed link the email's button opens. */
    private function linkIn(Email $email): string
    {
        preg_match_all('/href="([^"]+)"/', (string) $email->getHtmlBody(), $matches);

        foreach ($matches[1] as $link) {
            if (str_contains($link, 'signature=')) {
                return html_entity_decode($link);
            }
        }

        $this->fail('The email has no signed link.');
    }

    /** @return array<array-key, mixed> */
    private function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }
}
