<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\Pages;

use Capell\EmailStudio\Filament\Resources\EmailTemplateVariants\EmailTemplateVariantResource;
use Capell\EmailStudio\Filament\Support\EmailTemplateTestActionFactory;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Override;

final class EditEmailTemplateVariant extends EditRecord
{
    protected static string $resource = EmailTemplateVariantResource::class;

    /** @return array<Action> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [EmailTemplateTestActionFactory::previewDraft(), EmailTemplateTestActionFactory::sendTest(draft: true)];
    }
}
