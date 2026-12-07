<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Models\Site;
use Capell\EmailStudio\Filament\Resources\EmailTemplates\EmailTemplateResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplates\Pages\ListEmailTemplates;
use Capell\EmailStudio\Models\EmailTemplateRegistration;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class EmailTemplateRegistrationSiteScopeTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    private Site $ownSite;

    private EmailTemplateRegistration $own;

    private EmailTemplateRegistration $other;

    private EmailTemplateRegistration $global;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ownSite = Site::factory()->create();
        $this->own = $this->registrationFor($this->ownSite, 'own');
        $this->other = $this->registrationFor(Site::factory()->create(), 'other');
        $this->global = EmailTemplateRegistration::factory()->create([
            'template_key' => 'scope.global',
            'name' => 'Global template',
            'site_id' => null,
            'site_scope_key' => 'global',
        ]);
    }

    #[Test]
    public function a_site_scoped_admin_lists_only_their_own_sites_templates(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        Livewire::test(ListEmailTemplates::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$this->own])
            ->assertCanNotSeeTableRecords([$this->other, $this->global]);
    }

    #[Test]
    public function a_global_admin_still_lists_every_template(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ListEmailTemplates::class)
            ->assertCanSeeTableRecords([$this->own, $this->other, $this->global]);
    }

    #[Test]
    public function a_site_scoped_admin_cannot_open_or_customise_a_global_template(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        $this->assertTrue(EmailTemplateResource::canView($this->own));
        $this->assertFalse(EmailTemplateResource::canView($this->global));
        $this->assertFalse(EmailTemplateResource::canView($this->other));
        $this->assertFalse(Gate::allows('view', $this->global));

        // The list scope is the second barrier: the table cannot even resolve the global row for this admin.
        $this->expectException(ActionNotResolvableException::class);
        Livewire::test(ListEmailTemplates::class)
            ->callAction(TestAction::make('send_test')->table($this->global), ['email' => 'tester@example.test']);
    }

    #[Test]
    public function a_global_admin_can_still_open_a_global_template(): void
    {
        $this->actingAsAdmin();

        $this->assertTrue(EmailTemplateResource::canView($this->global));
        $this->assertTrue(EmailTemplateResource::canView($this->other));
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

    private function registrationFor(Site $site, string $name): EmailTemplateRegistration
    {
        return EmailTemplateRegistration::factory()->create([
            'template_key' => 'scope.' . $name,
            'name' => ucfirst($name) . ' template',
            'site_id' => $site->id,
            'site_scope_key' => 'site:' . $site->id,
        ]);
    }

    private function actingAsSiteAdmin(Site $site): void
    {
        config()->set('permission.teams', true);
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->teams = true;

        $user = $this->createUser();
        $registrar->setPermissionsTeamId($site->id);
        Role::findOrCreate('email_template_admin', 'web');
        $user->assignRoleForSite($site, 'email_template_admin');

        foreach (['ViewAny', 'View'] as $ability) {
            $user->givePermissionTo(Permission::findOrCreate($ability . ':EmailTemplateRegistration', 'web'));
        }

        $registrar->forgetCachedPermissions();
        $this->actingAs($user);
    }
}
