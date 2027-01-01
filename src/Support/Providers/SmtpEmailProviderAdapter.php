<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support\Providers;

use Capell\EmailStudio\Actions\BuildAuthEmailMailMessageAction;
use Capell\EmailStudio\Contracts\EmailProviderAdapter;
use Capell\EmailStudio\Data\InboundEmailReplyData;
use Capell\EmailStudio\Data\ProviderSendResultData;
use Capell\EmailStudio\Data\ProviderWebhookEventData;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Exceptions\RetryableEmailDeliveryException;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Support\RefusedMailConnection;
use Illuminate\Contracts\Mail\Mailer as MailerContract;
use Illuminate\Mail\Message;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Override;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class SmtpEmailProviderAdapter implements EmailProviderAdapter
{
    #[Override]
    public function send(EmailMessage $message): ProviderSendResultData
    {
        $message->loadMissing(['profile', 'recipients']);
        $profile = $message->profile;

        throw_unless($profile instanceof EmailProfile, RuntimeException::class, 'Email message profile must be loaded before SMTP delivery.');

        $deliverableRecipients = $message->recipients
            ->filter(function (EmailRecipient $recipient): bool {
                $status = $recipient->status instanceof EmailRecipientStatus
                    ? $recipient->status
                    : EmailRecipientStatus::from((string) $recipient->status);

                return $status === EmailRecipientStatus::Queued;
            });

        // Tracking follows the profile. Mail Tracker reads its settings while the message is
        // sent, so they are set for this send only and restored afterwards.
        $trackOpens = (bool) $profile->track_opens;
        $trackClicks = (bool) $profile->track_clicks;
        $previousTracking = [config('mail-tracker.inject-pixel'), config('mail-tracker.track-links')];
        config(['mail-tracker.inject-pixel' => $trackOpens, 'mail-tracker.track-links' => $trackClicks]);

        try {
            $sentMessage = $this->mailer($message)->send([], [], function (Message $mail) use ($message, $profile, $deliverableRecipients, $trackOpens, $trackClicks): void {
                if (! $trackOpens && ! $trackClicks) {
                    $mail->getSymfonyMessage()->getHeaders()->addTextHeader(BuildAuthEmailMailMessageAction::NO_TRACK_HEADER, '1');
                }

                $this->compose($mail, $message, $profile, $deliverableRecipients);
            });
        } catch (TransportExceptionInterface $transportException) {
            throw_if(RefusedMailConnection::matches($transportException, $this->mailerName($message)), RetryableEmailDeliveryException::provider($transportException));

            throw $transportException;
        } finally {
            config(['mail-tracker.inject-pixel' => $previousTracking[0], 'mail-tracker.track-links' => $previousTracking[1]]);
        }

        if ($sentMessage === null) {
            return new ProviderSendResultData(
                successful: false,
                failureReason: __('capell-email-studio::package.delivery.send_cancelled'),
            );
        }

        $providerMessageId = $this->providerMessageId($sentMessage);

        return new ProviderSendResultData(
            successful: true,
            recipientProviderMessageIds: $deliverableRecipients
                ->mapWithKeys(fn (EmailRecipient $recipient): array => $providerMessageId === null ? [] : [(int) $recipient->getKey() => $providerMessageId])
                ->all(),
        );
    }

    #[Override]
    public function normalizeWebhookPayload(array $payload, array $headers = []): ProviderWebhookEventData
    {
        return new ProviderWebhookEventData(
            provider: $this->providerKey(),
            eventType: (string) ($payload['event'] ?? 'sent'),
            providerMessageId: isset($payload['message_id']) ? (string) $payload['message_id'] : null,
            recipientEmail: isset($payload['recipient']) ? (string) $payload['recipient'] : null,
            idempotencyKey: isset($payload['id']) ? (string) $payload['id'] : null,
            payload: $payload,
        );
    }

    #[Override]
    public function normalizeInboundReply(array $payload, array $headers = []): InboundEmailReplyData
    {
        return new InboundEmailReplyData(
            provider: $this->providerKey(),
            providerMessageId: isset($payload['message_id']) ? (string) $payload['message_id'] : null,
            fromEmail: (string) ($payload['from_email'] ?? ''),
            fromName: isset($payload['from_name']) ? (string) $payload['from_name'] : null,
            subject: isset($payload['subject']) ? (string) $payload['subject'] : null,
            textBody: isset($payload['text']) ? (string) $payload['text'] : null,
            htmlBody: isset($payload['html']) ? (string) $payload['html'] : null,
            payload: $payload,
        );
    }

    protected function mailer(EmailMessage $message): MailerContract
    {
        $mailerName = $this->mailerName($message);

        return Mail::mailer($mailerName);
    }

    protected function mailerName(EmailMessage $message): ?string
    {
        $mailerName = $message->profile->provider_settings['mailer'] ?? null;

        return is_string($mailerName) ? $mailerName : null;
    }

    protected function providerKey(): string
    {
        return 'smtp';
    }

    /** @param  Collection<int, EmailRecipient>  $deliverableRecipients */
    private function compose(Message $mail, EmailMessage $message, EmailProfile $profile, Collection $deliverableRecipients): void
    {
        $mail->subject($message->subject);
        $mail->from($profile->from_email, $profile->from_name);

        if ($profile->reply_to_email !== null) {
            $mail->replyTo($profile->reply_to_email, $profile->reply_to_name);
        }

        foreach ($deliverableRecipients as $recipient) {
            if ($recipient->type === 'cc') {
                $mail->cc($recipient->email, $recipient->name);

                continue;
            }

            if ($recipient->type === 'bcc') {
                $mail->bcc($recipient->email, $recipient->name);

                continue;
            }

            $mail->to($recipient->email, $recipient->name);
        }

        if ($message->rendered_html !== null) {
            $mail->html($message->rendered_html);
        }

        if ($message->rendered_text !== null) {
            $mail->text($message->rendered_text);
        }

        foreach ($this->attachments($message) as $attachment) {
            $contents = Storage::disk($attachment['disk'])->get($attachment['path']);

            if (! is_string($contents)) {
                continue;
            }

            $mail->attachData(
                $contents,
                $attachment['name'],
                ['mime' => $attachment['mime']],
            );
        }
    }

    /**
     * @return array<int, array{disk: string, path: string, name: string, mime: string}>
     */
    private function attachments(EmailMessage $message): array
    {
        $attachments = $message->attachments;

        if (! is_array($attachments)) {
            return [];
        }

        return collect($attachments)
            ->filter(static fn (mixed $attachment): bool => is_array($attachment)
                && array_key_exists('disk', $attachment)
                && array_key_exists('path', $attachment)
                && array_key_exists('name', $attachment)
                && array_key_exists('mime', $attachment)
                && is_string($attachment['disk'])
                && is_string($attachment['path'])
                && is_string($attachment['name'])
                && is_string($attachment['mime']))
            ->map(static fn (array $attachment): array => [
                'disk' => $attachment['disk'],
                'path' => $attachment['path'],
                'name' => $attachment['name'],
                'mime' => $attachment['mime'],
            ])
            ->values()
            ->all();
    }

    private function providerMessageId(SentMessage $sentMessage): ?string
    {
        $messageId = $sentMessage->getMessageId();

        return trim($messageId) !== '' ? trim($messageId) : null;
    }
}
