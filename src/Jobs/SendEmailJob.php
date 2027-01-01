<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Jobs;

use Capell\EmailStudio\Actions\DeliverEmailMessageAction;
use Capell\EmailStudio\Actions\MarkEmailMessageDeliveryInterruptedAction;
use Capell\EmailStudio\Exceptions\RetryableEmailDeliveryException;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendEmailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 4;

    public int $timeout = 60;

    public function __construct(
        public int $emailMessageId,
    ) {}

    public function handle(): void
    {
        try {
            DeliverEmailMessageAction::run($this->emailMessageId, willTryAgain: true);
        } catch (RetryableEmailDeliveryException $exception) {
            $this->tryAgainOrGiveUp($exception);
        }
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(2)->toImmutable();
    }

    public function failed(Throwable $exception): void
    {
        MarkEmailMessageDeliveryInterruptedAction::run($this->emailMessageId, $exception->getMessage());
    }

    /** The job never throws on: a site that sends without a queue would show the visitor an error. */
    private function tryAgainOrGiveUp(RetryableEmailDeliveryException $exception): void
    {
        if ($this->job === null) {
            $this->failed($exception);
        } elseif ($this->job instanceof SyncJob || $this->attempts() >= $this->tries) {
            $this->fail($exception);
        } else {
            $this->release($this->backoff()[$this->attempts() - 1] ?? 900);
        }
    }
}
