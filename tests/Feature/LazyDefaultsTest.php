<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\EmailStudio\Actions\RenderEmailTemplateDefinitionAction;
use Capell\EmailStudio\Data\EmailContextData;
use Capell\EmailStudio\Data\EmailTemplateDefinitionData;
use Capell\EmailStudio\Filament\Resources\EmailTemplates\Pages\ListEmailTemplates;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\ListEmailTemplateThemes;
use Capell\EmailStudio\Models\EmailTemplateRegistration;
use Capell\EmailStudio\Models\EmailTemplateTheme;
use Capell\EmailStudio\Support\EmailTemplateRegistry;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Foundation\Application;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\Test;

/**
 * The provider no longer queries at boot, so the default theme and the template registrations are
 * created by the first screen or render that needs them.
 */
final class LazyDefaultsTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    #[Test]
    public function the_default_theme_is_created_by_the_first_render(): void
    {
        $this->assertSame(0, EmailTemplateTheme::query()->count());

        $definition = resolve(EmailTemplateRegistry::class)->findDefinition('auth.verify-email');
        $this->assertInstanceOf(EmailTemplateDefinitionData::class, $definition);

        RenderEmailTemplateDefinitionAction::run($definition, new EmailContextData(variables: [
            'name' => 'Ben',
            'email' => 'ben@example.com',
            'action_url' => 'https://example.com/verify',
            'expires_minutes' => 60,
        ]));

        $this->assertTrue(EmailTemplateTheme::query()->where('site_scope_key', 'global')->where('key', 'default')->where('is_default', true)->exists());
    }

    #[Test]
    public function the_template_list_persists_the_registered_templates(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(0, EmailTemplateRegistration::query()->count());

        Livewire::test(ListEmailTemplates::class)->assertSuccessful();

        $this->assertTrue(EmailTemplateRegistration::query()->where('template_key', 'auth.verify-email')->exists());
    }

    #[Test]
    public function the_theme_list_creates_the_default_theme(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ListEmailTemplateThemes::class)->assertSuccessful();

        $this->assertTrue(EmailTemplateTheme::query()->where('site_scope_key', 'global')->where('key', 'default')->exists());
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
