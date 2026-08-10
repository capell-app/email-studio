<?php

declare(strict_types=1);

use BezhanSalleh\FilamentShield\FilamentShieldServiceProvider;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailTemplateRegistration;
use Capell\EmailStudio\Models\EmailTemplateTheme;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Policies\AbstractEmailStudioResourcePolicy;
use Capell\EmailStudio\Policies\EmailMessagePolicy;
use Capell\EmailStudio\Policies\EmailTemplateRegistrationPolicy;
use Capell\EmailStudio\Policies\EmailTemplateThemePolicy;
use Capell\EmailStudio\Policies\EmailTemplateVariantPolicy;
use Capell\EmailStudio\Policies\SentEmailPolicy;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;

beforeEach(function (): void {
    app()->register(FilamentShieldServiceProvider::class);

    Config::set('filament-shield.permissions.separator', ':');
    Config::set('filament-shield.permissions.case', 'pascal');
});

it('denies email studio resources to ordinary panel users without permissions', function (): void {
    $user = emailStudioPolicyActor();

    expect((new EmailTemplateRegistrationPolicy)->viewAny($user))->toBeFalse()
        ->and((new EmailTemplateVariantPolicy)->viewAny($user))->toBeFalse()
        ->and((new EmailTemplateThemePolicy)->viewAny($user))->toBeFalse()
        ->and((new EmailMessagePolicy)->viewAny($user))->toBeFalse()
        ->and((new SentEmailPolicy)->viewAny($user))->toBeFalse();
});

it('allows email studio resource access with matching shield permissions', function (): void {
    $user = emailStudioPolicyActor([
        emailStudioPolicyPermission('view_any', 'EmailTemplateRegistration'),
        emailStudioPolicyPermission('view_any', 'EmailTemplateVariant'),
        emailStudioPolicyPermission('update', 'EmailTemplateVariant'),
        emailStudioPolicyPermission('view_any', 'EmailTemplateTheme'),
        emailStudioPolicyPermission('view_any', 'EmailMessage'),
        emailStudioPolicyPermission('create', 'EmailTemplateTheme'),
        emailStudioPolicyPermission('view_any', 'SentEmail'),
    ]);
    $variant = new EmailTemplateVariant(['site_id' => 10]);
    $themePolicy = new EmailTemplateThemePolicy;
    $variantPolicy = new EmailTemplateVariantPolicy;

    expect((new EmailTemplateRegistrationPolicy)->viewAny($user))->toBeTrue()
        ->and($variantPolicy->viewAny($user))->toBeTrue()
        ->and($variantPolicy->update($user, $variant))->toBeTrue()
        ->and($themePolicy->viewAny($user))->toBeTrue()
        ->and($themePolicy->create($user))->toBeTrue()
        ->and((new EmailMessagePolicy)->viewAny($user))->toBeTrue()
        ->and((new SentEmailPolicy)->viewAny($user))->toBeTrue();
});

it('blocks email studio record access outside assigned sites', function (): void {
    $user = emailStudioPolicyActor([
        emailStudioPolicyPermission('view_any', 'EmailTemplateVariant'),
        emailStudioPolicyPermission('update', 'EmailTemplateVariant'),
        emailStudioPolicyPermission('delete', 'EmailTemplateVariant'),
    ], assignedSiteIds: collect([10]));
    $record = new EmailTemplateVariant(['site_id' => 20]);
    $policy = new EmailTemplateVariantPolicy;

    expect($policy->view($user, $record))->toBeFalse()
        ->and($policy->update($user, $record))->toBeFalse()
        ->and($policy->delete($user, $record))->toBeFalse();
});

it('allows global actors to administer email studio records', function (): void {
    $user = emailStudioPolicyActor(roles: ['super_admin'], assignedSiteIds: collect());
    $record = new EmailTemplateTheme(['site_id' => 20]);
    $policy = new EmailTemplateThemePolicy;

    expect($policy->viewAny($user))->toBeTrue()
        ->and($policy->view($user, $record))->toBeTrue()
        ->and($policy->create($user))->toBeTrue()
        ->and($policy->update($user, $record))->toBeTrue()
        ->and($policy->delete($user, $record))->toBeTrue();
});

it('registers policies for email studio Filament resource models', function (): void {
    expect(Gate::getPolicyFor(EmailTemplateRegistration::class))->toBeInstanceOf(EmailTemplateRegistrationPolicy::class)
        ->and(Gate::getPolicyFor(EmailTemplateVariant::class))->toBeInstanceOf(EmailTemplateVariantPolicy::class)
        ->and(Gate::getPolicyFor(EmailTemplateTheme::class))->toBeInstanceOf(EmailTemplateThemePolicy::class)
        ->and(Gate::getPolicyFor(EmailMessage::class))->toBeInstanceOf(EmailMessagePolicy::class)
        ->and(Gate::getPolicyFor(SentEmail::class))->toBeInstanceOf(SentEmailPolicy::class);
});

/**
 * @param  list<string>  $permissions
 * @param  list<string>  $roles
 * @param  SupportCollection<int, int>|null  $assignedSiteIds
 */
function emailStudioPolicyActor(array $permissions = [], array $roles = [], ?SupportCollection $assignedSiteIds = null): User
{
    $user = new class extends User
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;

        /** @var list<string> */
        public array $permissions = [];

        /** @var list<string> */
        public array $roles = [];

        /** @var SupportCollection<int, int> */
        public SupportCollection $assignedSiteIds;

        public function checkPermissionTo(string $permission): bool
        {
            return in_array($permission, $this->permissions, true);
        }

        public function hasRole(string $role): bool
        {
            return in_array($role, $this->roles, true);
        }

        /** @return SupportCollection<int, int> */
        public function getAssignedSiteIds(): SupportCollection
        {
            return $this->assignedSiteIds;
        }
    };

    $user->permissions = $permissions;
    $user->roles = $roles;
    $user->assignedSiteIds = $assignedSiteIds ?? collect([10]);

    return $user;
}

function emailStudioPolicyPermission(string $ability, string $subject): string
{
    return (new class($ability, $subject) extends AbstractEmailStudioResourcePolicy
    {
        public function __construct(
            private readonly string $ability,
            private readonly string $policySubject,
        ) {}

        public function permissionName(): string
        {
            return self::permission($this->ability, $this->policySubject);
        }

        protected static function subject(): string
        {
            return 'SentEmail';
        }
    })->permissionName();
}
