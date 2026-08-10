<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailMessages\Pages;

use Capell\EmailStudio\Filament\Resources\EmailMessages\EmailMessageResource;
use Filament\Resources\Pages\ListRecords;
use Override;

final class ListEmailMessages extends ListRecords
{
    /** @return class-string<EmailMessageResource> */
    #[Override]
    public static function getResource(): string
    {
        return EmailMessageResource::class;
    }

    #[Override]
    public function getSubheading(): string
    {
        return __('capell-email-studio::delivery.subheading.delivery_messages');
    }

    /** @return array<int, mixed> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [];
    }
}
