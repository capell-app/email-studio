<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\Admin\Actions\Notifications\ResolveAdminNotificationRecipientsAction;
use Capell\EmailStudio\Exceptions\EmailStudioSendingException;
use Capell\EmailStudio\Exceptions\EmailTemplateRenderingException;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Tells the people who run the installation, in the admin's notification bell, that an account
 * email could not be built and why. It names the kind of email and never who it was for, at most
 * once a day for each kind, so somebody asking again and again cannot flood the bell.
 *
 * @method static void run(string $templateKey, Throwable $problem, bool $plainVersionSent)
 */
final class AlertOwnerOfAccountEmailProblemAction
{
    use AsFake;
    use AsObject;

    public const string NOTIFICATION_GROUP = 'email_studio_account_emails';

    public function handle(string $templateKey, Throwable $problem, bool $plainVersionSent): void
    {
        // Runs while someone waits for their email: a fault here must not stop it.
        try {
            $this->alert($templateKey, $problem, $plainVersionSent);
        } catch (Throwable $throwable) {
            report($throwable);
        }
    }

    private function alert(string $templateKey, Throwable $problem, bool $plainVersionSent): void
    {
        $outcome = $plainVersionSent ? 'plain' : 'not_sent';

        if (! Schema::hasTable('notifications') || ! Cache::add('capell-email-studio:account-email-alert:' . $templateKey . ':' . $outcome, true, now()->addDay())) {
            return;
        }

        $notification = Notification::make()
            ->title((string) __('capell-email-studio::account_emails.' . $outcome . '.title', ['email' => $this->emailName($templateKey)]))
            ->body((string) __('capell-email-studio::account_emails.' . $outcome . '.body', ['reason' => $this->reason($problem)]))
            ->icon('heroicon-o-exclamation-triangle')
            ->warning();

        foreach (ResolveAdminNotificationRecipientsAction::run(self::NOTIFICATION_GROUP) as $recipient) {
            if ($recipient instanceof Authenticatable) {
                $notification->sendToDatabase($recipient);
            }
        }
    }

    private function emailName(string $templateKey): string
    {
        return resolve(EmailTemplateRegistry::class)->findDefinition($templateKey, app()->getLocale())->name ?? $templateKey;
    }

    /** Any other error's message may quote the link or the person, so it stays in the application log. */
    private function reason(Throwable $problem): string
    {
        return $problem instanceof EmailTemplateRenderingException || $problem instanceof EmailStudioSendingException
            ? $problem->getMessage()
            : (string) __('capell-email-studio::account_emails.see_log');
    }
}
