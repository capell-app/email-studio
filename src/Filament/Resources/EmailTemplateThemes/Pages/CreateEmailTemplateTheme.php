<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages;

use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\EmailTemplateThemeResource;
use Filament\Resources\Pages\CreateRecord;
use Override;

final class CreateEmailTemplateTheme extends CreateRecord
{
    protected static string $resource = EmailTemplateThemeResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return EmailTemplateThemeResource::withSiteScope($data);
    }
}
