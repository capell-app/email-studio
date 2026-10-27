<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\MarkEmailMessageDeliveryInterruptedAction;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Jobs\SendEmailJob;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailRecipient;

it('preserves provider evidence when a failed job callback arrives', function (EmailMessageStatus $before, EmailMessageStatus $after): void {
    $accepted = in_array($before, [EmailMessageStatus::Sent, EmailMessageStatus::PartiallyFailed], true);
    $message = EmailMessage::factory()->create([
        'status' => $before,
        'sent_at' => $accepted ? now()->subMinute() : null,
        'failure_reason' => $before === EmailMessageStatus::Uncertain ? 'Original ambiguous handoff.' : null,
    ]);
    $recipient = EmailRecipient::factory()->for($message, 'message')->create([
        'status' => $accepted ? EmailRecipientStatus::Sent : EmailRecipientStatus::Queued,
        'sent_at' => $accepted ? now()->subMinute() : null,
        'provider_message_id' => $accepted ? 'accepted-provider-id' : null,
    ]);
    $sentAt = $message->sent_at;

    new SendEmailJob($message->id)->failed(new RuntimeException('Worker interrupted.'));

    expect($message->refresh()->status)->toBe($after)
        ->and($message->sent_at)->toEqual($sentAt)
        ->and($message->failed_at === null)->toBe($after !== EmailMessageStatus::Failed)
        ->and($recipient->refresh()->status)->toBe(match (true) {
            $accepted => EmailRecipientStatus::Sent,
            $after === EmailMessageStatus::Failed => EmailRecipientStatus::Failed,
            default => EmailRecipientStatus::Queued,
        })
        ->and($recipient->provider_message_id)->toBe($accepted ? 'accepted-provider-id' : null);

    if ($before === EmailMessageStatus::Uncertain) {
        expect($message->failure_reason)->toBe('Original ambiguous handoff.');
    }
})->with([
    'before claiming' => [EmailMessageStatus::Requested, EmailMessageStatus::Failed],
    'before queue handoff' => [EmailMessageStatus::Queued, EmailMessageStatus::Failed],
    'during handoff' => [EmailMessageStatus::Sending, EmailMessageStatus::Uncertain],
    'ambiguous handoff' => [EmailMessageStatus::Uncertain, EmailMessageStatus::Uncertain],
    'accepted' => [EmailMessageStatus::Sent, EmailMessageStatus::Sent],
    'partially accepted' => [EmailMessageStatus::PartiallyFailed, EmailMessageStatus::PartiallyFailed],
]);

it('ignores a failed job callback for a removed message', function (): void {
    expect(MarkEmailMessageDeliveryInterruptedAction::run(999999, 'Worker interrupted.'))->toBeNull()
        ->and(EmailMessage::query()->count())->toBe(0);
});
