<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Models\Site;
use Capell\EmailStudio\Actions\RemoveEmailProfileWebhookCredentialAction;
use Capell\EmailStudio\Actions\RotateEmailProfileWebhookEndpointAction;
use Capell\EmailStudio\Actions\SaveEmailProfileAction;
use Capell\EmailStudio\Data\EmailProfileData;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\EmailProfileResource;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages\CreateEmailProfile;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages\EditEmailProfile;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages\ListEmailProfiles;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Policies\EmailProfilePolicy;
use Capell\EmailStudio\Tests\EmailStudioTestCase;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

final class EmailProfileSiteScopeTest extends EmailStudioTestCase
{
    use CreatesAdminUser;

    private Site $ownSite;

    private Site $otherSite;

    private EmailProfile $own;

    private EmailProfile $other;

    private EmailProfile $global;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->ownSite = Site::factory()->create();
        $this->otherSite = Site::factory()->create();
        $this->own = $this->profileFor($this->ownSite, 'Own');
        $this->other = $this->profileFor($this->otherSite, 'Other');
        $this->global = EmailProfile::factory()->create([
            'name' => 'Global',
            'site_scope_key' => 'global',
            'is_default' => true,
            'provider' => EmailProviderType::Smtp,
            'provider_settings' => ['webhook_secret' => 'global-secret'],
        ]);
    }

    #[Test]
    public function a_site_scoped_admin_sees_only_their_own_sites_profiles(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        Livewire::test(ListEmailProfiles::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$this->own])
            ->assertCanNotSeeTableRecords([$this->other, $this->global]);
    }

    #[Test]
    public function a_site_scoped_admin_cannot_open_another_sites_or_the_global_profile(): void
    {
        $user = $this->actingAsSiteAdmin($this->ownSite);

        foreach ([$this->other, $this->global] as $profile) {
            $this->assertFalse(EmailProfileResource::canEdit($profile));
            $this->assertFalse((new EmailProfilePolicy)->update($user, $profile));

            Livewire::test(EditEmailProfile::class, ['record' => $profile->getRouteKey()])->__call('assertStatus', [404]);
        }

        $this->assertTrue(EmailProfileResource::canEdit($this->own));
    }

    #[Test]
    public function a_site_scoped_admin_cannot_save_rotate_or_clear_a_credential_outside_their_site(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);
        $before = [$this->other->webhook_endpoint_token_hash, $this->global->webhook_endpoint_token_hash];

        foreach ([$this->other, $this->global] as $profile) {
            $this->assertRefused(fn () => RotateEmailProfileWebhookEndpointAction::run($profile), AuthorizationException::class);
            $this->assertRefused(fn () => RemoveEmailProfileWebhookCredentialAction::run($profile, 'webhook_secret'), AuthorizationException::class);
            $this->assertRefused(fn () => SaveEmailProfileAction::run($profile, $this->data(siteId: $this->ownSite->id)), AuthorizationException::class);
        }

        $this->assertSame($before, [$this->other->refresh()->webhook_endpoint_token_hash, $this->global->refresh()->webhook_endpoint_token_hash]);
        $settings = (array) $this->global->getAttribute('provider_settings');
        $this->assertSame('global-secret', $settings['webhook_secret'] ?? null);
    }

    #[Test]
    public function a_site_scoped_admin_cannot_create_a_global_or_another_sites_profile(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        $this->assertRefused(fn () => SaveEmailProfileAction::run(null, $this->data(siteId: null)), AuthorizationException::class);
        $this->assertRefused(fn () => SaveEmailProfileAction::run(null, $this->data(siteId: $this->otherSite->id)), AuthorizationException::class);

        Livewire::test(CreateEmailProfile::class)
            ->fillForm($this->formState(['site_id' => null]))
            ->call('create')
            ->assertHasFormErrors(['site_id' => 'required']);

        Livewire::test(CreateEmailProfile::class)
            ->fillForm($this->formState(['site_id' => $this->otherSite->id]))
            ->call('create')
            ->assertHasFormErrors(['site_id']);

        $this->assertSame(3, EmailProfile::query()->count());
    }

    #[Test]
    public function a_site_scoped_admin_creates_a_profile_in_their_own_site_only(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        Livewire::test(CreateEmailProfile::class)
            ->fillForm($this->formState(['site_id' => $this->ownSite->id, 'is_default' => true]))
            ->call('create')
            ->assertHasNoFormErrors();

        $created = EmailProfile::query()->where('name', 'New profile')->firstOrFail();
        $this->assertSame($this->ownSite->id, $created->site_id);
        $this->assertSame('site:' . $this->ownSite->id, $created->site_scope_key);
        $this->assertFalse($this->own->refresh()->is_default);
        $this->assertTrue($this->global->refresh()->is_default);
        $this->assertTrue($this->other->refresh()->is_default);
    }

    #[Test]
    public function a_global_admin_can_still_manage_every_profile(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ListEmailProfiles::class)
            ->assertCanSeeTableRecords([$this->own, $this->other, $this->global]);

        foreach ([$this->own, $this->other, $this->global] as $profile) {
            $this->assertTrue(EmailProfileResource::canEdit($profile));
            $endpoint = RotateEmailProfileWebhookEndpointAction::run($profile);
            $this->assertSame(hash('sha256', $endpoint->token), $profile->refresh()->webhook_endpoint_token_hash);
        }

        Livewire::test(CreateEmailProfile::class)
            ->fillForm($this->formState(['site_id' => null]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('global', EmailProfile::query()->where('name', 'New profile')->firstOrFail()->site_scope_key);
    }

    #[Test]
    public function a_site_scoped_admin_cannot_move_their_profile_to_another_site_from_the_edit_page(): void
    {
        $this->actingAsSiteAdmin($this->ownSite);

        Livewire::test(EditEmailProfile::class, ['record' => $this->own->getRouteKey()])
            ->fillForm(['site_id' => $this->otherSite->id])
            ->call('save')
            ->assertHasFormErrors(['site_id']);

        $this->own->refresh();
        $this->assertSame($this->ownSite->id, $this->own->site_id);
        $this->assertSame('site:' . $this->ownSite->id, $this->own->site_scope_key);
    }

    #[Test]
    public function the_profile_list_shows_each_profiles_site_name_or_all_sites(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ListEmailProfiles::class)
            ->assertTableColumnStateSet('site.name', $this->ownSite->name, $this->own)
            ->assertTableColumnStateSet('site.name', $this->otherSite->name, $this->other)
            ->assertTableColumnStateSet('site.name', null, $this->global)
            ->assertSeeText('All sites (global)');
    }

    #[Test]
    public function it_removes_one_stored_credential_after_confirmation(): void
    {
        $this->actingAsAdmin();

        Livewire::test(EditEmailProfile::class, ['record' => $this->global->getRouteKey()])
            ->callAction(
                TestAction::make('remove_webhook_secret')->schemaComponent('secrets.webhook_secret', schema: 'form'),
            )
            ->assertNotified('Credential removed');

        $this->assertArrayNotHasKey('webhook_secret', (array) $this->global->refresh()->getAttribute('provider_settings'));
    }

    #[Test]
    public function it_rejects_a_resend_secret_without_the_whsec_prefix(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateEmailProfile::class)
            ->fillForm($this->formState(['provider' => EmailProviderType::Resend->value, 'secrets' => ['webhook_secret' => 'not-prefixed']]))
            ->call('create')
            ->assertHasFormErrors(['secrets.webhook_secret']);

        Livewire::test(CreateEmailProfile::class)
            ->fillForm($this->formState(['provider' => EmailProviderType::Resend->value, 'secrets' => ['webhook_secret' => 'whsec_abc123']]))
            ->call('create')
            ->assertHasNoFormErrors();
    }

    #[Test]
    public function it_shows_a_rotated_url_once_in_a_modal(): void
    {
        $this->actingAsAdmin();

        $page = Livewire::test(EditEmailProfile::class, ['record' => $this->global->getRouteKey()])
            ->callAction('rotate_endpoint')
            ->assertActionMounted('showEndpoint');

        $instance = $page->instance();
        $this->assertInstanceOf(EditEmailProfile::class, $instance);
        $content = $instance->getMountedAction()?->getModalContent();
        $this->assertNotNull($content);
        $html = $content instanceof Htmlable ? $content->toHtml() : $content->render();
        $this->assertStringContainsString('/provider-events/', $html);
        $this->assertStringContainsString('Copy URL', $html);
    }

    #[Test]
    public function it_writes_no_activity_for_profile_changes(): void
    {
        $this->actingAsAdmin();

        $this->assertEmpty(array_filter(class_uses_recursive(EmailProfile::class), static fn (string $trait): bool => str_ends_with($trait, 'LogsActivity')));

        SaveEmailProfileAction::run($this->global, $this->data(siteId: null, secret: 'activity-probe-secret'));

        $logged = DB::table('activity_log')->get()->toJson();
        $this->assertStringNotContainsString('activity-probe-secret', $logged);
        $this->assertStringNotContainsString('provider_settings', $logged);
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

    /**
     * @param  class-string<Throwable>  $exception
     */
    private function assertRefused(callable $callback, string $exception): void
    {
        try {
            $callback();
        } catch (Throwable $throwable) {
            $this->assertInstanceOf($exception, $throwable);

            return;
        }

        $this->fail('Expected ' . $exception);
    }

    private function profileFor(Site $site, string $name): EmailProfile
    {
        return EmailProfile::factory()->create([
            'name' => $name,
            'site_id' => $site->id,
            'site_scope_key' => 'site:' . $site->id,
            'is_default' => true,
            'provider' => EmailProviderType::Smtp,
            'provider_settings' => ['webhook_secret' => $name . '-secret'],
        ]);
    }

    private function data(?int $siteId, ?string $secret = null): EmailProfileData
    {
        return new EmailProfileData(
            name: 'Changed',
            siteId: $siteId,
            provider: EmailProviderType::Smtp,
            fromEmail: 'from@example.test',
            fromName: null,
            replyToEmail: null,
            replyToName: null,
            isDefault: false,
            trackOpens: true,
            trackClicks: true,
            secrets: $secret === null ? [] : ['webhook_secret' => $secret],
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function formState(array $overrides): array
    {
        return [...[
            'name' => 'New profile',
            'provider' => EmailProviderType::Smtp->value,
            'from_email' => 'new@example.test',
            'site_id' => null,
        ], ...$overrides];
    }

    private function actingAsSiteAdmin(Site $site): User
    {
        config()->set('permission.teams', true);
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->teams = true;
        $user = $this->createUser();
        $registrar->setPermissionsTeamId($site->id);
        Role::findOrCreate('email_profile_admin', 'web');
        $user->assignRoleForSite($site, 'email_profile_admin');

        foreach (['ViewAny', 'View', 'Create', 'Update'] as $ability) {
            $user->givePermissionTo(Permission::findOrCreate($ability . ':EmailProfile', 'web'));
        }

        $registrar->forgetCachedPermissions();
        $this->actingAs($user);

        return $user;
    }
}
