<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages;

use Capell\EmailStudio\Actions\RotateEmailProfileWebhookEndpointAction;
use Capell\EmailStudio\Actions\SaveEmailProfileAction;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\EmailProfileResource;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Support\EmailProfileFormState;
use Capell\EmailStudio\Models\EmailProfile;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Override;

final class EditEmailProfile extends EditRecord
{
    public const string ISSUED_ENDPOINT_SESSION_KEY = 'capell-email-studio.issued-endpoint-url';

    protected static string $resource = EmailProfileResource::class;

    /**
     * Held for one request only (protected properties are not kept between requests), so the plain URL is never
     * stored in the page state.
     */
    protected ?string $issuedEndpointUrl = null;

    #[Override]
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $url = session()->pull(self::ISSUED_ENDPOINT_SESSION_KEY);

        if (is_string($url) && $url !== '') {
            $this->issuedEndpointUrl = $url;
            $this->mountAction('showEndpoint');
        }
    }

    public function showEndpointAction(): Action
    {
        return Action::make('showEndpoint')
            ->modalHeading(__('capell-email-studio::profiles.messages.endpoint_issued'))
            ->modalContent(fn () => view('capell-email-studio::filament.email-profiles.endpoint-url', ['url' => (string) $this->issuedEndpointUrl]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('capell-email-studio::profiles.messages.close'));
    }

    /**
     * Stored credentials are never loaded into the form.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        return $record instanceof EmailProfile ? EmailProfileFormState::fromRecord($record) : $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return SaveEmailProfileAction::run($record instanceof EmailProfile ? $record : null, EmailProfileFormState::toData($data));
    }

    /**
     * Drops entered credentials from the page state once they are stored, so they are not kept in the browser.
     */
    protected function afterSave(): void
    {
        $record = $this->getRecord();

        if ($record instanceof EmailProfile) {
            $this->form->fill(EmailProfileFormState::fromRecord($record));
        }
    }

    /**
     * @return array<int, mixed>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('rotate_endpoint')
                ->label(__('capell-email-studio::profiles.actions.rotate_endpoint'))
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription(__('capell-email-studio::profiles.actions.rotate_endpoint_description'))
                ->visible(fn (): bool => $this->getRecord() instanceof EmailProfile
                    && $this->getRecord()->provider !== EmailProviderType::Fake
                    && EmailProfileResource::canEdit($this->getRecord()))
                ->action(function (): void {
                    $record = $this->getRecord();

                    if (! $record instanceof EmailProfile) {
                        return;
                    }

                    $this->issuedEndpointUrl = RotateEmailProfileWebhookEndpointAction::run($record)->url;
                    $this->replaceMountedAction('showEndpoint');
                }),
        ];
    }
}
