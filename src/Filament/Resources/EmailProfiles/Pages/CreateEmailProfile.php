<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages;

use Capell\EmailStudio\Actions\RotateEmailProfileWebhookEndpointAction;
use Capell\EmailStudio\Actions\SaveEmailProfileAction;
use Capell\EmailStudio\Enums\EmailProviderType;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\EmailProfileResource;
use Capell\EmailStudio\Filament\Resources\EmailProfiles\Support\EmailProfileFormState;
use Capell\EmailStudio\Models\EmailProfile;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Override;

final class CreateEmailProfile extends CreateRecord
{
    protected static string $resource = EmailProfileResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    #[Override]
    protected function handleRecordCreation(array $data): Model
    {
        return SaveEmailProfileAction::run(null, EmailProfileFormState::toData($data));
    }

    protected function afterCreate(): void
    {
        $record = $this->getRecord();

        if (! $record instanceof EmailProfile || $record->provider === EmailProviderType::Fake) {
            return;
        }

        $endpoint = RotateEmailProfileWebhookEndpointAction::run($record);

        if (EmailProfileResource::canEdit($record)) {
            // The edit page opens next and shows the URL in a modal with a copy control.
            session()->flash(EditEmailProfile::ISSUED_ENDPOINT_SESSION_KEY, $endpoint->url);

            return;
        }

        Notification::make('email-profile-endpoint-issued')
            ->title(__('capell-email-studio::profiles.messages.endpoint_issued'))
            ->body(__('capell-email-studio::profiles.messages.endpoint_issued_body', ['url' => $endpoint->url]))
            ->icon('heroicon-o-link')
            ->iconColor('success')
            ->persistent()
            ->send();
    }
}
