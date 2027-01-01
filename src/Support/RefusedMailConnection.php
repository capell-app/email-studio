<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Recognises a send that failed before the mail service was reached at all. Nothing can have been sent then, so the
 * message may be tried again. A connection that broke later is never recognised: the mail service may have the message.
 */
final class RefusedMailConnection
{
    /** Said only while a connection is being opened: by Symfony's SMTP stream, by curl and by Guzzle. */
    private const array NEVER_CONNECTED = [
        'Connection could not be established with host',
        'Could not resolve host',
        'Failed to connect to',
        'cURL error 6:',
        'cURL error 7:',
    ];

    /** A mailer that tries a second service says nothing about what became of the first try. */
    private const array SEVERAL_SERVICES = ['failover', 'roundrobin', 'capell-fallback'];

    public static function matches(Throwable $throwable, ?string $mailer): bool
    {
        if (! $throwable instanceof TransportExceptionInterface || self::usesSeveralServices($mailer) || self::cameAfterTheSend($throwable)) {
            return false;
        }

        for ($cause = $throwable; $cause instanceof Throwable; $cause = $cause->getPrevious()) {
            if (array_any(self::NEVER_CONNECTED, static fn (string $words): bool => str_contains($cause->getMessage(), $words))) {
                return true;
            }
        }

        return false;
    }

    private static function usesSeveralServices(?string $mailer): bool
    {
        $transport = Config::get('mail.mailers.' . ($mailer ?? Mail::getDefaultDriver()) . '.transport');

        return in_array($transport, self::SEVERAL_SERVICES, true);
    }

    /** Something that listens for sent mail may send mail of its own, and that one was refused. */
    private static function cameAfterTheSend(Throwable $throwable): bool
    {
        return array_any($throwable->getTrace(), static fn (array $frame): bool => $frame['function'] === 'dispatchSentEvent');
    }
}
