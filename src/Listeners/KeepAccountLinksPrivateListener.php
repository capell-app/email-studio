<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Listeners;

use Capell\Admin\Notifications\AdminLoginLinkNotification;
use Capell\Admin\Notifications\AdminPasswordResetNotification;
use Capell\Admin\Notifications\ConfirmAddressNotification;
use Capell\Admin\Notifications\UserInvitationNotification;
use Capell\Core\Facades\CapellCore;
use Capell\EmailStudio\Actions\BuildAuthEmailMailMessageAction;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Events\MessageSending;

/**
 * The link in these emails lets its holder into an account, so Mail Tracker must not rewrite it or
 * keep a copy that other administrators can open. Mail Tracker removes the header before sending.
 */
final class KeepAccountLinksPrivateListener
{
    /** @var list<class-string> */
    private const array ACCOUNT_LINK_NOTIFICATIONS = [
        ResetPassword::class,
        VerifyEmail::class,
        UserInvitationNotification::class,
        AdminLoginLinkNotification::class,
        AdminPasswordResetNotification::class,
        ConfirmAddressNotification::class,
    ];

    public function handle(MessageSending $event): void
    {
        // While Email Studio is off its tracker may not run, and then nothing takes the header away again.
        if (! CapellCore::isPackageEnabled(EmailStudioServiceProvider::$packageName)) {
            return;
        }

        $notification = $event->data['__laravel_notification'] ?? null;

        if (! is_string($notification) || $event->message->getHeaders()->has(BuildAuthEmailMailMessageAction::NO_TRACK_HEADER)) {
            return;
        }

        if (array_any(self::ACCOUNT_LINK_NOTIFICATIONS, static fn (string $class): bool => is_a($notification, $class, true))) {
            $event->message->getHeaders()->addTextHeader(BuildAuthEmailMailMessageAction::NO_TRACK_HEADER, '1');
        }
    }
}
