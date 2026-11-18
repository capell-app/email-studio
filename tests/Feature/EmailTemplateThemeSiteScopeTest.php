<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Models\Site;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\EmailTemplateThemeResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\CreateEmailTemplateTheme;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\EditEmailTemplateTheme;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\ListEmailTemplateThemes;
use Capell\EmailStudio\Models\EmailTemplateTheme;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Application;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class EmailTemplateThemeSiteScopeTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    private Site $ownSite;

    private Site $otherSite;

    private EmailTemplateTheme $own;

    private EmailTemplateTheme $other;

    private EmailTemplateTheme $global;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ownSite = Site::factory()->create();
        $this->otherSite = Site::factory()->create();
        $this->own = $this->themeFor($this->ownSite, 'Own');
        $this->other = $this->themeFor($this->otherSite, 'Other');
        $this->global = EmailTemplateTheme::factory()->create([
            'name' => 'Global',
            'key' => 'global-theme',
            'site_id' => null,
            'site_scope_key' => 'global',
        ]);
    }

    #[Test]
    public function a_site_scoped_admin_sees_only_their_own_sites_themes(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        Livewire::test(ListEmailTemplateThemes::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$this->own])
            ->assertCanNotSeeTableRecords([$this->other, $this->global]);
    }

    #[Test]
    public function a_site_scoped_admin_cannot_open_another_sites_or_the_global_theme(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        foreach ([$this->other, $this->global] as $theme) {
            $this->assertFalse(EmailTemplateThemeResource::canEdit($theme));

            Livewire::test(EditEmailTemplateTheme::class, ['record' => $theme->getRouteKey()])->__call('assertStatus', [404]);
        }

        $this->assertTrue(EmailTemplateThemeResource::canEdit($this->own));
    }

    #[Test]
    public function a_site_scoped_admin_is_offered_only_their_permitted_sites(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        $page = Livewire::test(CreateEmailTemplateTheme::class)->instance();
        $this->assertInstanceOf(CreateEmailTemplateTheme::class, $page);
        $field = $page->getSchema('form')?->getComponent('site_id');
        $this->assertInstanceOf(Select::class, $field);
        $options = $field->getOptions();

        $this->assertSame([$this->ownSite->id => (string) $this->ownSite->name], $options);
    }

    #[Test]
    public function a_site_scoped_admin_cannot_create_a_global_or_another_sites_theme(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        Livewire::test(CreateEmailTemplateTheme::class)
            ->fillForm(['key' => 'new', 'name' => 'New', 'site_id' => null])
            ->call('create')
            ->assertHasFormErrors(['site_id' => 'required']);

        Livewire::test(CreateEmailTemplateTheme::class)
            ->fillForm(['key' => 'new', 'name' => 'New', 'site_id' => $this->otherSite->id])
            ->call('create')
            ->assertHasFormErrors(['site_id']);

        $this->assertSame(3, EmailTemplateTheme::query()->count());
    }

    #[Test]
    public function a_site_scoped_admin_creates_a_theme_in_their_own_site_with_a_matching_scope_key(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        Livewire::test(CreateEmailTemplateTheme::class)
            ->fillForm(['key' => 'new', 'name' => 'New', 'site_id' => $this->ownSite->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = EmailTemplateTheme::query()->where('key', 'new')->firstOrFail();
        $this->assertSame($this->ownSite->id, $created->site_id);
        $this->assertSame('site:' . $this->ownSite->id, $created->site_scope_key);
    }

    #[Test]
    public function a_global_admin_can_still_manage_every_theme(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ListEmailTemplateThemes::class)
            ->assertCanSeeTableRecords([$this->own, $this->other, $this->global]);

        Livewire::test(CreateEmailTemplateTheme::class)
            ->fillForm(['key' => 'new', 'name' => 'New', 'site_id' => null])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('global', EmailTemplateTheme::query()->where('key', 'new')->firstOrFail()->site_scope_key);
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

    private function themeFor(Site $site, string $name): EmailTemplateTheme
    {
        return EmailTemplateTheme::factory()->create([
            'name' => $name,
            'key' => mb_strtolower($name) . '-theme',
            'site_id' => $site->id,
            'site_scope_key' => 'site:' . $site->id,
        ]);
    }

    private function actingAsSiteAdmin(Site $site): User
    {
        config()->set('permission.teams', true);
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->teams = true;

        $user = $this->createUser();
        $registrar->setPermissionsTeamId($site->id);
        Role::findOrCreate('email_theme_admin', 'web');
        $user->assignRoleForSite($site, 'email_theme_admin');

        foreach (['ViewAny', 'View', 'Create', 'Update'] as $ability) {
            $user->givePermissionTo(Permission::findOrCreate($ability . ':EmailTemplateTheme', 'web'));
        }

        $registrar->forgetCachedPermissions();
        $this->actingAs($user);

        return $user;
    }
}
