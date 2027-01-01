<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Enums\SuppressionReason;
use Capell\EmailStudio\Exceptions\RetryableEmailDeliveryException;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Support\EmailProviderRegistry;
use Capell\EmailStudio\Support\InactivePostmarkRecipientFailure;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * A message whose mail service could not be reached was certainly not sent. With $willTryAgain it goes back to
 * "Queued" and the exception is thrown on, so the caller can come back to it; without, it has failed.
 *
 * @method static EmailMessage run(EmailMessage|int $message, bool $willTryAgain = false)
 */
class DeliverEmailMessageAction
{
    use AsFake;
    use AsObject;

    /** @throws RetryableEmailDeliveryException */
    public function handle(EmailMessage|int $message, bool $willTryAgain = false): EmailMessage
    {
        $emailMessageId = $message instanceof EmailMessage ? (int) $message->getKey() : $message;

        if (! $this->claimForSending($emailMessageId)) {
            return EmailMessage::query()->with(['profile', 'recipients'])->findOrFail($emailMessageId);
        }

        $emailMessage = EmailMessage::query()->findOrFail($emailMessageId);
        $emailMessage->loadMissing(['profile', 'recipients']);

        $this->markNewSuppressions($emailMessage);

        if (! $emailMessage->recipients()->where('status', EmailRecipientStatus::Queued->value)->exists()) {
            return MarkEmailMessageDeliveryFailedAction::run($emailMessage, __('capell-email-studio::package.delivery.all_suppressed')) ?? $emailMessage;
        }

        $profile = $emailMessage->profile;

        if (! $profile instanceof EmailProfile) {
            return MarkEmailMessageDeliveryFailedAction::run($emailMessage, __('capell-email-studio::package.delivery.profile_missing')) ?? $emailMessage;
        }

        try {
            $providerResult = resolve(EmailProviderRegistry::class)
                ->adapter($profile->provider)
                ->send($emailMessage->fresh(['profile', 'recipients']) ?? $emailMessage);
        } catch (RetryableEmailDeliveryException $exception) {
            if (! $willTryAgain) {
                return MarkEmailMessageDeliveryFailedAction::run($emailMessage, $exception->getMessage()) ?? $emailMessage;
            }

            $emailMessage->update([
                'status' => EmailMessageStatus::Queued,
                'failure_reason' => $exception->getMessage(),
            ]);

            throw $exception;
        } catch (Throwable $throwable) {
            if (InactivePostmarkRecipientFailure::matches($throwable)) {
                return $this->suppressInactiveRecipients($emailMessage);
            }

            // The provider may have sent it, so a retry could send it twice; and a retry cannot
            // claim an uncertain message anyway. The scheduled reconciliation settles it instead.
            $this->markDeliveryUncertain($emailMessage, $throwable->getMessage());

            return $emailMessage->fresh(['profile', 'recipients']) ?? $emailMessage;
        }

        if (! $providerResult->successful) {
            return MarkEmailMessageDeliveryFailedAction::run($emailMessage, $providerResult->failureReason) ?? $emailMessage;
        }

        $recipientWriteSummary = $this->applyProviderRecipientResults($emailMessage, $providerResult->recipientProviderMessageIds, $providerResult->failedRecipientReasons);

        $emailMessage->update($this->messageStatusAttributes(
            $recipientWriteSummary['sent'],
            $recipientWriteSummary['failed'],
            $providerResult->failureReason,
        ));

        return $emailMessage->fresh(['profile', 'recipients']) ?? $emailMessage;
    }

    private function suppressInactiveRecipients(EmailMessage $message): EmailMessage
    {
        $failureReason = __('capell-email-studio::package.delivery.inactive_recipient');

        $message->recipients()
            ->where('status', EmailRecipientStatus::Queued->value)
            ->get()
            ->each(function (EmailRecipient $recipient) use ($message, $failureReason): void {
                SuppressEmailAddressAction::run(
                    email: $recipient->email,
                    reason: SuppressionReason::Provider,
                    siteId: $recipient->site_id,
                    siteScopeKey: $message->site_scope_key,
                    source: 'postmark_inactive_recipient',
                );

                $recipient->forceFill([
                    'status' => EmailRecipientStatus::Suppressed,
                    'suppressed_at' => now()->toImmutable(),
                    'failure_reason' => $failureReason,
                ])->save();
            });

        $message->update([
            'status' => EmailMessageStatus::Failed,
            'failed_at' => now()->toImmutable(),
            'failure_reason' => $failureReason,
        ]);

        return $message->fresh(['profile', 'recipients']) ?? $message;
    }

