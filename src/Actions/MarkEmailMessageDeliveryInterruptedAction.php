<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Models\EmailMessage;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class MarkEmailMessageDeliveryInterruptedAction
{
    use AsFake;
    use AsObject;

    public function handle(int $messageId, string $failureReason): ?EmailMessage
    {
        return DB::transaction(function () use ($messageId, $failureReason): ?EmailMessage {
            $message = EmailMessage::query()->whereKey($messageId)->lockForUpdate()->first();
            if (! $message instanceof EmailMessage) {
                return null;
            }

            if ($message->status === EmailMessageStatus::Sending) {
                $message->update([
                    'status' => EmailMessageStatus::Uncertain,
                    'failed_at' => null,
                    'failure_reason' => $failureReason,
                ]);
            } elseif (in_array($message->status, [EmailMessageStatus::Requested, EmailMessageStatus::Queued], true)) {
                return MarkEmailMessageDeliveryFailedAction::run($message, $failureReason);
            }

            return $message;
        });
    }
}
