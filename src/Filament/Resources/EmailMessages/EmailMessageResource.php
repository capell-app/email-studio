<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailMessages;

use BackedEnum;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Facades\CapellCore;
use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Filament\Resources\EmailMessages\Pages\ListEmailMessages;
use Capell\EmailStudio\Filament\Resources\EmailMessages\Pages\ViewEmailMessage;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Capell\EmailStudio\Support\EmailAddressNormalizer;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;

final class EmailMessageResource extends Resource
{
    protected static ?string $slug = 'email-studio/delivery-messages';

    protected static ?string $model = EmailMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::QueueList;

    protected static ?string $recordTitleAttribute = 'subject';

    protected static ?int $navigationSort = 44;

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['template'])->withCount('recipients'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('template.key')
                    ->label(__('capell-email-studio::delivery.fields.template'))
                    ->searchable()
                    ->placeholder(__('capell-email-studio::delivery.placeholders.empty')),
                TextColumn::make('subject')
                    ->label(__('capell-email-studio::delivery.fields.subject'))
                    ->limit(60),
                TextColumn::make('status')
                    ->label(__('capell-email-studio::delivery.fields.status'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('recipients_count')
                    ->label(__('capell-email-studio::delivery.fields.recipients'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('queued_at')
                    ->label(__('capell-email-studio::delivery.fields.queued_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('sent_at')
                    ->label(__('capell-email-studio::delivery.fields.sent_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('failed_at')
                    ->label(__('capell-email-studio::delivery.fields.failed_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label(__('capell-email-studio::delivery.fields.created_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('capell-email-studio::delivery.filters.status'))
                    ->options(EmailMessageStatus::class),
                SelectFilter::make('triggered_by_type')
                    ->label(__('capell-email-studio::delivery.filters.triggered_by'))
                    ->options([
                        'auth' => __('capell-email-studio::delivery.triggered_by.auth'),
                    ]),
                Filter::make('recipient_email')
                    ->label(__('capell-email-studio::delivery.filters.recipient'))
                    ->form([
                        TextInput::make('email')
                            ->label(__('capell-email-studio::delivery.fields.recipient'))
                            ->email(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';

                        if ($email === '') {
                            return $query;
                        }

                        $emailHash = resolve(EmailAddressNormalizer::class)->hash($email);

                        return $query->whereHas('recipients', static fn (Builder $recipientQuery): Builder => $recipientQuery->where('email_hash', $emailHash));
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->emptyStateHeading(__('capell-email-studio::delivery.empty.heading'))
            ->emptyStateDescription(__('capell-email-studio::delivery.empty.description'))
            ->emptyStateIcon('heroicon-o-queue-list');
    }

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return SiteScope::applyForCurrentActor(parent::getEloquentQuery(), denyWhenMissingActor: true)
            ->with(['template'])
            ->withCount('recipients');
    }

    #[Override]
    public static function canCreate(): bool
    {
        return false;
    }

    #[Override]
    public static function canEdit(Model $record): bool
    {
        return false;
    }

    #[Override]
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-email-studio::delivery.navigation.delivery_messages');
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return (string) __('capell-email-studio::generic.email_studio');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return (string) __('capell-email-studio::delivery.resources.delivery_messages');
    }

    #[Override]
    public static function getModelLabel(): string
    {
        return (string) __('capell-email-studio::delivery.resources.delivery_message');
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
        return [
            'index' => ListEmailMessages::route('/'),
            'view' => ViewEmailMessage::route('/{record}'),
        ];
    }
}
