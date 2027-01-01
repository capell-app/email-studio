<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\DeliverEmailMessageAction;
use Capell\EmailStudio\Actions\ReconcileUncertainEmailDeliveriesAction;
use Capell\EmailStudio\Actions\SendEmailAction;
use Capell\EmailStudio\Actions\SuppressEmailAddressAction;
use Capell\EmailStudio\Data\EmailAddressData;
use Capell\EmailStudio\Data\EmailHeaderData;
use Capell\EmailStudio\Data\SendEmailData;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Enums\EmailRecipientStatus;
use Capell\EmailStudio\Jobs\SendEmailJob;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailTemplate;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Spatie\LaravelData\DataCollection;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

// Red before: the scheduled check read only uncertain messages, so nothing ever moved this one on.
it('moves a message on when its worker stopped while sending', function (): void {
    $profile = EmailProfile::factory()->create();
    $interrupted = EmailMessage::factory()->for($profile, 'profile')->create(['status' => EmailMessageStatus::Sending]);
    EmailRecipient::factory()->for($interrupted, 'message')->create(['status' => EmailRecipientStatus::Queued]);
    EmailMessage::query()->whereKey($interrupted->getKey())->update(['updated_at' => now()->subHour()]);
    $sending = EmailMessage::factory()->for($profile, 'profile')->create(['status' => EmailMessageStatus::Sending]);

    ReconcileUncertainEmailDeliveriesAction::run();

    expect($interrupted->refresh()->status)->toBe(EmailMessageStatus::Uncertain)
        ->and($interrupted->failure_reason)->toBe(__('capell-email-studio::package.delivery.uncertain_interrupted'))
        ->and($sending->refresh()->status)->toBe(EmailMessageStatus::Sending);

    $this->travel(2)->hours();
    ReconcileUncertainEmailDeliveriesAction::run();

    expect($interrupted->refresh()->status)->toBe(EmailMessageStatus::Failed);
});

// Red before: no job was queued and the message stayed on "Queued".
it('says that nothing was sent when every recipient is suppressed', function (): void {
    Queue::fake();
    EmailProfile::factory()->create(['provider' => EmailProviderType::Fake, 'is_default' => true]);
    $template = EmailTemplate::factory()->create(['key' => 'account.notice', 'variables' => []]);
    EmailTemplateVariant::factory()->for($template, 'template')->create([
        'locale' => 'en',
        'subject' => 'Notice',
        'html_body' => '<p>Notice</p>',
        'text_body' => 'Notice',
    ]);
    SuppressEmailAddressAction::run('reader@example.test');

    $message = SendEmailAction::run(new SendEmailData(
        templateKey: 'account.notice',
        to: new DataCollection(EmailAddressData::class, [new EmailAddressData('reader@example.test')]),
        cc: new DataCollection(EmailAddressData::class, []),
        bcc: new DataCollection(EmailAddressData::class, []),
        siteId: null,
        siteScopeKey: 'global',
        emailProfileId: null,
        variables: [],
        headers: new DataCollection(EmailHeaderData::class, []),
        triggeredByType: null,
        triggeredById: null,
        queue: true,
    ));

    expect($message->status)->toBe(EmailMessageStatus::Failed)
        ->and($message->failure_reason)->toBe(__('capell-email-studio::package.delivery.all_suppressed'));

    Queue::assertNotPushed(SendEmailJob::class);
});

/** @param list<Throwable|null> $answers what happens at each try; null means the mail service takes the message */
function mailServiceThat(array $answers): EmailMessage
{
    $transport = new class($answers) extends AbstractTransport
    {
        /** @param list<Throwable|null> $answers */
        public function __construct(private array $answers)
        {
            parent::__construct();
        }

        #[Override]
        public function __toString(): string
        {
            return 'answers://';
        }

        #[Override]
        protected function doSend(SentMessage $message): void
        {
            $answer = array_shift($this->answers);

            if ($answer !== null) {
                throw $answer;
            }
        }
    };
    Mail::purge('answers');
    Mail::extend('answers', static fn (): AbstractTransport => $transport);
    config()->set('mail.mailers.answers', ['transport' => 'answers']);
    $profile = EmailProfile::factory()->create(['provider' => EmailProviderType::Smtp, 'provider_settings' => ['mailer' => 'answers']]);
    $message = EmailMessage::factory()->for($profile, 'profile')->create(['status' => EmailMessageStatus::Queued]);
    EmailRecipient::factory()->for($message, 'message')->create(['status' => EmailRecipientStatus::Queued]);

    return $message;
}

