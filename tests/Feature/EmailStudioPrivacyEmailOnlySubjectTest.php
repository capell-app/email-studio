<?php

declare(strict_types=1);

use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\InstalledRuntimeLifecycle;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailRecipient;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Capell\Tests\Support\ManifestProviders;

it('exports and erases a recipient for an email-only privacy request', function (): void {
    CapellCore::forcePackageInstalled(EmailStudioServiceProvider::$packageName);
    app()->instance(InstalledRuntimeLifecycle::class, new InstalledRuntimeLifecycle(app()));
    app()->forgetInstance(PrivacySubjectRegistry::class);
    foreach (ManifestProviders::for('email-studio') as $provider) {
        app()->register($provider, force: true);
    }

    $message = EmailMessage::factory()->for(EmailProfile::factory()->create(), 'profile')->create();
    $recipient = EmailRecipient::factory()->for($message, 'message')->create([
        'email' => 'guest@example.test',
        'normalized_email' => 'guest@example.test',
        'email_hash' => hash('sha256', 'guest@example.test'),
        'name' => 'Guest Recipient',
    ]);
    $otherRecipient = EmailRecipient::factory()->for($message, 'message')->create([
        'email' => 'other@example.test',
        'normalized_email' => 'other@example.test',
        'email_hash' => hash('sha256', 'other@example.test'),
    ]);

    $registry = resolve(PrivacySubjectRegistry::class);
    $subject = PrivacySubject::forEmail('Guest@Example.test');
    $export = $registry->export($subject)['email-studio']->data;
    $receipts = array_values(array_filter($registry->erase($subject, PrivacyErasureMode::Delete)->receipts, static fn ($receipt): bool => $receipt->contributor === 'email-studio'));

    expect(data_get($export, 'recipients'))->toHaveCount(1)
        ->and(data_get($export, 'recipients.0.name'))->toBe('Guest Recipient')
        ->and($receipts)->toHaveCount(1)
        ->and($receipts[0]->affectedRecords)->toBe(1)
        ->and(EmailRecipient::query()->whereKey($recipient->getKey())->exists())->toBeFalse()
        ->and(EmailRecipient::query()->whereKey($otherRecipient->getKey())->exists())->toBeTrue();
});
