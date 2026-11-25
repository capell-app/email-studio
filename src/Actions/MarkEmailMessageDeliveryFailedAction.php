<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailRecipient;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static EmailMessage|null run(EmailMessage|int $message, ?string $failureReason = null)
 */
class MarkEmailMessageDeliveryFailedAction
{
    use AsFake;
    use AsObject;

    public function handle(EmailMessage|int $message, ?string $failureReason = null): ?EmailMessage
    {
        $emailMessage = $message instanceof EmailMessage
            ? $message
            : EmailMessage::query()->find($message);

        if (! $emailMessage instanceof EmailMessage) {
            return null;
        }

        $resolvedFailureReason = $failureReason ?? __('capell-email-studio::package.delivery.provider_failed');

        $emailMessage->recipients()
            ->where('status', EmailRecipientStatus::Queued->value)
            ->get()
            ->each(static fn (EmailRecipient $recipient): bool => $recipient->forceFill([
                'status' => EmailRecipientStatus::Failed,
                'failure_reason' => $resolvedFailureReason,
            ])->save());

        $emailMessage->update([
            'status' => EmailMessageStatus::Failed,
            'failed_at' => now()->toImmutable(),
            'failure_reason' => $resolvedFailureReason,
        ]);

        return $emailMessage->fresh(['profile', 'recipients']) ?? $emailMessage;
    }
}
