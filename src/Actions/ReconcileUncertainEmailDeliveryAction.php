<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Models\EmailMessage;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use UnexpectedValueException;

final class ReconcileUncertainEmailDeliveryAction
{
    use AsFake;
    use AsObject;

    public function handle(EmailMessage $message): EmailMessage
    {
        return DB::transaction(function () use ($message): EmailMessage {
            $locked = EmailMessage::query()->whereKey($message->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== EmailMessageStatus::Uncertain) {
                return $locked;
            }

            $statuses = $locked->recipients()->pluck('status')->map(static function (mixed $status): EmailRecipientStatus {
                if ($status instanceof EmailRecipientStatus) {
                    return $status;
                }

                if (! is_string($status)) {
                    throw new UnexpectedValueException('Email recipient status must be a string or EmailRecipientStatus.');
                }

                return EmailRecipientStatus::from($status);
            });
            $evidenceCount = $statuses->filter(static fn (EmailRecipientStatus $status): bool => ! in_array($status, [EmailRecipientStatus::Queued, EmailRecipientStatus::Suppressed], true))->count();

            if ($evidenceCount === 0) {
                return $locked;
            }

            $failed = $statuses->contains(static fn (EmailRecipientStatus $status): bool => in_array($status, [EmailRecipientStatus::Failed, EmailRecipientStatus::Bounced, EmailRecipientStatus::Complained], true));
            $locked->forceFill([
                'status' => $failed ? EmailMessageStatus::PartiallyFailed : EmailMessageStatus::Sent,
                'sent_at' => now(),
                'failure_reason' => $failed ? __('capell-email-studio::package.delivery.reconciliation_failed_recipients') : null,
            ])->save();

            return $locked->refresh();
        });
    }
}
