<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\EmailStudio\Actions\CreateEmailTemplateOverrideAction;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\Pages\EditEmailTemplateVariant;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\Test;

/** Red before: both exceptions left the action and the editor got an error page. */
final class EmailTemplateTestProblemsTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    #[Test]
    public function a_test_without_a_delivery_profile_says_what_to_set_up(): void
    {
        $this->actingAsAdmin();
        $draft = CreateEmailTemplateOverrideAction::run('auth.welcome');

        Livewire::test(EditEmailTemplateVariant::class, ['record' => $draft->getRouteKey()])
            ->callAction('send_draft_test', ['email' => 'tester@example.test'])
            ->assertNotified((string) __('capell-email-studio::templates.messages.test_failed'));

        $this->assertSame(0, EmailMessage::query()->count());
    }

    #[Test]
    public function a_test_of_a_template_with_an_unknown_variable_says_so(): void
    {
        $this->actingAsAdmin();
        EmailProfile::factory()->create(['provider' => EmailProviderType::Fake, 'is_default' => true]);
        $draft = CreateEmailTemplateOverrideAction::run('auth.welcome');
        $draft->update(['subject' => 'Welcome {{ nmae }}']);

        Livewire::test(EditEmailTemplateVariant::class, ['record' => $draft->getRouteKey()])
            ->callAction('send_draft_test', ['email' => 'tester@example.test'])
            ->assertNotified((string) __('capell-email-studio::templates.messages.test_failed'));

        $this->assertSame(0, EmailMessage::query()->count());
    }

    /** @return array<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), AdminPanelProvider::class];
    }
}
