<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Models\Site;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\CreateEmailTemplateTheme;
use Capell\EmailStudio\Models\EmailTemplateTheme;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\Test;

final class EmailThemeKeyTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    /** Red before: the database refused the second key and the page ended in an error. */
    #[Test]
    public function a_key_already_used_for_the_same_site_is_refused_at_the_field(): void
    {
        $this->actingAsAdmin();
        EmailTemplateTheme::factory()->create(['key' => 'brand']);
        $site = Site::factory()->create();

        Livewire::test(CreateEmailTemplateTheme::class)
            ->fillForm(['site_id' => null, 'key' => 'brand', 'name' => 'Second brand'])
            ->call('create')
            ->assertHasFormErrors(['key']);

        Livewire::test(CreateEmailTemplateTheme::class)
            ->fillForm(['site_id' => $site->id, 'key' => 'brand', 'name' => 'Site brand'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(2, EmailTemplateTheme::query()->where('key', 'brand')->count());
    }

    /** @return array<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), AdminPanelProvider::class];
    }
}
