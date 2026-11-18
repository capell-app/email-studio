<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\Pages;

use Capell\EmailStudio\Filament\Resources\EmailTemplateThemes\EmailTemplateThemeResource;
use Capell\EmailStudio\Models\EmailTemplateTheme;
use Filament\Resources\Pages\EditRecord;
use Override;

final class EditEmailTemplateTheme extends EditRecord
{
    protected static string $resource = EmailTemplateThemeResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return EmailTemplateThemeResource::withSiteScope($data, $this->getRecord() instanceof EmailTemplateTheme ? $this->getRecord() : null);
    }
}
