<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailProfiles;

use BackedEnum;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\EmailStudio\Actions\RemoveEmailProfileWebhookCredentialAction;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Filament\Clusters\EmailStudioCluster;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages\CreateEmailProfile;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages\EditEmailProfile;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages\ListEmailProfiles;
use Capell\EmailStudio\Models\EmailProfile;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;

final class EmailProfileResource extends Resource
{
    protected static ?string $cluster = EmailStudioCluster::class;

    protected static ?string $slug = 'profiles';

    protected static ?string $model = EmailProfile::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static ?int $navigationSort = 43;

    protected static ?string $recordTitleAttribute = 'name';

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('capell-email-studio::profiles.sections.delivery'))
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label(__('capell-email-studio::profiles.fields.name'))
                        ->required()
                        ->maxLength(255),
                    Select::make('provider')
                        ->label(__('capell-email-studio::profiles.fields.provider'))
                        ->options(EmailProviderType::class)
                        ->required()
                        ->live(),
                    Select::make('site_id')
                        ->label(__('capell-email-studio::profiles.fields.site'))
                        ->helperText(__('capell-email-studio::profiles.helpers.site'))
                        ->options(fn (): array => self::siteOptions())
                        ->placeholder(__('capell-email-studio::profiles.fields.global_site'))
                        ->selectablePlaceholder(fn (): bool => self::actorIsGlobal())
                        ->required(fn (): bool => ! self::actorIsGlobal())
                        ->searchable(),
                    Toggle::make('is_default')
                        ->label(__('capell-email-studio::profiles.fields.is_default'))
                        ->helperText(__('capell-email-studio::profiles.helpers.default')),
                    Toggle::make('track_opens')
                        ->label(__('capell-email-studio::profiles.fields.track_opens'))
                        ->default(true),
                    Toggle::make('track_clicks')
                        ->label(__('capell-email-studio::profiles.fields.track_clicks'))
                        ->default(true),
                    TextInput::make('settings.mailer')
                        ->label(__('capell-email-studio::profiles.fields.mailer'))
                        ->helperText(__('capell-email-studio::profiles.helpers.mailer'))
                        ->maxLength(255)
                        ->visible(fn (Get $get): bool => self::providerUses($get, 'mailer', false)),
                ]),
            Section::make(__('capell-email-studio::profiles.sections.identity'))
                ->columns(2)
                ->schema([
                    TextInput::make('from_email')
                        ->label(__('capell-email-studio::profiles.fields.from_email'))
                        ->email()
                        ->required()
                        ->maxLength(255),
                    TextInput::make('from_name')
                        ->label(__('capell-email-studio::profiles.fields.from_name'))
                        ->maxLength(255),
                    TextInput::make('reply_to_email')
                        ->label(__('capell-email-studio::profiles.fields.reply_to_email'))
                        ->email()
                        ->maxLength(255),
                    TextInput::make('reply_to_name')
                        ->label(__('capell-email-studio::profiles.fields.reply_to_name'))
                        ->maxLength(255),
                ]),
            Section::make(__('capell-email-studio::profiles.sections.webhooks'))
                ->description(__('capell-email-studio::profiles.webhooks_description'))
                ->columns(2)
                ->visible(fn (Get $get): bool => self::providerHasWebhookSettings($get))
                ->schema([
                    TextInput::make('settings.sns_topic_arn')
                        ->label(__('capell-email-studio::profiles.fields.sns_topic_arn'))
                        ->helperText(__('capell-email-studio::profiles.helpers.sns_topic_arn'))
                        ->maxLength(2048)
                        ->visible(fn (Get $get): bool => self::providerUses($get, 'sns_topic_arn', false)),
                    ...array_map(
                        static fn (string $key): TextInput => self::secretField($key),
                        ['webhook_username', 'webhook_password', 'webhook_signing_key', 'webhook_secret'],
                    ),
                ]),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('capell-email-studio::profiles.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('provider')
                    ->label(__('capell-email-studio::profiles.fields.provider'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('site.name')
                    ->label(__('capell-email-studio::profiles.fields.site'))
                    ->placeholder(__('capell-email-studio::profiles.fields.global_site'))
                    ->sortable(),
                IconColumn::make('is_default')
                    ->label(__('capell-email-studio::profiles.fields.is_default'))
                    ->boolean(),
                TextColumn::make('webhook_ready')
                    ->label(__('capell-email-studio::profiles.fields.webhook_ready'))
                    ->badge()
                    ->state(fn (EmailProfile $record): string => self::webhookState($record))
                    ->formatStateUsing(fn (string $state): string => (string) __('capell-email-studio::profiles.states.' . $state))
                    ->color(fn (string $state): string => $state === 'ready' ? 'success' : ($state === 'unsupported' ? 'gray' : 'warning')),
                TextColumn::make('updated_at')
                    ->label(__('capell-email-studio::profiles.fields.updated_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function webhookState(EmailProfile $profile): string
    {
        if ($profile->provider === EmailProviderType::Fake) {
            return 'unsupported';
        }

        if (! $profile->hasWebhookEndpoint()) {
            return 'needs_endpoint';
        }

        return $profile->hasWebhookCredentials() ? 'ready' : 'needs_secret';
    }

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return SiteScope::applyForCurrentActor(parent::getEloquentQuery(), denyWhenMissingActor: true);
    }

    #[Override]
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-email-studio::profiles.navigation.profiles');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return (string) __('capell-email-studio::profiles.resources.profiles');
    }

    #[Override]
    public static function getModelLabel(): string
    {
        return (string) __('capell-email-studio::profiles.resources.profile');
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::isPackageInstalled(EmailStudioServiceProvider::$packageName);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListEmailProfiles::route('/'),
            'create' => CreateEmailProfile::route('/create'),
            'edit' => EditEmailProfile::route('/{record}/edit'),
        ];
    }

    private static function secretField(string $key): TextInput
    {
        return TextInput::make('secrets.' . $key)
            ->label(__('capell-email-studio::profiles.fields.' . $key))
            ->password()
            ->autocomplete('new-password')
            ->maxLength(1024)
            ->rules(fn (Get $get): array => $key === 'webhook_secret' && self::selectedProvider($get) === EmailProviderType::Resend
                ? ['starts_with:whsec_']
                : [])
            ->validationMessages(['starts_with' => (string) __('capell-email-studio::profiles.messages.resend_secret_prefix')])
            ->suffixAction(self::removeCredentialAction($key))
            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null || $state === '' ? null : $state)
            ->helperText(function (?EmailProfile $record, Get $get) use ($key): string {
                $stored = $record?->provider_settings;
                // Changing the provider discards the stored credential, so it only counts while the provider is unchanged.
                $isSet = $record instanceof EmailProfile
                    && self::selectedProvider($get) === $record->provider
                    && is_array($stored)
                    && is_string($stored[$key] ?? null)
                    && $stored[$key] !== '';

                return (string) ($isSet ? __('capell-email-studio::profiles.helpers.secret_saved') : __('capell-email-studio::profiles.helpers.secret_not_set'));
            })
            ->visible(fn (Get $get): bool => self::providerUses($get, $key, true));
    }

    private static function removeCredentialAction(string $key): Action
    {
        return Action::make('remove_' . $key)
            ->label(__('capell-email-studio::profiles.actions.remove_credential'))
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('capell-email-studio::profiles.actions.remove_credential'))
            ->modalDescription(__('capell-email-studio::profiles.actions.remove_credential_description'))
            ->visible(fn (mixed $livewire): bool => ($record = self::recordOf($livewire)) instanceof EmailProfile
                && self::canEdit($record)
                && is_array($record->provider_settings)
                && is_string($record->provider_settings[$key] ?? null)
                && $record->provider_settings[$key] !== '')
            ->action(function (mixed $livewire) use ($key): void {
                $record = self::recordOf($livewire);

                if (! $record instanceof EmailProfile) {
                    return;
                }

                RemoveEmailProfileWebhookCredentialAction::run($record, $key);

                Notification::make('email-profile-credential-removed')
                    ->title(__('capell-email-studio::profiles.messages.credential_removed'))
                    ->icon('heroicon-o-check-circle')
                    ->iconColor('success')
                    ->send();
            });
    }

    private static function recordOf(mixed $livewire): ?EmailProfile
    {
        $record = is_object($livewire) && method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

        return $record instanceof EmailProfile ? $record : null;
    }

    /**
     * @return array<int, string>
     */
    private static function siteOptions(): array
    {
        return SiteAccess::current()->query(Site::class)->ordered()->get()
            ->mapWithKeys(static fn (Site $site): array => [$site->id => (string) $site->name])
            ->all();
    }

    private static function actorIsGlobal(): bool
    {
        $actor = auth()->user();

        return $actor !== null && SiteAccess::forActor($actor)->isGlobal();
    }

    private static function providerHasWebhookSettings(Get $get): bool
    {
        $provider = self::selectedProvider($get);

        return $provider instanceof EmailProviderType
            && ($provider->webhookSecretKeys() !== [] || in_array('sns_topic_arn', $provider->plainSettingKeys(), true));
    }

    private static function providerUses(Get $get, string $key, bool $secret): bool
    {
        $provider = self::selectedProvider($get);

        if (! $provider instanceof EmailProviderType) {
            return false;
        }

        return in_array($key, $secret ? $provider->webhookSecretKeys() : $provider->plainSettingKeys(), true);
    }

    private static function selectedProvider(Get $get): ?EmailProviderType
    {
        $provider = $get('provider');

        return match (true) {
            $provider instanceof EmailProviderType => $provider,
            is_string($provider) => EmailProviderType::tryFrom($provider),
            default => null,
        };
    }
}
