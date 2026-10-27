<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Admin\Testing\Filament\ReadsRawSchemaComponents;
use Capell\EmailStudio\Actions\CreateEmailTemplateOverrideAction;
use Capell\EmailStudio\Data\EmailTemplateDefinitionData;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\EmailTemplateVariantResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\Pages\EditEmailTemplateVariant;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Capell\Tests\Support\SchemaStateHarness;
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
