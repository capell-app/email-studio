<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Data\EmailStudioPrivacyRecordIdsData;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailReply;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Support\EmailAddressNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static EmailStudioPrivacyRecordIdsData run(Model $subject)
 */
final class ResolveEmailStudioPrivacyRecordIdsAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $subject): EmailStudioPrivacyRecordIdsData
    {
        $subjectKey = $subject->getKey();
        $directMessageIds = EmailMessage::query()
            ->where('triggered_by_type', $subject->getMorphClass())
            ->where('triggered_by_id', is_int($subjectKey) || is_string($subjectKey) ? $subjectKey : '')
            ->pluck('id')
            ->map(self::normalizeId(...))
            ->filter(static fn (?int $identifier): bool => $identifier !== null)
            ->values()
            ->all();
        $directMessageIds = array_values($directMessageIds);

        $email = $this->subjectEmail($subject);
        $emailHash = $email === null ? null : (new EmailAddressNormalizer)->hash($email);

        $recipientIds = $emailHash === null
            ? []
            : EmailRecipient::query()
                ->where('email_hash', $emailHash)
                ->pluck('id')
                ->map(self::normalizeId(...))
                ->filter(static fn (?int $identifier): bool => $identifier !== null)
                ->values()
                ->all();
        $recipientIds = array_values($recipientIds);

        $replyIds = EmailReply::query()
            ->where(function (Builder $query) use ($emailHash, $recipientIds): void {
                $query->whereIn('email_recipient_id', $recipientIds);

                if ($emailHash !== null) {
                    $query->orWhere('from_email_hash', $emailHash);
                }
            })
            ->pluck('id')
            ->map(self::normalizeId(...))
            ->filter(static fn (?int $identifier): bool => $identifier !== null)
            ->values()
            ->all();
        $replyIds = array_values($replyIds);

        $relatedMessageIds = $this->relatedMessageIds($directMessageIds, $recipientIds, $replyIds);

        $eventIds = EmailEvent::query()
            ->where(function (Builder $query) use ($directMessageIds, $recipientIds): void {
                $query->whereIn('email_recipient_id', $recipientIds);

                if ($directMessageIds !== []) {
                    $query->orWhereIn('email_message_id', $directMessageIds);
                }
            })
            ->pluck('id')
            ->map(self::normalizeId(...))
            ->filter(static fn (?int $identifier): bool => $identifier !== null)
            ->values()
            ->all();

        $suppressionIds = $emailHash === null
            ? []
            : EmailSuppression::query()
                ->where('email_hash', $emailHash)
                ->pluck('id')
                ->map(self::normalizeId(...))
                ->filter(static fn (?int $identifier): bool => $identifier !== null)
                ->values()
                ->all();

        $sentEmailIds = $email === null
            ? []
            : SentEmail::query()
                ->whereRaw('LOWER(recipient_email) = ?', [$email])
                ->pluck('id')
                ->map(self::normalizeId(...))
                ->filter(static fn (?int $identifier): bool => $identifier !== null)
                ->values()
                ->all();

        return new EmailStudioPrivacyRecordIdsData(
            directMessageIds: $directMessageIds,
            relatedMessageIds: $relatedMessageIds,
            recipientIds: $recipientIds,
            eventIds: array_values($eventIds),
            replyIds: $replyIds,
            suppressionIds: array_values($suppressionIds),
            sentEmailIds: array_values($sentEmailIds),
        );
    }

    private static function normalizeId(mixed $identifier): ?int
    {
        if (! is_int($identifier) && ! is_string($identifier)) {
            return null;
        }

        return filter_var($identifier, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }

    /**
     * @param  list<int>  $directMessageIds
     * @param  list<int>  $recipientIds
     * @param  list<int>  $replyIds
     * @return list<int>
     */
    private function relatedMessageIds(array $directMessageIds, array $recipientIds, array $replyIds): array
    {
        $recipientMessageIds = EmailRecipient::query()
            ->whereKey($recipientIds)
            ->pluck('email_message_id')
            ->map(self::normalizeId(...))
            ->filter(static fn (?int $identifier): bool => $identifier !== null)
            ->all();
        $replyMessageIds = EmailReply::query()
            ->whereKey($replyIds)
            ->pluck('email_message_id')
            ->map(self::normalizeId(...))
            ->filter(static fn (?int $identifier): bool => $identifier !== null)
            ->all();

        $messageIds = array_values(array_unique([
            ...$directMessageIds,
            ...$recipientMessageIds,
            ...$replyMessageIds,
        ]));
        sort($messageIds);

        return $messageIds;
    }

    private function subjectEmail(Model $subject): ?string
    {
        if (! array_key_exists('email', $subject->getAttributes())) {
            return null;
        }

        $email = $subject->getAttribute('email');

        return is_string($email) && trim($email) !== ''
            ? (new EmailAddressNormalizer)->normalize($email)
            : null;
    }
}
