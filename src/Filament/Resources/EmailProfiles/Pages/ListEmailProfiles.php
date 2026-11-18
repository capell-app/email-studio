<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailProfiles\Pages;

use Capell\EmailStudio\Filament\Resources\EmailProfiles\EmailProfileResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Override;

final class ListEmailProfiles extends ListRecords
{
    /** @return class-string<EmailProfileResource> */
    #[Override]
    public static function getResource(): string
    {
        return EmailProfileResource::class;
    }

    /**
     * @return array<int, mixed>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
