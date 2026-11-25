<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Enums\EmailEventType;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Enums\SuppressionReason;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Support\EmailAddressNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static EmailEvent|null run(EmailProfile $profile, ProviderWebhookEventData $eventData, ?CarbonImmutable $occurredAt = null)
 */
final class RecordProviderEventAction
{
    use AsFake;
    use AsObject;

    /** Whether a normalised provider event type is one Capell records; anything else is ignored. */
    public static function recognises(string $eventType): bool
    {
        return self::eventTypeFor($eventType, null) instanceof EmailEventType;
    }

    /**
     * Records a provider event. Returns null for an event type Capell does not know, which is
     * acknowledged but never guessed at: an unknown type must not mark mail as sent. `$occurredAt` is
     * the time the provider says the event happened; it falls back to now only when none was given.
     */
    public function handle(EmailProfile $profile, ProviderWebhookEventData $eventData, ?CarbonImmutable $occurredAt = null): ?EmailEvent
    {
        $eventType = $this->eventType($eventData);

        if (! $eventType instanceof EmailEventType) {
            return null;
        }
        $recipient = $this->recipient($profile, $eventData);
        $message = $recipient?->message;
        $idempotencyKey = $eventData->idempotencyKey ?: $this->idempotencyKey($profile, $eventData);
        $occurredAt ??= CarbonImmutable::now();
        $siteId = $recipient instanceof EmailRecipient ? $recipient->site_id : null;
        $siteId ??= $message instanceof EmailMessage ? $message->site_id : null;
        $siteId ??= $profile->site_id;
        $siteScopeKey = $recipient instanceof EmailRecipient ? $recipient->site_scope_key : null;
        $siteScopeKey ??= $message instanceof EmailMessage ? $message->site_scope_key : null;
        $siteScopeKey ??= $profile->site_scope_key;

        // The event, the recipient's status and any suppression commit together. Once the event
        // exists its effects have been applied, so a second run (a queue retry or a replay)
        // changes nothing, and a run that fails part-way leaves nothing behind to skip.
        return DB::transaction(function () use ($profile, $eventData, $eventType, $recipient, $message, $idempotencyKey, $siteId, $siteScopeKey, $occurredAt): EmailEvent {
            /** @var EmailEvent $event */
            $event = EmailEvent::query()->firstOrCreate([
                'email_profile_id' => $this->modelKey($profile),
                'idempotency_key' => $idempotencyKey,
            ], [
                'site_id' => $siteId,
                'site_scope_key' => $siteScopeKey,
                'email_message_id' => $this->nullableModelKey($message),
                'email_recipient_id' => $this->nullableModelKey($recipient),
                'type' => $eventType,
                'provider_event_id' => $eventData->idempotencyKey,
                'provider_payload' => $eventData->payload,
                'occurred_at' => $occurredAt,
            ]);

            if ($event->wasRecentlyCreated && $recipient instanceof EmailRecipient) {
                $this->applyRecipientStatus($recipient, $eventType, $occurredAt);
                $this->applySuppression($recipient, $eventType, $eventData);
            }

            return $event;
        });
    }

    private static function eventTypeFor(string $eventType, ?bool $permanentBounce): ?EmailEventType
    {
        $normalized = str_replace('_', '-', mb_strtolower($eventType));

        return match ($normalized) {
            'sent', 'accepted', 'processed' => EmailEventType::Sent,
            'delivered', 'delivery' => EmailEventType::Delivered,
            // A soft or transient bounce is a delay, not a failure: the provider retries it.
            'soft-bounce', 'deferred', 'delayed', 'delivery-delayed', 'transient-bounce' => EmailEventType::Deferred,
            'bounced', 'bounce' => $permanentBounce === false ? EmailEventType::Deferred : EmailEventType::Bounced,
            'hard-bounce' => EmailEventType::Bounced,
            'complained', 'complaint', 'spam-complaint' => EmailEventType::Complained,
            'unsubscribed', 'unsubscribe' => EmailEventType::Unsubscribed,
            'opened', 'open' => EmailEventType::Opened,
            'clicked', 'click' => EmailEventType::Clicked,
            'replied', 'reply' => EmailEventType::Replied,
            'failed', 'failure', 'dropped', 'rejected' => EmailEventType::Failed,
            default => null,
        };
    }

    private function eventType(ProviderWebhookEventData $eventData): ?EmailEventType
    {
        return self::eventTypeFor($eventData->eventType, $eventData->permanentBounce);
    }

