<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailMessages\Pages;

use Capell\EmailStudio\Filament\Resources\EmailMessages\EmailMessageResource;
use Capell\EmailStudio\Filament\Resources\EmailMessages\Schemas\EmailMessageInfolist;
use Capell\EmailStudio\Models\EmailMessage;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Override;

/** @property-read EmailMessage $record */
final class ViewEmailMessage extends ViewRecord
{
    /** @return class-string<EmailMessageResource> */
    #[Override]
    public static function getResource(): string
    {
        return EmailMessageResource::class;
    }

    #[Override]
    public function infolist(Schema $schema): Schema
    {
        return EmailMessageInfolist::configure($schema);
    }

    /** @return array<int, mixed> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [];
    }
}
