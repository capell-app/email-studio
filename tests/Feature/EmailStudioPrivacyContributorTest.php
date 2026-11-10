<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\InstalledRuntimeLifecycle;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailReply;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Support\PrivacySubjectExporterRegistry;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Support\Facades\DB;

it('exports decrypted and erases subject email records through the privacy registries', function (): void {
    app()->singleton(PrivacySubjectEraserRegistry::class);
    app()->singleton(PrivacySubjectExporterRegistry::class);

    CapellCore::forcePackageInstalled(EmailStudioServiceProvider::$packageName);
    app()->instance(InstalledRuntimeLifecycle::class, new InstalledRuntimeLifecycle(app()));
    app()->register(EmailStudioServiceProvider::class, force: true);

    $subject = User::factory()->create(['email' => 'Subject@Example.test']);
    $profile = EmailProfile::factory()->create();
    $directMessage = EmailMessage::factory()->for($profile, 'profile')->create([
        'subject' => 'Subject-triggered notice',
        'triggered_by_type' => $subject->getMorphClass(),
        'triggered_by_id' => $subject->getKey(),
    ]);
    $relatedMessage = EmailMessage::factory()->for($profile, 'profile')->create([
        'subject' => 'Subject delivery',
    ]);
    $recipient = EmailRecipient::factory()->for($relatedMessage, 'message')->create([
        'email' => 'Subject@Example.test',
        'normalized_email' => 'subject@example.test',
        'email_hash' => hash('sha256', 'subject@example.test'),
        'name' => 'Privacy Subject',
    ]);
    $otherRecipient = EmailRecipient::factory()->for($relatedMessage, 'message')->create([
        'email' => 'other@example.test',
        'normalized_email' => 'other@example.test',
        'email_hash' => hash('sha256', 'other@example.test'),
    ]);
    EmailEvent::factory()->create([
        'email_profile_id' => $profile->getKey(),
        'email_message_id' => $relatedMessage->getKey(),
        'email_recipient_id' => $recipient->getKey(),
        'provider_payload' => ['recipient' => 'subject@example.test'],
    ]);
    EmailReply::factory()->create([
        'email_message_id' => $relatedMessage->getKey(),
        'email_recipient_id' => $recipient->getKey(),
        'from_email' => 'subject@example.test',
        'normalized_from_email' => 'subject@example.test',
        'from_email_hash' => hash('sha256', 'subject@example.test'),
        'body' => 'Private reply body',
    ]);
    EmailSuppression::factory()->create([
        'email' => 'subject@example.test',
        'normalized_email' => 'subject@example.test',
        'email_hash' => hash('sha256', 'subject@example.test'),
    ]);
    SentEmail::query()->create([
        'hash' => md5('subject-tracked-email'),
        'sender_email' => 'sender@example.test',
        'recipient_email' => 'Subject@Example.test',
        'subject' => 'Tracked subject email',
        'content' => 'Tracked private content',
    ]);

    $storedRecipientEmail = DB::table('email_recipients')->where('id', $recipient->getKey())->value('email');
    $exportRegistry = app(PrivacySubjectExporterRegistry::class);
    $eraserRegistry = app(PrivacySubjectEraserRegistry::class);
    $export = $exportRegistry->export($subject);

    expect($storedRecipientEmail)->not->toBe('Subject@Example.test')
        ->and($exportRegistry->registeredKeys())->toBe(['email-studio'])
        ->and($eraserRegistry->registeredKeys())->toBe(['email-studio'])
        ->and(data_get($export, 'email-studio.messages'))->toHaveCount(2)
        ->and(data_get($export, 'email-studio.recipients.0.email'))->toBe('Subject@Example.test')
        ->and(data_get($export, 'email-studio.recipients.0'))->not->toHaveKey('email_hash')
        ->and(data_get($export, 'email-studio.events.0.provider_payload.recipient'))->toBe('subject@example.test')
        ->and(data_get($export, 'email-studio.replies.0.body'))->toBe('Private reply body')
        ->and(data_get($export, 'email-studio.suppressions'))->toHaveCount(1)
        ->and(data_get($export, 'email-studio.tracked_emails.0.content'))->toBe('Tracked private content')
        ->and($eraserRegistry->anonymize($subject))->toBe(6)
        ->and(EmailMessage::query()->whereKey($directMessage->getKey())->exists())->toBeFalse()
        ->and(EmailMessage::query()->whereKey($relatedMessage->getKey())->exists())->toBeTrue()
        ->and(EmailRecipient::query()->whereKey($recipient->getKey())->exists())->toBeFalse()
        ->and(EmailRecipient::query()->whereKey($otherRecipient->getKey())->exists())->toBeTrue()
        ->and(EmailEvent::query()->count())->toBe(0)
        ->and(EmailReply::query()->count())->toBe(0)
        // The suppression stays so mail to the address cannot restart, but no longer names the person.
        ->and(EmailSuppression::query()->sole()->email)->toBeNull()
        ->and(EmailSuppression::query()->sole()->email_hash)->toBe(hash('sha256', 'subject@example.test'))
        ->and(SentEmail::query()->count())->toBe(0);
});
