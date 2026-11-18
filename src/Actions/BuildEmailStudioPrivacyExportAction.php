<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Models\InboundWebhookEvent;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailReply;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\SentEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static array<string, mixed> run(Model|PrivacySubject $subject)
 */
final class BuildEmailStudioPrivacyExportAction
{
    use AsFake;
    use AsObject;

    /**
     * @return array<string, mixed>
     */
    public function handle(Model|PrivacySubject $subject): array
    {
        $recordIds = ResolveEmailStudioPrivacyRecordIdsAction::run($subject);

        return array_filter([
            'messages' => EmailMessage::query()->whereKey($recordIds->relatedMessageIds)->oldest('id')->get()
                ->map(static fn (EmailMessage $message): array => Arr::except($message->toArray(), [
                    'id', 'email_profile_id', 'email_template_id', 'email_template_variant_id',
                    'triggered_by_type', 'triggered_by_id',
                ]))->values()->all(),
            'recipients' => EmailRecipient::query()->whereKey($recordIds->recipientIds)->oldest('id')->get()
                ->map(static fn (EmailRecipient $recipient): array => Arr::except($recipient->toArray(), [
                    'id', 'email_message_id', 'email_hash',
                ]))->values()->all(),
            'events' => EmailEvent::query()->whereKey($recordIds->eventIds)->oldest('id')->get()
                ->map(static fn (EmailEvent $event): array => Arr::except($event->toArray(), [
                    'id', 'email_profile_id', 'email_message_id', 'email_recipient_id', 'idempotency_key',
                ]))->values()->all(),
            'replies' => EmailReply::query()->whereKey($recordIds->replyIds)->oldest('id')->get()
                ->map(static fn (EmailReply $reply): array => Arr::except($reply->toArray(), [
                    'id', 'email_message_id', 'email_recipient_id', 'from_email_hash',
                ]))->values()->all(),
            'suppressions' => EmailSuppression::query()->whereKey($recordIds->suppressionIds)->oldest('id')->get()
                ->map(static fn (EmailSuppression $suppression): array => Arr::except($suppression->toArray(), [
                    'id', 'email_hash',
                ]))->values()->all(),
            'tracked_emails' => SentEmail::query()->whereKey($recordIds->sentEmailIds)->oldest('id')->get()
                ->map(static fn (SentEmail $sentEmail): array => Arr::except($sentEmail->toArray(), [
                    'id', 'hash', 'headers', 'message_id', 'meta',
                ]))->values()->all(),
            // Core hides webhook payloads from serialisation; the data subject is owed them.
            'webhook_events' => InboundWebhookEvent::query()->whereKey($recordIds->webhookEventIds)->oldest('id')->get()
                ->map(static fn (InboundWebhookEvent $webhookEvent): array => Arr::except($webhookEvent->makeVisible('payload')->toArray(), [
                    'id', 'payload_hash', 'handler',
                ]))->values()->all(),
        ], static fn (array $records): bool => $records !== []);
    }
}
