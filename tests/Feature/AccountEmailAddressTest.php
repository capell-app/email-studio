<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Actions\EnsureCapellPermissionsAction;
use Capell\Admin\Actions\SeedDefaultRolesAction;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\EmailStudio\Actions\SendEmailAction;
use Capell\EmailStudio\Data\SendEmailData;
use Capell\EmailStudio\Providers\AuthEmailServiceProvider;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Capell\EmailStudio\Settings\EmailStudioSettings;
use Capell\EmailStudio\Support\AccountEmailLink;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\EmailStudio\Tests\Fixtures\MembersPanelProvider;
use Capell\EmailStudio\Tests\Fixtures\VerifiableUser;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Closure;
use Filament\Auth\Notifications\ResetPassword as PanelResetPassword;
use Filament\Auth\Notifications\VerifyEmail as PanelVerifyEmail;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Override;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/** A link in an account email leads to an address the installation is set up for, and works there. */
final class AccountEmailAddressTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    /** @var array{(Closure(mixed, string): (MailMessage|Mailable))|null, Closure|null, (Closure(mixed, string): (MailMessage|Mailable))|null, (Closure(mixed, string): string)|null} */
    private array $originalCallbacks;

    /** @return array<string, array{string, string}> */
    public static function emails(): array
    {
        $cases = [];

        foreach (['templates' => 'on', 'replacements switched off' => 'own', 'package switched off' => 'off'] as $name => $state) {
            foreach (['panel reset', 'application reset', 'panel verification', 'application verification'] as $email) {
                $cases[$email . ', ' . $name] = [$email, $state];
            }
        }

        return $cases;
    }

    /** @return array<string, array{string, string}> */
    public static function linksThatCannotBeRead(): array
    {
        return [
            'a user part and a long port' => ['https://install.test@unlisted.test:000000443/admin/login?token=x', 'https://install.test/admin/login?token=x'],
            'a user part twice' => ['https://install.test@unlisted.test\\@install.test/x', 'https://install.test/x'],
            'a port out of range' => ['https://unlisted.test:99999/admin/login', 'https://install.test/admin/login'],
            'a user part before the known host' => ['https://person@install.test/admin/login', 'https://install.test/admin/login'],
            'a tab in the host' => ["https://install.test\t.unlisted.test/admin/login", 'https://install.test/admin/login'],
            'backslashes for slashes' => ['https:\\\\unlisted.test/admin/login', 'https://install.test/admin/login'],
            'three slashes' => ['https:///unlisted.test/admin/login', 'https://install.test/admin/login'],
            'a full-width full stop' => ['https://unlisted。test/admin/login', 'https://install.test/admin/login'],
            'a query without a path' => ['https://person@unlisted.test?next=/admin', 'https://install.test?next=/admin'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function applicationUrls(): array
    {
        return ['capitals' => ['https://Install.TEST'], 'the usual port' => ['https://install.test:443']];
    }

    #[Test]
    #[DataProvider('emails')]
    public function the_link_uses_the_sites_own_address_and_is_signed_for_it(string $email, string $state): void
    {
        $this->emailStudio($state);
        $this->askedAt('https://unlisted.test');

        $this->send($email);

        $url = $this->link();
        $this->assertStringStartsWith('https://install.test/', $url);
        $this->assertStringNotContainsString('unlisted.test', $this->body());

        if ($email !== 'application reset') {
            $this->assertTrue(URL::hasValidSignature(Request::create($url)));
        }
    }

    #[Test]
    #[DataProvider('emails')]
    public function the_link_keeps_the_address_of_an_active_site(string $email, string $state): void
    {
        $this->emailStudio($state);
        SiteDomain::factory()->create(['site_id' => Site::factory()->createOne()->getKey(), 'domain' => 'second.test', 'scheme' => 'https']);
        $this->askedAt('https://second.test');

        $this->send($email);

        $this->assertStringStartsWith('https://second.test/', $this->link());
    }

    #[Test]
    public function an_application_that_builds_its_own_links_keeps_them(): void
    {
        ResetPassword::createUrlUsing(static fn (mixed $user, string $token): string => 'https://account.example.test/reset/' . $token);
        VerifyEmail::createUrlUsing(static fn (): string => 'https://account.example.test/verify');

        $this->user()->notify(new ResetPassword('token-sentinel'));
        $this->assertStringContainsString('https://account.example.test/reset/token-sentinel', $this->body());

        $this->user()->notify(new VerifyEmail);
        $this->assertStringContainsString('https://account.example.test/verify', $this->body());
    }

    #[Test]
    public function the_welcome_email_leads_to_the_sites_own_address(): void
    {
        $settings = resolve(EmailStudioSettings::class);
        $settings->auth_send_welcome = true;
        $settings->save();
        $sent = null;
        SendEmailAction::mock()->shouldReceive('handle')->once()->withArgs(static function (SendEmailData $data) use (&$sent): bool {
            $sent = $data->variables['action_url'] ?? null;

            return true;
        });
        $this->askedAt('https://unlisted.test');

        event(new Registered($this->user()));

        $this->assertSame('https://install.test/admin/login', $sent);
    }

    #[Test]
    public function a_link_in_a_sub_folder_keeps_the_folder_once(): void
    {
        config(['app.url' => 'https://install.test/cms']);

        $this->assertSame('https://install.test/cms/login', AccountEmailLink::trusted('https://unlisted.test/cms/login'));
        $this->assertSame('https://install.test/cms/login', AccountEmailLink::trusted('https://unlisted.test/login'));
    }

    #[Test]
    #[DataProvider('linksThatCannotBeRead')]
    public function it_uses_app_url_for_a_link_it_cannot_read(string $url, string $expected): void
    {
        $this->assertSame($expected, AccountEmailLink::trusted($url));
        $this->assertSame($expected, AccountEmailLink::trusted($expected));
    }

    #[Test]
    public function it_uses_app_url_for_a_host_with_a_letter_outside_the_plain_alphabet(): void
    {
        SiteDomain::factory()->create(['site_id' => Site::factory()->createOne()->getKey(), 'domain' => 'first.test', 'scheme' => 'https']);

        $this->assertSame('https://install.test/x?token=x', AccountEmailLink::trusted('https://fírst.test/x?token=x'));
    }

    #[Test]
    public function a_reset_email_uses_app_url_when_its_own_link_cannot_be_read(): void
    {
        $reset = new PanelResetPassword('token-sentinel');
        $reset->url = 'https://install.test@unlisted.test:000000443/members/password-reset/reset?token=x&signature=y';

        $this->user()->notify($reset);

        $this->assertSame('https://install.test/members/password-reset/reset?token=x&signature=y', $this->link());
        $this->assertStringNotContainsString('unlisted.test', $this->body());
    }

    #[Test]
    #[DataProvider('applicationUrls')]
    public function a_moved_link_is_signed_for_the_address_as_a_browser_sends_it(string $applicationUrl): void
    {
        config(['app.url' => $applicationUrl]);
        $this->askedAt('https://unlisted.test');

        $this->send('panel reset');

        $this->assertStringStartsWith('https://install.test/', $this->link());
        $this->assertTrue(URL::hasValidSignature(Request::create($this->link())));
    }

    #[Test]
    public function a_link_to_the_applications_own_page_keeps_the_domain_of_its_route(): void
    {
        Route::domain('account.test')->get('/reset/{token}', static fn (): string => 'own')->name('password.reset');
        Route::getRoutes()->refreshNameLookups();
        $this->askedAt('https://account.test');

        $this->user()->notify(new ResetPassword('token-sentinel'));

        $this->assertStringStartsWith('https://account.test/reset/token-sentinel', $this->link());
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
        config(['app.url' => 'https://install.test', 'mail.default' => 'array', 'queue.default' => 'sync', 'filament-shield.panel_user.enabled' => true]);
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

    private function emailStudio(string $state): void
    {
        if ($state === 'off') {
            CapellCore::markPackageDisabled(EmailStudioServiceProvider::$packageName);
        }

        if ($state === 'own') {
            $settings = resolve(EmailStudioSettings::class);
            $settings->auth_replace_verification = false;
            $settings->auth_replace_password_reset = false;
            $settings->save();
        }
    }

    private function askedAt(string $origin): void
    {
        $request = Request::create($origin . '/admin');
        app()->instance('request', $request);
        URL::setRequest($request);
    }

    private function user(): VerifiableUser
    {
        if (! VerifiableUser::query()->where('email', 'person@example.test')->exists()) {
            $this->createUserWithRole('super_admin', ['email' => 'person@example.test', 'email_verified_at' => null]);
        }

        // Only now: the role is given to the application's own user model.
        config(['auth.providers.users.model' => VerifiableUser::class]);

        return VerifiableUser::query()->where('email', 'person@example.test')->firstOrFail();
    }

    private function send(string $email): void
    {
        $user = $this->user();
        $panel = Filament::getPanel('members');
        $this->assertNotNull($panel);

        if (str_starts_with($email, 'application')) {
            Route::get('/application/reset/{token}', static fn (): string => 'application')->name('password.reset');
            Route::get('/application/verify/{id}/{hash}', static fn (): string => 'application')->name('verification.verify');
            Route::getRoutes()->refreshNameLookups();
        }

        $user->notify($this->notification($email, $user));
    }

    private function notification(string $email, VerifiableUser $user): Notification
    {
        $panel = Filament::getPanel('members');
        $this->assertNotNull($panel);

        if ($email === 'panel reset') {
            $notification = new PanelResetPassword('token-sentinel');
            $notification->url = $panel->getResetPasswordUrl('token-sentinel', $user);

            return $notification;
        }

        if ($email === 'panel verification') {
            $notification = new PanelVerifyEmail;
            $notification->url = $panel->getVerifyEmailUrl($user);

            return $notification;
        }

        return $email === 'application reset' ? new ResetPassword('token-sentinel') : new VerifyEmail;
    }

    private function body(): string
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $sent = $transport->messages()->last();
        $this->assertInstanceOf(SentMessage::class, $sent);
        $email = $sent->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email->getHtmlBody() . $email->getTextBody();
    }

    /** The link of the newest email's button. */
    private function link(): string
    {
        preg_match_all('/href="([^"]+)"/', $this->body(), $matches);

        foreach ($matches[1] as $link) {
            if (preg_match('#/(reset|verify)/|/password-reset/reset#', $link) === 1) {
                return html_entity_decode($link);
            }
        }

        $this->fail('The email has no account link.');
    }
}
