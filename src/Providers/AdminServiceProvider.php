<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Providers;

use Capell\Admin\Data\AdminSurfaceContributionData;
use Capell\Admin\Data\Extensions\ExtensionManagementSurfaceData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Support\Notifications\AdminNotificationGroupRegistry;
use Capell\Admin\Support\Users\AccountWideRoles;
use Capell\Core\Support\Packages\RegistersInstalledRuntime;
use Capell\EmailStudio\Actions\AlertOwnerOfAccountEmailProblemAction;
use Capell\EmailStudio\Filament\Clusters\EmailStudioCluster;
use Capell\EmailStudio\Filament\Resources\EmailMessages\EmailMessageResource;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\EmailProfileResource;
use Capell\EmailStudio\Filament\Resources\EmailSuppressions\EmailSuppressionResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplates\EmailTemplateResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\EmailTemplateThemeResource;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\EmailTemplateVariantResource;
use Capell\EmailStudio\Filament\Resources\SentEmails\SentEmailResource;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Models\EmailTemplateRegistration;
use Capell\EmailStudio\Models\EmailTemplateTheme;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Policies\EmailMessagePolicy;
use Capell\EmailStudio\Policies\EmailProfilePolicy;
use Capell\EmailStudio\Policies\EmailSuppressionPolicy;
use Capell\EmailStudio\Policies\EmailTemplateRegistrationPolicy;
use Capell\EmailStudio\Policies\EmailTemplateThemePolicy;
use Capell\EmailStudio\Policies\EmailTemplateVariantPolicy;
use Capell\EmailStudio\Policies\SentEmailPolicy;
use Capell\EmailStudio\Settings\EmailStudioSettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Override;

class AdminServiceProvider extends ServiceProvider
{
    use RegistersInstalledRuntime;

    #[Override]
    public function register(): void
    {
        $this->registerInstalledRuntime('capell-app/email-studio', 'admin');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../../resources/lang', 'capell-email-studio');
    }

    protected function bootInstalledRuntime(): void
    {
        Gate::policy(EmailTemplateRegistration::class, EmailTemplateRegistrationPolicy::class);
        Gate::policy(EmailTemplateTheme::class, EmailTemplateThemePolicy::class);
        Gate::policy(EmailTemplateVariant::class, EmailTemplateVariantPolicy::class);
        Gate::policy(EmailMessage::class, EmailMessagePolicy::class);
        Gate::policy(EmailProfile::class, EmailProfilePolicy::class);
        Gate::policy(SentEmail::class, SentEmailPolicy::class);
        Gate::policy(EmailSuppression::class, EmailSuppressionPolicy::class);

        foreach ([
            EmailTemplateResource::class => 'template',
            EmailTemplateVariantResource::class => 'variant',
            EmailTemplateThemeResource::class => 'theme',
            EmailMessageResource::class => 'message',
            EmailProfileResource::class => 'profile',
            SentEmailResource::class => 'sent-email',
            EmailSuppressionResource::class => 'suppression',
        ] as $resource => $name) {
            CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::page(EmailStudioCluster::class));
            CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::resource(
                class: $resource,
                group: 'EmailStudio',
                name: $name,
                owner: EmailStudioServiceProvider::$packageName,
            ));
        }

        CapellAdmin::registerExtensionManagementSurface(ExtensionManagementSurfaceData::settings(
            packageName: EmailStudioServiceProvider::$packageName,
            label: 'capell-email-studio::settings.title',
            settingsGroup: EmailStudioSettings::group(),
            icon: 'heroicon-o-envelope',
        ));

        $this->callAfterResolving(AdminNotificationGroupRegistry::class, static function (AdminNotificationGroupRegistry $registry): void {
            $registry->register(
                key: AlertOwnerOfAccountEmailProblemAction::NOTIFICATION_GROUP,
                label: (string) __('capell-email-studio::account_emails.alert_group.label'),
                description: (string) __('capell-email-studio::account_emails.alert_group.description'),
                defaultRecipients: self::superAdministrators(...),
            );
        });
    }

    /** @return Collection<int, Model> */
    private static function superAdministrators(): Collection
    {
        $userModel = config('auth.providers.users.model');

        if (! is_string($userModel) || ! is_a($userModel, Model::class, true)) {
            return new Collection;
        }

        $role = config('capell.roles.super_admin', config('filament-shield.super_admin.name', 'super_admin'));
        $holders = AccountWideRoles::holdersQuery(new $userModel, [is_string($role) ? $role : 'super_admin']);

        return $holders instanceof Builder ? $userModel::query()->whereKey($holders->pluck('model_id')->all())->get() : new Collection;
    }
}
