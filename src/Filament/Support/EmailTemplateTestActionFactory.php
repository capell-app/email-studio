<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Support;

use Capell\EmailStudio\Actions\BuildEmailTemplateTestResultAction;
use Capell\EmailStudio\Actions\SendEmailTemplateTestAction;
use Capell\EmailStudio\Enums\EmailVariantStatus;
use Capell\EmailStudio\Exceptions\EmailStudioSendingException;
use Capell\EmailStudio\Exceptions\EmailTemplateRenderingException;
use Capell\EmailStudio\Filament\Resources\EmailMessages\EmailMessageResource;
use Capell\EmailStudio\Models\EmailTemplateRegistration;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

final class EmailTemplateTestActionFactory
{
    public static function previewDraft(): Action
    {
        return Action::make('preview_draft')
            ->label(__('capell-email-studio::templates.actions.preview_draft'))
            ->icon('heroicon-o-eye')
            ->visible(fn (EmailTemplateVariant $record): bool => $record->status === EmailVariantStatus::Draft)
            ->authorize(fn (EmailTemplateVariant $record): bool => Gate::allows('update', $record))
            ->modalSubmitAction(false)
            ->modalWidth('7xl')
            ->modalContent(fn (EmailTemplateVariant $record): View => view('capell-email-studio::filament.email-templates.preview', ['record' => $record]));
    }

    public static function sendTest(bool $draft = false): Action
    {
        return Action::make($draft ? 'send_draft_test' : 'send_test')
            ->label($draft ? __('capell-email-studio::templates.actions.send_draft_test') : __('capell-email-studio::templates.actions.send_test'))
            ->icon('heroicon-o-paper-airplane')
            ->visible(fn (EmailTemplateRegistration|EmailTemplateVariant $record): bool => ! $record instanceof EmailTemplateVariant || $record->status === EmailVariantStatus::Draft)
            ->authorize(fn (EmailTemplateRegistration|EmailTemplateVariant $record): bool => Gate::allows($record instanceof EmailTemplateVariant ? 'update' : 'view', $record))
            ->schema([
                TextInput::make('email')
                    ->label(__('capell-email-studio::templates.fields.test_email'))
                    ->email()->required()->maxLength(255),
            ])
            ->action(function (EmailTemplateRegistration|EmailTemplateVariant $record, array $data): void {
                Gate::authorize($record instanceof EmailTemplateVariant ? 'update' : 'view', $record);

                try {
                    $message = SendEmailTemplateTestAction::run(
                        templateKey: $record instanceof EmailTemplateVariant ? $record->template->key ?? '' : $record->template_key,
                        recipientEmail: (string) $data['email'],
                        siteId: $record->site_id,
                        siteScopeKey: $record->site_scope_key,
                        locale: $record instanceof EmailTemplateVariant ? $record->locale : null,
                        variantId: $record instanceof EmailTemplateVariant ? $record->id : null,
                    );
                } catch (EmailTemplateRenderingException $exception) {
                    Notification::make('email-template-test-result')
                        ->title(__('capell-email-studio::templates.messages.test_failed'))
                        ->body(__('capell-email-studio::templates.messages.test_not_built_help', ['reason' => $exception->getMessage()]))
                        ->danger()
                        ->send();

                    return;
                } catch (EmailStudioSendingException) {
                    Notification::make('email-template-test-result')
                        ->title(__('capell-email-studio::templates.messages.test_failed'))
                        ->body(__('capell-email-studio::templates.messages.test_not_set_up_help'))
                        ->danger()
                        ->send();

                    return;
                }

                $result = BuildEmailTemplateTestResultAction::run($message);
                $notification = Notification::make('email-template-test-result')
                    ->title($result->title)->body($result->body)->status($result->status);

                if (EmailMessageResource::canViewAny() && EmailMessageResource::canView($message)) {
                    $notification->actions([
                        Action::make('view_message')
                            ->label(__('capell-email-studio::templates.actions.view_message'))
                            ->url(EmailMessageResource::getUrl('view', ['record' => $message])),
                    ]);
                }

                $notification->send();
            });
    }
}
