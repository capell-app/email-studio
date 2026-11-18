<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\InboundWebhookEventStatus;
use Capell\Core\Models\InboundWebhookEvent;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailReply;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\SentEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static int run(Model|PrivacySubject $subject)
 */
final class EraseEmailStudioPrivacyDataAction
{
    use AsFake;
    use AsObject;

    public function handle(Model|PrivacySubject $subject): int
    {
        $recordIds = ResolveEmailStudioPrivacyRecordIdsAction::run($subject);

        return DB::transaction(static function () use ($recordIds): int {
            $affectedRecords = self::affectedCount(EmailEvent::query()->whereKey($recordIds->eventIds)->delete());
            $affectedRecords += self::affectedCount(EmailReply::query()->whereKey($recordIds->replyIds)->delete());
            $affectedRecords += self::affectedCount(EmailRecipient::query()->whereKey($recordIds->recipientIds)->delete());
            // A suppression keeps its address hash and reason, so erasing someone never lets mail
            // to an address that bounced, complained or unsubscribed start again.
            $affectedRecords += self::affectedCount(EmailSuppression::query()->whereKey($recordIds->suppressionIds)
                ->update(['email' => null, 'normalized_email' => null, 'notes' => null]));
            $affectedRecords += self::affectedCount(SentEmail::query()->whereKey($recordIds->sentEmailIds)->delete());
            $affectedRecords += self::affectedCount(EmailMessage::query()->whereKey($recordIds->directMessageIds)->delete());
            // Only finished webhook events are deleted. One still waiting for, or retrying, its
            // handler keeps its payload so the bounce or complaint it carries is not lost; Core
            // prunes it after processing, and a later request erases it.
            $affectedRecords += self::affectedCount(InboundWebhookEvent::query()
                ->whereKey($recordIds->webhookEventIds)
                ->whereIn('status', [InboundWebhookEventStatus::Processed, InboundWebhookEventStatus::Ignored])
                ->delete());

            return $affectedRecords;
        });
    }

    private static function affectedCount(mixed $result): int
    {
        return is_int($result) ? $result : 0;
    }
}
