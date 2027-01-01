<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\Pages;

use Capell\Admin\Filament\Concerns\KeepsTypedWork;
use Capell\EmailStudio\Actions\CopyEmailTemplateVariantAction;
use Capell\EmailStudio\Enums\EmailVariantStatus;
use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\EmailTemplateVariantResource;
use Capell\EmailStudio\Filament\Support\EmailTemplateTestActionFactory;
use Capell\EmailStudio\Models\EmailTemplateVariant;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Override;

final class EditEmailTemplateVariant extends EditRecord
{
    use KeepsTypedWork;

    protected static string $resource = EmailTemplateVariantResource::class;

    /** People receive the version that is live, so it changes only through a draft that was tested. */
    #[Override]
    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->disabled(fn (): bool => ! $this->isDraft());
    }

    #[Override]
    public function getSubheading(): ?string
    {
        return $this->isDraft() ? null : (string) __('capell-email-studio::templates.messages.not_a_draft');
    }

    /** @return array<Action> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('newDraft')
                ->label(__('capell-email-studio::templates.actions.new_draft'))
                ->icon('heroicon-o-document-duplicate')
                ->visible(fn (): bool => ! $this->isDraft())
                ->authorize(fn (EmailTemplateVariant $record): bool => Gate::allows('update', $record))
                ->action(function (EmailTemplateVariant $record): void {
                    $draft = CopyEmailTemplateVariantAction::run($record);

                    $this->redirect(EmailTemplateVariantResource::getUrl('edit', ['record' => $draft]));
                }),
            EmailTemplateTestActionFactory::previewDraft(),
            EmailTemplateTestActionFactory::sendTest(draft: true),
        ];
    }

    /** @return array<Action|ActionGroup> */
    #[Override]
    protected function getFormActions(): array
    {
        return $this->isDraft() ? parent::getFormActions() : [$this->getCancelFormAction()];
    }

    protected function beforeSave(): void
    {
        // Somebody else may have put the draft live since this page was opened.
        if (! $this->isDraft(fresh: true)) {
            Notification::make('email-template-variant-not-a-draft')
                ->danger()
                ->title(__('capell-email-studio::templates.messages.not_a_draft'))
                ->send();

            $this->halt();
        }
    }

    private function isDraft(bool $fresh = false): bool
    {
        $variant = $this->getRecord();

        if ($fresh) {
            $variant = $variant->fresh() ?? $variant;
        }

        return $variant instanceof EmailTemplateVariant && $variant->status === EmailVariantStatus::Draft;
    }
}