    private function claimForSending(int $emailMessageId): bool
    {
        $staleSendingCutoff = now()->subSeconds((int) config('capell-email-studio.sending_lock_ttl_seconds', 900));

        EmailMessage::query()
            ->whereKey($emailMessageId)
            ->where('status', EmailMessageStatus::Sending->value)
            ->where('updated_at', '<=', $staleSendingCutoff)
            ->update([
                'status' => EmailMessageStatus::Uncertain->value,
                // A builder update skips the encrypted cast, so encrypt the way the cast does (encryptString, not serialised encrypt()).
                'failure_reason' => Crypt::encryptString((string) __('capell-email-studio::package.delivery.uncertain_interrupted')),
                'updated_at' => now(),
            ]);

        return DB::transaction(fn (): bool => EmailMessage::query()
            ->whereKey($emailMessageId)
            ->whereIn('status', [EmailMessageStatus::Queued->value, EmailMessageStatus::Requested->value])
            ->update(['status' => EmailMessageStatus::Sending]) === 1);
    }

    private function markDeliveryUncertain(EmailMessage $message, ?string $failureReason): void
    {
        $message->update([
            'status' => EmailMessageStatus::Uncertain,
            'failed_at' => null,
            'failure_reason' => $failureReason ?? __('capell-email-studio::package.delivery.uncertain_reconcile'),
        ]);
    }

    private function markNewSuppressions(EmailMessage $message): void
    {
        $suppressedRecipientIds = [];

        foreach ($message->recipients()->where('status', EmailRecipientStatus::Queued->value)->get() as $recipient) {
            if (CheckEmailSuppressionAction::run($recipient->email, $message->site_scope_key) === false) {
                continue;
            }

            $suppressedRecipientIds[] = (int) $recipient->getKey();
        }

        if ($suppressedRecipientIds === []) {
            return;
        }

        EmailRecipient::query()
            ->whereKey($suppressedRecipientIds)
            ->update([
                'status' => EmailRecipientStatus::Suppressed->value,
                'suppressed_at' => now()->toImmutable(),
            ]);
    }

    /**
     * @param  array<int, string>  $providerMessageIds
     * @param  array<int, string>  $failedRecipientReasons
     * @return array{sent: int, failed: int}
     */
    private function applyProviderRecipientResults(EmailMessage $message, array $providerMessageIds, array $failedRecipientReasons): array
    {
        $totalRecipientCount = $message->recipients()->count();
        $queuedRecipients = $message->recipients()
            ->where('status', EmailRecipientStatus::Queued->value)
            ->get([
                'id',
                'site_id',
                'site_scope_key',
                'email_message_id',
                'type',
                'email',
                'normalized_email',
                'email_hash',
            ]);
        $sentAt = now()->toImmutable();
        $updatedAt = now()->toImmutable();
        $sentRecipientIds = [];
        $failedRecipientIdsByReason = [];

        foreach ($queuedRecipients as $recipient) {
            $recipientKey = $recipient->id;
            $failureReason = $failedRecipientReasons[$recipientKey] ?? null;

            if ($failureReason !== null) {
                $failedRecipientIdsByReason[$failureReason][] = $recipientKey;

                continue;
            }

            $recipient->forceFill([
                'status' => EmailRecipientStatus::Sent->value,
                'provider_message_id' => $providerMessageIds[$recipientKey] ?? null,
                'sent_at' => $sentAt,
                'updated_at' => $updatedAt,
            ])->save();
            $sentRecipientIds[] = $recipientKey;
        }

        foreach ($failedRecipientIdsByReason as $failureReason => $recipientIds) {
            EmailRecipient::query()->whereKey($recipientIds)->get()->each(
                static fn (EmailRecipient $recipient): bool => $recipient->forceFill([
                    'status' => EmailRecipientStatus::Failed->value,
                    'failure_reason' => $failureReason,
                ])->save(),
            );
        }

        return [
            'sent' => count($sentRecipientIds),
            'failed' => $totalRecipientCount - count($sentRecipientIds),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function messageStatusAttributes(int $sentCount, int $failedCount, ?string $failureReason): array
    {
        if ($sentCount === 0) {
            return [
                'status' => EmailMessageStatus::Failed,
                'failed_at' => now()->toImmutable(),
                'failure_reason' => $failureReason,
            ];
        }

        return [
            'status' => $failedCount > 0 ? EmailMessageStatus::PartiallyFailed : EmailMessageStatus::Sent,
            'sent_at' => now()->toImmutable(),
            'failure_reason' => $failureReason,
        ];
    }
}
