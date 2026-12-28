<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Providers;

use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\RegistersInstalledRuntime;
use Capell\EmailStudio\Actions\AlertOwnerOfAccountEmailProblemAction;
use Capell\EmailStudio\Actions\BuildAuthEmailMailMessageAction;
use Capell\EmailStudio\Actions\RegisterAuthEmailTemplatesAction;
use Capell\EmailStudio\Actions\SendEmailAction;
use Capell\EmailStudio\Data\EmailAddressData;
use Capell\EmailStudio\Data\EmailHeaderData;
use Capell\EmailStudio\Data\SendEmailData;
use Capell\EmailStudio\Settings\EmailStudioSettings;
use Capell\EmailStudio\Support\AccountEmailLink;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Capell\EmailStudio\Support\SendingAccountNotification;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Override;
use Spatie\LaravelData\DataCollection;
use Throwable;

class AuthEmailServiceProvider extends ServiceProvider
{
    use RegistersInstalledRuntime;

    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/capell-email-studio.php', 'capell-email-studio');

        if (! $this->app->bound(EmailTemplateRegistry::class)) {
            $this->app->singleton(EmailTemplateRegistry::class);
        }

        $this->app->scoped(SendingAccountNotification::class);

        $this->registerInstalledRuntime('capell-app/email-studio', 'auth');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../../resources/views', EmailStudioServiceProvider::$name);
        $this->loadTranslationsFrom(__DIR__ . '/../../resources/lang', EmailStudioServiceProvider::$name);

    }

    protected function bootInstalledRuntime(): void
    {
        RegisterAuthEmailTemplatesAction::run();

        Event::listen(NotificationSending::class, static function (NotificationSending $event): void {
            resolve(SendingAccountNotification::class)->remember($event->notification);
        });

        VerifyEmail::$createUrlCallback ??= $this->verificationUrl(...);
        VerifyEmail::toMailUsing(fn (mixed $notifiable, string $url): MailMessage => $this->verificationMail($notifiable, $url));
        ResetPassword::toMailUsing(fn (mixed $notifiable, string $token): MailMessage => $this->passwordResetMail($notifiable, $token));

        Event::listen(Registered::class, fn (Registered $event): null => $this->sendLifecycleEmail('auth_send_welcome', 'auth.welcome', $event->user, [
            'action_url' => AccountEmailLink::trusted($this->loginUrl()),
        ]));
        Event::listen(Verified::class, fn (Verified $event): null => $this->sendLifecycleEmail('auth_send_verified', 'auth.verified', $event->user));
        Event::listen(Login::class, fn (Login $event): null => $this->sendLifecycleEmail('auth_send_login', 'auth.login', $event->user, [
            'login_time' => now()->toDateTimeString(),
            'ip_address' => request()->ip() ?? '',
        ]));
        Event::listen(PasswordReset::class, fn (PasswordReset $event): null => $this->sendLifecycleEmail('auth_send_password_reset_success', 'auth.password-reset-success', $event->user));
        Event::listen(Lockout::class, function (Lockout $event): null {
            $email = $event->request->input('email');

            if (! is_string($email) || $email === '') {
                return null;
            }

            return $this->sendAddressedLifecycleEmail('auth_send_lockout', 'auth.lockout', $email, [
                'email' => $email,
                'ip_address' => $event->request->ip() ?? '',
            ]);
        });
    }

    private function verificationUrl(Model $user): string
    {
        try {
            return SendingAccountNotification::verificationUrl($user);
        } catch (Throwable $throwable) {
            // No page can redeem the link, so there is nothing useful to send.
            AlertOwnerOfAccountEmailProblemAction::run('auth.verify-email', $throwable, plainVersionSent: false);

            throw $throwable;
        }
    }

    private function verificationMail(mixed $notifiable, string $url): MailMessage
    {
        $url = resolve(SendingAccountNotification::class)->verificationLink($url);

        if (! is_object($notifiable) || ! $this->enabled('auth_replace_verification')) {
            return resolve(SendingAccountNotification::class)->ownVerificationMail($url);
        }

        try {
            return BuildAuthEmailMailMessageAction::run('auth.verify-email', [
                'name' => $this->notifiableName($notifiable),
                'email' => $this->notifiableEmail($notifiable),
                'action_url' => $url,
                'expires_minutes' => config('auth.verification.expire', 60),
            ]);
        } catch (Throwable $throwable) {
            report($throwable);
            AlertOwnerOfAccountEmailProblemAction::run('auth.verify-email', $throwable, plainVersionSent: true);

            return resolve(SendingAccountNotification::class)->ownVerificationMail($url);
        }
    }

    private function passwordResetMail(mixed $notifiable, string $token): MailMessage
    {
        $sending = resolve(SendingAccountNotification::class);

        try {
            $url = $sending->passwordResetUrl($notifiable, $token);
        } catch (Throwable $throwable) {
            // No page can redeem the link, so there is nothing useful to send.
            AlertOwnerOfAccountEmailProblemAction::run('auth.reset-password', $throwable, plainVersionSent: false);

            throw $throwable;
        }

        if (! is_object($notifiable) || ! $this->enabled('auth_replace_password_reset')) {
            return $sending->ownPasswordResetMail($token, $url);
        }

        try {
            return BuildAuthEmailMailMessageAction::run('auth.reset-password', [
                'name' => $this->notifiableName($notifiable),
                'email' => $this->notifiableEmail($notifiable),
                'action_url' => $url,
                'expires_minutes' => $this->passwordResetExpiryMinutes(),
            ]);
        } catch (Throwable $throwable) {
            report($throwable);
            AlertOwnerOfAccountEmailProblemAction::run('auth.reset-password', $throwable, plainVersionSent: true);

            return $sending->ownPasswordResetMail($token, $url);
        }
    }

    private function passwordResetExpiryMinutes(): int
    {
        $broker = config('auth.defaults.passwords');
        $broker = is_string($broker) && $broker !== '' ? $broker : 'users';

        $minutes = config('auth.passwords.' . $broker . '.expire', 60);

        return is_numeric($minutes) ? (int) $minutes : 60;
    }

    /** The panel someone registered on, then the application's own sign-in page, then the main panel's. */
    private function loginUrl(): string
    {
        $url = Filament::getCurrentPanel()?->getLoginUrl();

        if ($url !== null) {
            return $url;
        }

        if (app('router')->has('login')) {
            return url(route('login', absolute: false));
        }

        return SendingAccountNotification::panel()?->getLoginUrl() ?? url('/login');
    }

    /**
     * @param  array<string, mixed>  $extraVariables
     */
    private function sendLifecycleEmail(string $setting, string $templateKey, object $notifiable, array $extraVariables = []): null
    {
        $email = $this->notifiableEmail($notifiable);

        if ($email === '') {
            return null;
        }

        return $this->sendAddressedLifecycleEmail($setting, $templateKey, $email, [
            'id' => $notifiable instanceof Model ? $notifiable->getKey() : null,
            'name' => $this->notifiableName($notifiable),
            'email' => $email,
            ...$extraVariables,
        ]);
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function sendAddressedLifecycleEmail(string $setting, string $templateKey, string $email, array $variables): null
    {
        if (! $this->enabled($setting)) {
            return null;
        }

        try {
            SendEmailAction::run(new SendEmailData(
                templateKey: $templateKey,
                to: new DataCollection(EmailAddressData::class, [new EmailAddressData($email)]),
                cc: new DataCollection(EmailAddressData::class, []),
                bcc: new DataCollection(EmailAddressData::class, []),
                siteId: null,
                siteScopeKey: 'global',
                emailProfileId: null,
                variables: $variables,
                headers: new DataCollection(EmailHeaderData::class, []),
                triggeredByType: 'auth',
                triggeredById: $this->notifiableId($variables),
                queue: true,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            AlertOwnerOfAccountEmailProblemAction::run($templateKey, $throwable, plainVersionSent: false);
        }

        return null;
    }

    private function enabled(string $setting): bool
    {
        // Kept on the cached check, not Core package admission: verification, password-reset and
        // sign-in emails are built on the public request path, where a locked lifecycle read would
        // slow every visitor's request.
        if (! CapellCore::isPackageEnabled(EmailStudioServiceProvider::$packageName)) {
            return false;
        }

        try {
            if ($this->app->bound(EmailStudioSettings::class)) {
                /** @var EmailStudioSettings $settings */
                $settings = resolve(EmailStudioSettings::class);

                return (bool) $settings->{$setting};
            }
        } catch (Throwable) {
            return (bool) config('capell-email-studio.auth.' . str($setting)->after('auth_')->toString(), false);
        }

        return (bool) config('capell-email-studio.auth.' . str($setting)->after('auth_')->toString(), false);
    }

    private function notifiableName(object $notifiable): string
    {
        foreach (['name', 'email'] as $attribute) {
            if ($notifiable instanceof Model) {
                $value = $notifiable->getAttribute($attribute);
            } else {
                $value = $notifiable->{$attribute} ?? null;
            }

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function notifiableEmail(object $notifiable): string
    {
        if ($notifiable instanceof MustVerifyEmail) {
            $email = $notifiable->getEmailForVerification();

            return is_string($email) ? $email : '';
        }

        if (method_exists($notifiable, 'getEmailForPasswordReset')) {
            $email = $notifiable->getEmailForPasswordReset();

            return is_string($email) ? $email : '';
        }

        if ($notifiable instanceof Model) {
            $email = $notifiable->getAttribute('email');

            return is_string($email) ? $email : '';
        }

        $email = $notifiable->email ?? null;

        return is_string($email) ? $email : '';
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function notifiableId(array $variables): ?int
    {
        $id = $variables['id'] ?? null;

        return is_numeric($id) ? (int) $id : null;
    }
}
