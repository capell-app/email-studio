<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Models\InboundWebhookEvent;
use Capell\EmailStudio\Data\EmailStudioPrivacyRecordIdsData;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailReply;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Support\EmailAddressNormalizer;
use Capell\EmailStudio\Webhooks\EmailStudioWebhookProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static EmailStudioPrivacyRecordIdsData run(Model|PrivacySubject $subject)
 */
final class ResolveEmailStudioPrivacyRecordIdsAction
{
    use AsFake;
    use AsObject;

    public function handle(Model|PrivacySubject $subject): EmailStudioPrivacyRecordIdsData
    {
        $model = $subject instanceof PrivacySubject ? $subject->model : $subject;
        $directMessageIds = $model instanceof Model ? $this->directMessageIds($model) : [];

        // The record's own address identifies it; the request's address is used only when the request has no record.
        $email = match (true) {
            $model instanceof Model => $this->subjectEmail($model),
            $subject instanceof PrivacySubject && $subject->email !== null => (new EmailAddressNormalizer)->normalize($subject->email),
            default => null,
        };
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

        $sentEmailIds = $emailHash === null
            ? []
            : SentEmail::query()
                ->where('recipient_email_hash', $emailHash)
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
            webhookEventIds: $emailHash === null ? [] : $this->webhookEventIds($emailHash),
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
     * Core stores webhook payloads encrypted, so each Email Studio event is decrypted and matched
     * on the recipient address hashes the provider recorded when it received the event.
     *
     * @return list<int>
     */
    private function webhookEventIds(string $emailHash): array
    {
        $identifiers = [];

        foreach (InboundWebhookEvent::query()->where('provider', EmailStudioWebhookProvider::KEY)->lazyById(200) as $event) {
            $hashes = $event->payload['recipient_hashes'] ?? null;
            $identifier = self::normalizeId($event->getKey());

            if ($identifier !== null && is_array($hashes) && in_array($emailHash, $hashes, true)) {
                $identifiers[] = $identifier;
            }
        }

        return $identifiers;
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

    /**
     * @return list<int>
     */
    private function directMessageIds(Model $subject): array
    {
        $subjectKey = $subject->getKey();

        return array_values(EmailMessage::query()
            ->where('triggered_by_type', $subject->getMorphClass())
            ->where('triggered_by_id', is_int($subjectKey) || is_string($subjectKey) ? $subjectKey : '')
            ->pluck('id')
            ->map(self::normalizeId(...))
            ->filter(static fn (?int $identifier): bool => $identifier !== null)
            ->values()
            ->all());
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
