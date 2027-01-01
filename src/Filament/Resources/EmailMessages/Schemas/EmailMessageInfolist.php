<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailMessages\Schemas;

use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class EmailMessageInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('capell-email-studio::delivery.sections.overview'))
                ->columns(2)
                ->schema([
                    TextEntry::make('template.key')
                        ->label(__('capell-email-studio::delivery.fields.template'))
                        ->placeholder(__('capell-email-studio::delivery.placeholders.empty')),
                    TextEntry::make('status')
                        ->label(__('capell-email-studio::delivery.fields.status'))
                        ->badge(),
                    TextEntry::make('triggered_by_type')
                        ->label(__('capell-email-studio::delivery.fields.triggered_by'))
                        ->placeholder(__('capell-email-studio::delivery.placeholders.empty')),
                    TextEntry::make('triggered_by_id')
                        ->label(__('capell-email-studio::delivery.fields.triggered_by_id'))
                        ->placeholder(__('capell-email-studio::delivery.placeholders.empty')),
                    TextEntry::make('subject')
                        ->label(__('capell-email-studio::delivery.fields.subject'))
                        ->columnSpanFull(),
                    TextEntry::make('queued_at')
                        ->label(__('capell-email-studio::delivery.fields.queued_at'))
                        ->dateTime()
                        ->placeholder(__('capell-email-studio::delivery.placeholders.empty')),
                    TextEntry::make('sent_at')
                        ->label(__('capell-email-studio::delivery.fields.sent_at'))
                        ->dateTime()
                        ->placeholder(__('capell-email-studio::delivery.placeholders.empty')),
                    TextEntry::make('failed_at')
                        ->label(__('capell-email-studio::delivery.fields.failed_at'))
                        ->dateTime()
                        ->placeholder(__('capell-email-studio::delivery.placeholders.empty')),
                    TextEntry::make('failure_reason')
                        ->label(__('capell-email-studio::delivery.fields.failure_reason'))
                        ->placeholder(__('capell-email-studio::delivery.placeholders.empty'))
                        ->columnSpanFull(),
                ]),
            Section::make(__('capell-email-studio::delivery.sections.recipients'))
                ->schema([
                    RepeatableEntry::make('recipients')
                        ->hiddenLabel()
                        ->columns(3)
                        ->schema([
                            TextEntry::make('email')
                                ->label(__('capell-email-studio::delivery.fields.recipient')),
                            TextEntry::make('status')
                                ->label(__('capell-email-studio::delivery.fields.status'))
                                ->badge(),
                            TextEntry::make('failure_reason')
                                ->label(__('capell-email-studio::delivery.fields.failure_reason'))
                                ->placeholder(__('capell-email-studio::delivery.placeholders.empty')),
                        ]),
                ]),
        ]);
    }
}
