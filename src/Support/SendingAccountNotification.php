<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support;

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use ReflectionMethod;
use Throwable;

/**
 * The password reset or verification notification being sent right now.
 *
 * Laravel hands a mail callback only the token, but the notification itself knows the address of
 * the panel or application that asked, and how it words its own email. Laravel keeps both in
 * protected methods, so they are called through reflection.
 */
final class SendingAccountNotification
{
    private ResetPassword|VerifyEmail|null $current = null;

    /** The address to verify at when the application has no `verification.verify` route: the panel's. */
    public static function verificationUrl(Model $user): string
    {
        $panel = Route::has('verification.verify') ? null : self::panel();

        if ($user instanceof MustVerifyEmail && $panel instanceof Panel && $panel->hasEmailVerification()) {
            return AccountEmailLink::trusted($panel->getVerifyEmailUrl($user));
        }

        $email = $user instanceof MustVerifyEmail ? $user->getEmailForVerification() : $user->getAttribute('email');

        return AccountEmailLink::trusted(URL::temporarySignedRoute('verification.verify', now()->addMinutes(Config::integer('auth.verification.expire', 60)), [
            'id' => $user->getKey(),
            // The digest Laravel's own verification request compares with.
            'hash' => hash('sha1', is_string($email) ? $email : ''),
        ]));
    }

    public static function panel(): ?Panel
    {
        try {
            return Filament::getCurrentOrDefaultPanel();
        } catch (Throwable) {
            return null;
        }
    }

    public function remember(object $notification): void
    {
        if ($notification instanceof ResetPassword || $notification instanceof VerifyEmail) {
            $this->current = $notification;
        }
    }

    /**
     * The address the notification was given, or the application's own. An application without a
     * `password.reset` route still has the panel's reset page.
     */
    public function passwordResetUrl(mixed $notifiable, string $token): string
    {
        try {
            $notification = $this->passwordReset($token);
            // Reflected on the notification itself: a panel's notification overrides this method.
            $method = new ReflectionMethod($notification, 'resetUrl');
            $url = $method->invoke($notification, $notifiable);
            $url = is_string($url) ? $url : '';

            // An application that builds this link in its own callback has named the address itself.
            return $method->getDeclaringClass()->getName() === ResetPassword::class && ResetPassword::$createUrlCallback !== null
                ? $url
                : AccountEmailLink::trusted($url);
        } catch (Throwable $throwable) {
            $panel = self::panel();

            if ($notifiable instanceof CanResetPassword && $panel instanceof Panel && $panel->hasPasswordReset()) {
                return AccountEmailLink::trusted($panel->getResetPasswordUrl($token, $notifiable));
            }

            throw $throwable;
        }
    }

    /** The link of the verification email being sent. A panel's notification brings its own; any other was built here or by the application. */
    public function verificationLink(string $url): string
    {
        $method = new ReflectionMethod($this->current instanceof VerifyEmail ? $this->current : VerifyEmail::class, 'verificationUrl');

        return $method->getDeclaringClass()->getName() === VerifyEmail::class ? $url : AccountEmailLink::trusted($url);
    }

    /** The email the notification would send if Email Studio were not installed. */
    public function ownPasswordResetMail(string $token, string $url): MailMessage
    {
        return $this->ownMail($this->passwordReset($token), $url);
    }

    /** The email the notification would send if Email Studio were not installed. */
    public function ownVerificationMail(string $url): MailMessage
    {
        return $this->ownMail($this->current instanceof VerifyEmail ? $this->current : new VerifyEmail, $url);
    }

    private function passwordReset(string $token): ResetPassword
    {
        return $this->current instanceof ResetPassword && $this->current->token === $token ? $this->current : new ResetPassword($token);
    }

    private function ownMail(ResetPassword|VerifyEmail $notification, string $url): MailMessage
    {
        $mail = (new ReflectionMethod($notification, 'buildMailMessage'))->invoke($notification, $url);

        return $mail instanceof MailMessage ? $mail : (new MailMessage)->action((string) __('Open'), $url);
    }
}
