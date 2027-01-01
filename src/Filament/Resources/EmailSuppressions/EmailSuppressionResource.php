<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailSuppressions;

use BackedEnum;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\EmailStudio\Filament\Clusters\EmailStudioCluster;
use Capell\EmailStudio\Filament\Resources\EmailSuppressions\Pages\ListEmailSuppressions;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Capell\EmailStudio\Support\EmailSuppressionSite;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;

final class EmailSuppressionResource extends Resource
{
    protected static ?string $cluster = EmailStudioCluster::class;

    protected static ?string $slug = 'suppressions';

    protected static ?string $model = EmailSuppression::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static ?int $navigationSort = 45;

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('suppressed_at', 'desc')
            ->columns([
                TextColumn::make('email')->label(__('capell-email-studio::suppressions.fields.email'))
                    ->placeholder(__('capell-email-studio::suppressions.erased')),
                TextColumn::make('reason')->label(__('capell-email-studio::suppressions.fields.reason'))->badge(),
                TextColumn::make('source')->label(__('capell-email-studio::suppressions.fields.source')),
                TextColumn::make('notes')->label(__('capell-email-studio::suppressions.fields.notes'))->wrap()->limit(100),
                TextColumn::make('suppressed_at')->label(__('capell-email-studio::suppressions.fields.suppressed_at'))->dateTime()->sortable(),
                TextColumn::make('released_at')->label(__('capell-email-studio::suppressions.fields.released_at'))->dateTime()
                    ->placeholder(__('capell-email-studio::suppressions.active'))->sortable(),
            ]);
    }

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return EmailSuppressionSite::withPermissionTeam(fn (): Builder => self::queryForSite(EmailSuppressionSite::currentId()));
    }

    /**
     * Without a site, the blocks that count for every site: only people who look after all of them see those.
     *
     * @return Builder<Model>
     */
    public static function queryForSite(?int $siteId): Builder
    {
        $query = SiteScope::applyForCurrentActor(parent::getEloquentQuery())->where('site_id', $siteId);

        return $siteId === null && ! SiteAccess::current()->isGlobal()
            ? $query->whereRaw('1 = 0')
            : $query->where('site_scope_key', $siteId === null ? 'global' : 'site:' . $siteId);
    }

    #[Override]
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    #[Override]
    public static function canDeleteAny(): bool
    {
        return false;
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-email-studio::suppressions.plural');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return (string) __('capell-email-studio::suppressions.plural');
    }

    #[Override]
    public static function getModelLabel(): string
    {
        return (string) __('capell-email-studio::suppressions.label');
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::isPackageInstalled(EmailStudioServiceProvider::$packageName);
    }

    /** @return array<string, mixed> */
    #[Override]
    public static function getPages(): array
    {
        return ['index' => ListEmailSuppressions::route('/')];
    }
}
