<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Manifest;

use Capell\Core\Contracts\Extensions\ExtensionContribution;
use Capell\Core\Contracts\Extensions\RegistersExtensionAdminResource;
use Override;

final class EmailSuppressionResourceContribution implements ExtensionContribution, RegistersExtensionAdminResource
{
    #[Override]
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }
}
