<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Actions;

use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Models\EmailMessage;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Settles every message whose provider outcome is unknown. Provider events settle it as
 * sent or partly failed; one with no evidence after the window is marked failed so an
 * admin can check the provider and send again, rather than waiting on a retry that
 * would never send.
 *
 * @method static array{reconciled: int, failed: int} run(?int $unresolvedAfterMinutes = null)
 */
final class ReconcileUncertainEmailDeliveriesAction
{
    use AsFake;
    use AsObject;

    public const int PAGE_SIZE = 100;

    /** @return array{reconciled: int, failed: int} */
    public function handle(?int $unresolvedAfterMinutes = null): array
    {
        $configured = config('capell-email-studio.uncertain_resolution_minutes', 60);
        $minutes = $unresolvedAfterMinutes ?? (is_numeric($configured) ? (int) $configured : 60);
        $cutoff = now()->subMinutes(max(1, $minutes));
        $reconciled = 0;
        $failed = 0;

        $this->releaseInterruptedMessages();

        EmailMessage::query()
            ->where('status', EmailMessageStatus::Uncertain->value)
            ->lazyById(self::PAGE_SIZE)
            ->each(function (EmailMessage $message) use ($cutoff, &$reconciled, &$failed): void {
                $settled = ReconcileUncertainEmailDeliveryAction::run($message);

                if ($settled->status !== EmailMessageStatus::Uncertain) {
                    $reconciled++;

                    return;
                }

                if ($settled->updated_at === null || $settled->updated_at->greaterThan($cutoff)) {
                    return;
                }

                $failed += DB::transaction(static fn (): int => EmailMessage::query()
                    ->whereKey($settled->getKey())
                    ->where('status', EmailMessageStatus::Uncertain->value)
                    ->update([
                        'status' => EmailMessageStatus::Failed->value,
                        'failed_at' => now(),
                        'failure_reason' => Crypt::encryptString((string) __('capell-email-studio::package.delivery.uncertain_expired')),
                        'updated_at' => now(),
                    ]));
            });

        return ['reconciled' => $reconciled, 'failed' => $failed];
    }

    /** A worker killed while sending leaves its message on "Sending", and the job's next attempt does not touch it. */
    private function releaseInterruptedMessages(): void
    {
        $lockSeconds = config('capell-email-studio.sending_lock_ttl_seconds', 900);

        EmailMessage::query()
            ->where('status', EmailMessageStatus::Sending->value)
            ->where('updated_at', '<=', now()->subSeconds(is_numeric($lockSeconds) ? (int) $lockSeconds : 900))
            ->update([
                'status' => EmailMessageStatus::Uncertain->value,
                'failure_reason' => Crypt::encryptString((string) __('capell-email-studio::package.delivery.uncertain_interrupted')),
                'updated_at' => now(),
            ]);
    }
}
