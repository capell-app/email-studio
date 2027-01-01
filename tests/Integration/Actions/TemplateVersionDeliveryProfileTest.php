<?php

declare(strict_types=1);

use Capell\EmailStudio\Actions\SendEmailAction;
use Capell\EmailStudio\Data\EmailAddressData;
use Capell\EmailStudio\Data\EmailHeaderData;
use Capell\EmailStudio\Data\SendEmailData;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailTemplate;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Illuminate\Support\Facades\Queue;
use Spatie\LaravelData\DataCollection;

// Red before: only a draft test read the version's profile, so live mail always used the default one.
it('sends live mail through the delivery profile chosen on the active version', function (): void {
    Queue::fake();
    EmailProfile::factory()->create(['provider' => EmailProviderType::Fake, 'is_default' => true]);
    $chosen = EmailProfile::factory()->create(['provider' => EmailProviderType::Fake, 'is_default' => false]);
    $template = EmailTemplate::factory()->create(['key' => 'account.notice', 'variables' => []]);
    EmailTemplateVariant::factory()->for($template, 'template')->create([
        'locale' => 'en',
        'email_profile_id' => $chosen->getKey(),
        'subject' => 'Notice',
        'html_body' => '<p>Notice</p>',
        'text_body' => 'Notice',
    ]);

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

    expect($message->email_profile_id)->toBe($chosen->getKey());
});
