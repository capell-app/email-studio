<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailTemplateThemes;

use BackedEnum;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\EmailStudio\Actions\AuthorizeEmailProfileSiteAction;
use Capell\EmailStudio\Actions\CaptureEmailTemplateThemeScreenshotAction;
use Capell\EmailStudio\Actions\CreateDefaultEmailTemplateThemeAction;
use Capell\EmailStudio\Contracts\CapturesEmailTemplateThemeScreenshots;
use Capell\EmailStudio\Filament\Clusters\EmailStudioCluster;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\CreateEmailTemplateTheme;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\EditEmailTemplateTheme;
use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages\ListEmailTemplateThemes;
use Capell\EmailStudio\Models\EmailTemplateTheme;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use Override;

final class EmailTemplateThemeResource extends Resource
{
    protected static ?string $cluster = EmailStudioCluster::class;

    protected static ?string $slug = 'template-themes';

    protected static ?string $model = EmailTemplateTheme::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?int $navigationSort = 44;

    protected static ?string $recordTitleAttribute = 'name';

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('site_id')
                ->label(__('capell-email-studio::templates.fields.site_scope'))
                ->helperText(__('capell-email-studio::templates.helpers.site_scope'))
                ->options(fn (): array => self::siteOptions())
                ->placeholder(__('capell-email-studio::templates.fields.global_site'))
                ->selectablePlaceholder(fn (): bool => self::actorIsGlobal())
                ->required(fn (): bool => ! self::actorIsGlobal())
                ->searchable(),
            TextInput::make('key')
                ->label(__('capell-email-studio::templates.fields.key'))
                ->required()
                ->unique(
                    ignoreRecord: true,
                    modifyRuleUsing: static fn (Unique $rule, Get $get): Unique => $rule->where(
                        'site_scope_key',
                        is_numeric($get('site_id')) ? 'site:' . (int) $get('site_id') : 'global',
                    ),
                )
                ->maxLength(255),
            TextInput::make('name')
                ->label(__('capell-email-studio::templates.fields.name'))
                ->required()
                ->maxLength(255),
            Toggle::make('is_default')
                ->label(__('capell-email-studio::templates.fields.default_theme'))
                ->disabled()
                ->dehydrated(false),
            TextInput::make('logo_url')
                ->label(__('capell-email-studio::templates.fields.logo_url'))
                ->url()
                ->maxLength(2048)
                ->columnSpanFull(),
            TextInput::make('logo_path')
                ->label(__('capell-email-studio::templates.fields.logo_path'))
                ->maxLength(2048)
                ->columnSpanFull(),
            TextInput::make('screenshot_path')
                ->label(__('capell-email-studio::templates.fields.screenshot_path'))
                ->disabled()
                ->dehydrated(false)
                ->maxLength(2048)
                ->columnSpanFull(),
            ColorPicker::make('colors.body_bg_color')
                ->label(__('capell-email-studio::templates.fields.body_bg_color')),
            ColorPicker::make('colors.content_bg_color')
                ->label(__('capell-email-studio::templates.fields.content_bg_color')),
            ColorPicker::make('colors.header_bg_color')
                ->label(__('capell-email-studio::templates.fields.header_bg_color')),
            ColorPicker::make('colors.body_color')
                ->label(__('capell-email-studio::templates.fields.body_color')),
            ColorPicker::make('colors.muted_color')
                ->label(__('capell-email-studio::templates.fields.muted_color')),
            ColorPicker::make('colors.border_color')
                ->label(__('capell-email-studio::templates.fields.border_color')),
            ColorPicker::make('colors.button_bg_color')
                ->label(__('capell-email-studio::templates.fields.button_bg_color')),
            ColorPicker::make('colors.button_color')
                ->label(__('capell-email-studio::templates.fields.button_color')),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('capell-email-studio::templates.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('key')
                    ->label(__('capell-email-studio::templates.fields.key'))
                    ->searchable()
                    ->copyable(),
                TextColumn::make('site_scope_key')
                    ->label(__('capell-email-studio::templates.fields.site_scope'))
                    ->sortable(),
                IconColumn::make('is_default')
                    ->label(__('capell-email-studio::templates.fields.default_theme'))
                    ->boolean(),
                TextColumn::make('screenshot_path')
                    ->label(__('capell-email-studio::templates.fields.screenshot_path'))
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('capell-email-studio::templates.fields.updated_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('make_default')
                    ->label(__('capell-email-studio::templates.actions.make_default'))
                    ->icon('heroicon-o-star')
                    ->visible(fn (EmailTemplateTheme $record): bool => ! $record->is_default && self::canEdit($record))
                    ->action(function (EmailTemplateTheme $record): void {
                        AuthorizeEmailProfileSiteAction::run($record->site_id);

                        CreateDefaultEmailTemplateThemeAction::run(
                            siteId: $record->site_id,
                            siteScopeKey: $record->site_scope_key,
                            key: $record->key,
                            name: $record->name,
                            colors: is_array($record->colors) ? $record->colors : [],
                        );

                        Notification::make('email-template-theme-defaulted')
                            ->title(__('capell-email-studio::templates.messages.theme_defaulted'))
                            ->icon('heroicon-o-check-circle')
                            ->iconColor('success')
                            ->send();
                    }),
                Action::make('capture_screenshot')
                    ->label(__('capell-email-studio::templates.actions.capture_screenshot'))
                    ->icon('heroicon-o-camera')
                    ->visible(fn (): bool => self::hasScreenshotAdapter())
                    ->action(function (EmailTemplateTheme $record): void {
                        AuthorizeEmailProfileSiteAction::run($record->site_id);

                        CaptureEmailTemplateThemeScreenshotAction::run($record);

                        Notification::make('email-template-theme-screenshot-captured')
                            ->title(__('capell-email-studio::templates.messages.theme_screenshot_captured'))
                            ->icon('heroicon-o-check-circle')
                            ->iconColor('success')
                            ->send();
                    }),
            ]);
    }

    /**
     * Rows follow the signed-in administrator's sites; a global theme is visible to global administrators only.
     */
    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return SiteScope::applyForCurrentActor(parent::getEloquentQuery(), denyWhenMissingActor: true);
    }

    /**
     * The scope key follows the chosen site. A global theme keeps a custom scope key set by an integration.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withSiteScope(array $data, ?EmailTemplateTheme $record = null): array
    {
        $siteId = is_numeric($data['site_id'] ?? null) ? (int) $data['site_id'] : null;

        if ($record instanceof EmailTemplateTheme) {
            AuthorizeEmailProfileSiteAction::run($record->site_id);
        }

        AuthorizeEmailProfileSiteAction::run($siteId);

        $existing = $record?->site_scope_key;
        $keepsCustomKey = $record instanceof EmailTemplateTheme && $record->site_id === null && is_string($existing) && $existing !== '';

        $data['site_id'] = $siteId;
        $data['site_scope_key'] = $siteId !== null ? 'site:' . $siteId : ($keepsCustomKey ? $existing : 'global');

        return $data;
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-email-studio::templates.navigation.themes');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return (string) __('capell-email-studio::templates.resources.themes');
    }

    #[Override]
    public static function getModelLabel(): string
    {
        return (string) __('capell-email-studio::templates.resources.theme');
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
            'index' => ListEmailTemplateThemes::route('/'),
            'create' => CreateEmailTemplateTheme::route('/create'),
            'edit' => EditEmailTemplateTheme::route('/{record}/edit'),
        ];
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

    private static function hasScreenshotAdapter(): bool
    {
        $configuredAdapter = config('capell-email-studio.screenshot_adapter');

        if (is_string($configuredAdapter) && $configuredAdapter !== '') {
            return true;
        }

        return app()->bound(CapturesEmailTemplateThemeScreenshots::class);
    }
}
