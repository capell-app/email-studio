<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support;

use Symfony\Component\Mailer\Exception\HttpTransportException;
use Throwable;

final class InactivePostmarkRecipientFailure
{
    public static function matches(Throwable $throwable): bool
    {
        if (! $throwable instanceof HttpTransportException) {
            return false;
        }

        try {
            $payload = json_decode($throwable->getResponse()->getContent(false), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return false;
        }

        return is_array($payload) && ($payload['ErrorCode'] ?? null) === 406;
    }
}
