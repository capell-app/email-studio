<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support;

use Capell\Core\Facades\CapellCore;
use Capell\EmailStudio\Actions\BuildAuthEmailMailMessageAction;
use Capell\EmailStudio\Models\SentEmail;
use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Closure;
use Illuminate\Events\Dispatcher;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Schema;
use jdavidbakr\MailTracker\MailTrackerServiceProvider;
use ReflectionFunction;

/**
 * Laravel loads Mail Tracker, a library of this package, whenever the package is on disk. Its listeners then record
 * every message the site sends, and stop the message where the tracker's tables were never made. This puts Email
 * Studio's own state in front of them: while it is off nothing is recorded, and only the tracker's deletion of
 * records past their retention period still runs.
 */
final class MailTrackerListeners
{
    public static function followExtensionState(Dispatcher $events): void
    {
        foreach ([MessageSending::class, MessageSent::class] as $event) {
            $listeners = $events->getRawListeners()[$event] ?? [];
            $events->forget($event);

            foreach (is_array($listeners) ? $listeners : [] as $listener) {
                $events->listen($event, self::belongsToTracker($listener) ? self::whileOn($listener) : $listener);
            }
        }
    }

    /** @phpstan-assert-if-true Closure $listener */
    private static function belongsToTracker(mixed $listener): bool
    {
        return $listener instanceof Closure
            && new ReflectionFunction($listener)->getClosureScopeClass()?->getName() === MailTrackerServiceProvider::class;
    }

    private static function whileOn(Closure $listener): Closure
    {
        return static function (MessageSending|MessageSent $event) use ($listener): void {
            if (! CapellCore::isPackageEnabled(EmailStudioServiceProvider::$packageName)) {
                if ($event instanceof MessageSent || ! rescue(static fn (): bool => Schema::hasTable((new SentEmail)->getTable()), false, report: false)) {
                    return;
                }

                // The tracker leaves a message with this header alone, removes the header, and then deletes old records.
                if (! $event->message->getHeaders()->has(BuildAuthEmailMailMessageAction::NO_TRACK_HEADER)) {
                    $event->message->getHeaders()->addTextHeader(BuildAuthEmailMailMessageAction::NO_TRACK_HEADER, '1');
                }
            }

            $listener($event);
        };
    }
}