function refusedConnection(): TransportException
{
    return new TransportException('Connection could not be established with host "mail.example.test:587": Connection refused');
}

// Red before: the first refused connection made the message uncertain, and it was never tried again.
it('tries again when the mail service could not be reached, and sends the message once', function (): void {
    $message = mailServiceThat([refusedConnection(), null]);

    $first = new SendEmailJob($message->id)->withFakeQueueInteractions();
    $first->handle();
    $first->assertReleased(60);
    expect($message->refresh()->status)->toBe(EmailMessageStatus::Queued)
        ->and($message->recipients()->sole()->status)->toBe(EmailRecipientStatus::Queued);

    $second = new SendEmailJob($message->id)->withFakeQueueInteractions();
    $second->handle();
    $second->assertNotReleased();
    expect($message->refresh()->status)->toBe(EmailMessageStatus::Sent)
        ->and($message->failure_reason)->toBeNull();
});

it('gives up after the last try, and at once where nothing comes back to the message', function (): void {
    $message = mailServiceThat([refusedConnection(), refusedConnection()]);
    $last = new SendEmailJob($message->id)->withFakeQueueInteractions();
    throw_unless($last->job instanceof FakeJob, LogicException::class);
    $last->job->attempts = $last->tries;
    $last->handle();
    $last->assertFailed();
    $last->failed(refusedConnection());
    expect($message->refresh()->status)->toBe(EmailMessageStatus::Failed)
        ->and($message->recipients()->sole()->status)->toBe(EmailRecipientStatus::Failed);

    $direct = mailServiceThat([refusedConnection()]);
    expect(DeliverEmailMessageAction::run($direct)->status)->toBe(EmailMessageStatus::Failed);

    // A site without a queue sends within the visitor's request, which must not end in an error.
    config()->set('queue.default', 'sync');
    $withoutQueue = mailServiceThat([refusedConnection()]);
    dispatch(new SendEmailJob($withoutQueue->id));
    expect($withoutQueue->refresh()->status)->toBe(EmailMessageStatus::Failed);
});

it('does not try again when the mail service may have the message', function (Closure $prepare): void {
    $message = mailServiceThat([$prepare(), null]);

    $job = new SendEmailJob($message->id)->withFakeQueueInteractions();
    $job->handle();

    $job->assertNotReleased();

    expect($message->refresh()->status)->toBe(EmailMessageStatus::Uncertain);
})->with([
    'the connection broke during the send' => [static fn (): TransportException => new TransportException('Connection to "mail.example.test:587" timed out.')],
    'the answer of the service did not arrive' => [static fn (): TransportException => new TransportException('Could not reach the remote mail server.', 0, new RuntimeException('Operation timed out after 5001 milliseconds with 0 bytes received'))],
    'a mail that a listener sent after it was refused' => [static function (): null {
        Event::listen(MessageSent::class, static fn (): never => throw refusedConnection());

        return null;
    }],
]);

it('leaves it open whether a message was sent when one of several mail services failed', function (): void {
    $message = mailServiceThat([refusedConnection()]);
    config()->set('mail.mailers.several', ['transport' => 'failover', 'mailers' => ['answers']]);
    EmailProfile::query()->sole()->update(['provider_settings' => ['mailer' => 'several']]);

    $job = new SendEmailJob($message->id)->withFakeQueueInteractions();
    $job->handle();

    $job->assertNotReleased();

    expect($message->refresh()->status)->toBe(EmailMessageStatus::Uncertain);
});
