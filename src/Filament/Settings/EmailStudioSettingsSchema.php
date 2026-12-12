<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Settings;

use Capell\Admin\Filament\Contracts\HasSchema;
use Capell\Admin\Filament\Support\HelperText;
use Capell\EmailStudio\Enums\MailTrackerContentStrategy;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Override;

final class EmailStudioSettingsSchema implements HasSchema
{
    /** @return list<Component> */
    #[Override]
    public static function make(Schema $configurator): array
    {
        return [
            Section::make(__('capell-email-studio::settings.mail_tracker'))
                ->columnSpanFull()
                ->schema([
                    Grid::make(2)
                        ->schema([
                            HelperText::apply(
                                Toggle::make('mail_tracker_inject_pixel')
                                    ->label(__('capell-email-studio::settings.mail_tracker_inject_pixel')),
                                'capell-email-studio::settings.mail_tracker_inject_pixel_helper',
                            ),
                            HelperText::apply(
                                Toggle::make('mail_tracker_track_links')
                                    ->label(__('capell-email-studio::settings.mail_tracker_track_links')),
                                'capell-email-studio::settings.mail_tracker_track_links_helper',
                            ),
                            HelperText::apply(
                                Toggle::make('mail_tracker_log_content')
                                    ->label(__('capell-email-studio::settings.mail_tracker_log_content')),
                                'capell-email-studio::settings.mail_tracker_log_content_helper',
                            ),
                        ]),
                ]),
            Section::make(__('capell-email-studio::settings.template_authoring'))
                ->columnSpanFull()
                ->schema([
                    TagsInput::make('template_config_variables')
                        ->label(__('capell-email-studio::settings.template_config_variables'))
                        ->helperText(__('capell-email-studio::settings.template_config_variables_helper'))
                        ->placeholder('app.name')
                        ->columnSpanFull(),
                ]),
            Section::make(__('capell-email-studio::settings.auth_emails'))
                ->columnSpanFull()
                ->schema([
                    Grid::make(2)
                        ->schema([
                            Toggle::make('auth_replace_verification')
                                ->label(__('capell-email-studio::settings.auth_replace_verification')),
                            Toggle::make('auth_replace_password_reset')
                                ->label(__('capell-email-studio::settings.auth_replace_password_reset')),
                            Toggle::make('auth_send_welcome')
                                ->label(__('capell-email-studio::settings.auth_send_welcome')),
                            Toggle::make('auth_send_verified')
                                ->label(__('capell-email-studio::settings.auth_send_verified')),
                            Toggle::make('auth_send_login')
                                ->label(__('capell-email-studio::settings.auth_send_login')),
                            Toggle::make('auth_send_lockout')
                                ->label(__('capell-email-studio::settings.auth_send_lockout')),
                            Toggle::make('auth_send_password_reset_success')
                                ->label(__('capell-email-studio::settings.auth_send_password_reset_success')),
                        ]),
                ]),
            // The admin Settings screen treats a section keyed "advanced" as its Advanced section.
            Section::make(__('capell-email-studio::settings.advanced'))
                ->key('advanced', isInheritable: false)
                ->columnSpanFull()
                ->collapsed()
                ->schema([
                    Grid::make(2)
                        ->schema([
                            Select::make('mail_tracker_log_content_strategy')
                                ->label(__('capell-email-studio::settings.mail_tracker_log_content_strategy'))
                                ->helperText(__('capell-email-studio::settings.mail_tracker_log_content_strategy_helper'))
                                ->options(MailTrackerContentStrategy::class)
                                ->required(),
                            TextInput::make('mail_tracker_filesystem')
                                ->label(__('capell-email-studio::settings.mail_tracker_filesystem'))
                                ->helperText(__('capell-email-studio::settings.mail_tracker_filesystem_helper'))
                                ->maxLength(255)
                                ->required(),
                            TextInput::make('mail_tracker_queue')
                                ->label(__('capell-email-studio::settings.mail_tracker_queue'))
                                ->helperText(__('capell-email-studio::settings.mail_tracker_queue_helper'))
                                ->maxLength(255)
                                ->required(),
                            TextInput::make('mail_tracker_content_max_size')
                                ->label(__('capell-email-studio::settings.mail_tracker_content_max_size'))
                                ->helperText(__('capell-email-studio::settings.mail_tracker_content_max_size_helper'))
                                ->integer()
                                ->minValue(1)
                                ->suffix(__('capell-email-studio::settings.characters')),
                            TextInput::make('mail_tracker_search_date_start_days')
                                ->label(__('capell-email-studio::settings.mail_tracker_search_date_start_days'))
                                ->helperText(__('capell-email-studio::settings.mail_tracker_search_date_start_days_helper'))
                                ->integer()
                                ->minValue(1)
                                ->suffix(__('capell-admin::form.days')),
                            TextInput::make('mail_tracker_purge_retention_days')
                                ->label(__('capell-email-studio::settings.mail_tracker_purge_retention_days'))
                                ->helperText(__('capell-email-studio::settings.mail_tracker_purge_retention_days_helper'))
                                ->integer()
                                ->minValue(0)
                                ->suffix(__('capell-admin::form.days')),
                        ]),
                ]),
        ];
    }
}
