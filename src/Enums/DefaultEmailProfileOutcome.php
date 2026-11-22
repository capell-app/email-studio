<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Enums;

enum DefaultEmailProfileOutcome: string
{
    case Created = 'created';
    case AlreadyConfigured = 'already_configured';
    case NeedsSender = 'needs_sender';
}