    private function recipient(EmailProfile $profile, ProviderWebhookEventData $eventData): ?EmailRecipient
    {
        $query = EmailRecipient::query()
            ->whereHas('message', fn (Builder $messageQuery): Builder => $messageQuery->where('email_profile_id', $profile->getKey()));

        $emailHash = $eventData->recipientEmail === null || $eventData->recipientEmail === ''
            ? null
            : (new EmailAddressNormalizer)->hash($eventData->recipientEmail);

        if ($eventData->providerMessageId !== null && $eventData->providerMessageId !== '') {
            // One provider message can reach several recipients (an SES batch reports each of
            // them), so the address picks the right one when the provider names it.
            $recipient = (clone $query)
                ->where('provider_message_id', $eventData->providerMessageId)
                ->when($emailHash !== null, static fn (Builder $recipientQuery): Builder => $recipientQuery->where('email_hash', $emailHash))
                ->first();

            if ($recipient instanceof EmailRecipient) {
                return $recipient;
            }
        }

        if ($emailHash === null) {
            return null;
        }

        return $query
            ->where('email_hash', $emailHash)
            ->latest('id')
            ->first();
    }

    private function applyRecipientStatus(EmailRecipient $recipient, EmailEventType $eventType, CarbonImmutable $occurredAt): void
    {
        $status = match ($eventType) {
            // Neither changes whether this message reached the recipient.
            EmailEventType::Deferred, EmailEventType::Unsubscribed => null,
            EmailEventType::Delivered => EmailRecipientStatus::Delivered,
            EmailEventType::Bounced => EmailRecipientStatus::Bounced,
            EmailEventType::Complained => EmailRecipientStatus::Complained,
            EmailEventType::Opened => EmailRecipientStatus::Opened,
            EmailEventType::Clicked => EmailRecipientStatus::Clicked,
            EmailEventType::Replied => EmailRecipientStatus::Replied,
            EmailEventType::Failed => EmailRecipientStatus::Failed,
            EmailEventType::Sent => EmailRecipientStatus::Sent,
        };

        if (! $status instanceof EmailRecipientStatus) {
            return;
        }

        $currentStatus = $recipient->status instanceof EmailRecipientStatus
            ? $recipient->status
            : EmailRecipientStatus::from((string) $recipient->status);
        if ($this->statusPrecedence($status) < $this->statusPrecedence($currentStatus)) {
            return;
        }

        $timestampColumn = match ($status) {
            EmailRecipientStatus::Delivered => 'delivered_at',
            EmailRecipientStatus::Bounced => 'bounced_at',
            EmailRecipientStatus::Complained => 'complained_at',
            EmailRecipientStatus::Opened => 'opened_at',
            EmailRecipientStatus::Clicked => 'clicked_at',
            EmailRecipientStatus::Replied => 'replied_at',
            EmailRecipientStatus::Sent => 'sent_at',
            default => null,
        };

        $updates = ['status' => $status];

        if ($timestampColumn !== null) {
            $updates[$timestampColumn] = $occurredAt;
        }

        $recipient->forceFill($updates)->save();
    }

    private function statusPrecedence(EmailRecipientStatus $status): int
    {
        return match ($status) {
            EmailRecipientStatus::Queued => 0,
            EmailRecipientStatus::Sent => 10,
            EmailRecipientStatus::Delivered => 20,
            EmailRecipientStatus::Opened => 30,
            EmailRecipientStatus::Clicked => 40,
            EmailRecipientStatus::Replied => 50,
            EmailRecipientStatus::Failed => 60,
            EmailRecipientStatus::Bounced => 70,
            EmailRecipientStatus::Complained, EmailRecipientStatus::Suppressed => 80,
        };
    }

    private function idempotencyKey(EmailProfile $profile, ProviderWebhookEventData $eventData): string
    {
        return hash('sha256', implode('|', [
            (string) $this->modelKey($profile),
            $eventData->provider,
            $eventData->eventType,
            $eventData->providerMessageId ?? '',
            $eventData->recipientEmail ?? '',
            json_encode($eventData->payload, JSON_THROW_ON_ERROR),
        ]));
    }

    private function applySuppression(EmailRecipient $recipient, EmailEventType $eventType, ProviderWebhookEventData $eventData): void
    {
        // Only a permanent bounce or a complaint stops future mail. A suppression applies to every
        // Email Studio message, password resets and receipts included, so a temporary failure never
        // causes one, and neither does an unsubscribe: a provider's unsubscribe is a choice about
        // marketing mail, so it is kept as an event and never silences transactional mail.
        $reason = match (true) {
            $eventType === EmailEventType::Bounced && $eventData->permanentBounce !== false => SuppressionReason::Bounce,
            $eventType === EmailEventType::Complained => SuppressionReason::Complaint,
            default => null,
        };

        if (! $reason instanceof SuppressionReason) {
            return;
        }

        SuppressEmailAddressAction::run(
            email: $recipient->email,
            reason: $reason,
            siteId: $recipient->site_id,
            siteScopeKey: $recipient->site_scope_key,
            source: 'provider-event',
            notes: sprintf('Automatically suppressed from provider %s event.', $eventType->value),
        );
    }

    private function modelKey(Model $model): int
    {
        $key = $model->getKey();

        return is_int($key) ? $key : 0;
    }

    private function nullableModelKey(?Model $model): ?int
    {
        return $model instanceof Model ? $this->modelKey($model) : null;
    }
}
