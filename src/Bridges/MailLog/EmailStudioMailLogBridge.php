<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Bridges\MailLog;

use Capell\Core\Facades\CapellCore;
use Capell\MailLog\Contracts\RecipientSuppressionList;
use Illuminate\Contracts\Foundation\Application;

/**
 * The only place Email Studio names Mail Log classes. Mail Log is optional, so nothing is registered
 * unless it is installed.
 */
final class EmailStudioMailLogBridge
{
    /** Offers Email Studio's suppression list to Mail Log's send-time check. */
    public static function registerSuppressionList(Application $app): void
    {
        if (! CapellCore::isPackageAvailable('capell-app/mail-log')) {
            return;
        }

        $app->tag([EmailStudioSuppressionList::class], RecipientSuppressionList::TAG);
    }
}
