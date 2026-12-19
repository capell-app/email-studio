<?php

declare(strict_types=1);

use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\InstalledRuntimeLifecycle;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\EmailStudio\Models\EmailEvent;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Models\EmailReply;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\ManifestProviders;
use Illuminate\Support\Facades\DB;

it('exports decrypted and erases subject email records through Core\'s privacy registry', function (): void {
    CapellCore::forcePackageInstalled(EmailStudioServiceProvider::$packageName);
    app()->instance(InstalledRuntimeLifecycle::class, new InstalledRuntimeLifecycle(app()));
    app()->forgetInstance(PrivacySubjectRegistry::class);
    foreach (ManifestProviders::for('email-studio') as $provider) {
        app()->register($provider, force: true);
    }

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
    $registry = resolve(PrivacySubjectRegistry::class);
    $privacySubject = PrivacySubject::forModel($subject);
    $export = $registry->export($privacySubject)['email-studio']->data;
    $result = $registry->erase($privacySubject, PrivacyErasureMode::Delete);

    expect($storedRecipientEmail)->not->toBe('Subject@Example.test')
        ->and(array_keys($registry->exporters()))->toContain('email-studio')
        ->and(array_keys($registry->erasers()))->toContain('email-studio')
        ->and(data_get($export, 'messages'))->toHaveCount(2)
        ->and(data_get($export, 'recipients.0.email'))->toBe('Subject@Example.test')
        ->and(data_get($export, 'recipients.0'))->not->toHaveKey('email_hash')
        ->and(data_get($export, 'events.0.provider_payload.recipient'))->toBe('subject@example.test')
        ->and(data_get($export, 'replies.0.body'))->toBe('Private reply body')
        ->and(data_get($export, 'suppressions'))->toHaveCount(1)
        ->and(data_get($export, 'tracked_emails.0.content'))->toBe('Tracked private content')
        ->and($result->failures)->toBe([])
        ->and($result->receipts)->toHaveCount(1)
        ->and($result->receipts[0]->contributor)->toBe('email-studio')
        ->and($result->receipts[0]->mode)->toBe(PrivacyErasureMode::Anonymize)
        ->and($result->receipts[0]->affectedRecords)->toBe(6)
        ->and($result->receipts[0]->suppressionMarkerRetained)->toBeTrue()
        ->and($registry->suppressionMarkerContributors($privacySubject))->toContain('email-studio')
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
