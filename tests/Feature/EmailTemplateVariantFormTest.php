<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Admin\Testing\Filament\ReadsRawSchemaComponents;
use Capell\Core\Models\Site;
use Capell\EmailStudio\Actions\ActivateEmailTemplateVariantAction;
use Capell\EmailStudio\Actions\CreateEmailTemplateOverrideAction;
use Capell\EmailStudio\Actions\EnsureEmailTemplateRegistrationsAction;
use Capell\EmailStudio\Data\EmailTemplateDefinitionData;
use Capell\EmailStudio\Enums\EmailVariantStatus;
use Capell\EmailStudio\Filament\Resources\EmailTemplates\Pages\ListEmailTemplates;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\EmailTemplateVariantResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\Pages\EditEmailTemplateVariant;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\Pages\ListEmailTemplateVariants;
use Capell\EmailStudio\Models\EmailTemplateRegistration;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Capell\Tests\Support\SchemaStateHarness;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Application;
use Iterator;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sinnbeck\DomAssertions\TestHtml;

final class EmailTemplateVariantFormTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    /** @return Iterator<string, array{string, string}> */
    public static function recipientLabels(): Iterator
    {
        yield 'CC' => ['Add CC recipient', 'Add to cC defaults'];
        yield 'BCC' => ['Add BCC recipient', 'Add to bCC defaults'];
    }

    #[Test]
    #[DataProvider('recipientLabels')]
    public function it_renders_acronym_recipient_add_buttons_without_lowercasing_their_labels(string $label, string $brokenLabel): void
    {
        $this->actingAsAdmin();
        resolve(EmailTemplateRegistry::class)->registerDefinition(new EmailTemplateDefinitionData(
            key: 'form.preview',
            packageName: 'capell-app/email-studio',
            name: 'Form preview',
            subject: 'Form preview',
            html: '<p>Form preview</p>',
        ));
        $variant = CreateEmailTemplateOverrideAction::run('form.preview');

        $form = Livewire::test(EditEmailTemplateVariant::class, ['record' => $variant->getRouteKey()])
            ->assertSuccessful()
            ->assertSee($label)
            ->assertDontSee($brokenLabel);

        TestHtml::make($form->html())->assertContainsElement('button', ['text' => $label]);
    }

    #[Test]
    public function it_labels_both_recipient_address_inputs_as_email_addresses(): void
    {
        $schema = EmailTemplateVariantResource::form(
            Schema::make(new SchemaStateHarness),
        );
        $checked = [];

        foreach ($schema->getComponents() as $component) {
            if (! $component instanceof Repeater) {
                continue;
            }

            $fields = ReadsRawSchemaComponents::childComponents($component);
            $this->assertInstanceOf(TextInput::class, $fields[0]);
            $this->assertSame('email', $fields[0]->getName());
            $this->assertSame('Email address', $fields[0]->getLabel());
            $checked[] = $component->getName();
        }

        $this->assertSame(['cc', 'bcc'], $checked);
    }

    #[Test]
    public function it_changes_a_live_version_only_through_a_new_draft(): void
    {
        $this->actingAsAdmin();
        $live = CreateEmailTemplateOverrideAction::run('auth.welcome');
        $live->update(['subject' => 'Our own welcome']);
        ActivateEmailTemplateVariantAction::run($live);

        Livewire::test(EditEmailTemplateVariant::class, ['record' => $live->getRouteKey()])
            ->assertSee(__('capell-email-studio::templates.messages.not_a_draft'))
            ->assertFormFieldDisabled('subject')
            ->fillForm(['subject' => 'Changed at once'])
            ->call('save')
            ->callAction('newDraft');

        $draft = EmailTemplateVariant::query()->where('status', EmailVariantStatus::Draft)->sole();

        $this->assertSame('Our own welcome', $live->refresh()->subject);
        $this->assertSame('Our own welcome', $draft->subject);
        $this->assertSame($live->version + 1, $draft->version);
        $this->assertNull($draft->approved_at);
    }

    #[Test]
    public function it_does_not_save_a_draft_that_went_live_while_it_was_open(): void
    {
        $this->actingAsAdmin();
        $draft = CreateEmailTemplateOverrideAction::run('auth.welcome');
        $page = Livewire::test(EditEmailTemplateVariant::class, ['record' => $draft->getRouteKey()])
            ->fillForm(['subject' => 'Written before it went live']);
        ActivateEmailTemplateVariantAction::run($draft);

        $page->call('save')->assertNotified(__('capell-email-studio::templates.messages.not_a_draft'));

        $this->assertNotSame('Written before it went live', $draft->refresh()->subject);
    }

    #[Test]
    public function it_starts_a_site_from_the_version_that_people_receive_now(): void
    {
        $live = CreateEmailTemplateOverrideAction::run('auth.welcome');
        $live->update(['subject' => 'Our own welcome']);
        ActivateEmailTemplateVariantAction::run($live);
        $site = Site::factory()->create();

        $draft = CreateEmailTemplateOverrideAction::run('auth.welcome', $site->id, 'site:' . $site->id);

        $this->assertSame('Our own welcome', $draft->subject);
        $this->assertSame([$site->id, 'site:' . $site->id, 1], [$draft->site_id, $draft->site_scope_key, $draft->version]);
        $this->assertSame('site:' . $site->id, $draft->template?->site_scope_key);
    }

    #[Test]
    public function it_keeps_a_password_mail_without_its_link_from_going_live(): void
    {
        $this->actingAsAdmin();
        $draft = CreateEmailTemplateOverrideAction::run('auth.reset-password');
        $words = $draft->html_body;
        $draft->update(['html_body' => '<p>Choose a new password.</p>']);

        Livewire::test(ListEmailTemplateVariants::class)
            ->callAction(TestAction::make('activate')->table($draft))
            ->assertNotified(__('capell-email-studio::templates.messages.variant_not_activated'));
        $this->assertSame(EmailVariantStatus::Draft, $draft->refresh()->status);

        $draft->update(['html_body' => $words]);
        ActivateEmailTemplateVariantAction::run($draft);
        $this->assertSame(EmailVariantStatus::Active, $draft->refresh()->status);
    }

    #[Test]
    public function it_opens_the_new_draft_after_customise(): void
    {
        $this->actingAsAdmin();
        EnsureEmailTemplateRegistrationsAction::run();
        $registration = EmailTemplateRegistration::query()->where('template_key', 'auth.welcome')->firstOrFail();

        Livewire::test(ListEmailTemplates::class)
            ->callAction(TestAction::make('customize')->table($registration))
            ->assertRedirect(EmailTemplateVariantResource::getUrl('edit', ['record' => EmailTemplateVariant::query()->sole()]));
    }

    /**
     * @param  Application  $app
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), AdminPanelProvider::class];
    }
}
