<?php

declare(strict_types=1);

use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use jdavidbakr\MailTracker\MailTrackerServiceProvider;

/** Registers the tracker routes the way a real boot does, so they carry Email Studio's throttle. */
function withThrottledTrackerRoutes(Closure $test): void
{
    $routes = Route::getRoutes();

    if (! $routes instanceof RouteCollection) {
        throw new LogicException('Tracker route registration requires the uncompiled route collection.');
    }

    Route::setRoutes(new RouteCollection);

    try {
        new EmailStudioServiceProvider(app())->packageRegistered();
        new MailTrackerServiceProvider(app())->boot();
        Route::getRoutes()->refreshNameLookups();
        $test();
    } finally {
        Route::setRoutes($routes);
    }
}

beforeEach(function (): void {
    config(['capell-email-studio.tracking_rate_limit' => 2]);
});

it('does not answer ordinary clicks with a 429, however many recipients share an address', function (): void {
    withThrottledTrackerRoutes(function (): void {
        expect(Route::getRoutes()->getByName('mailTracker_n')?->gatherMiddleware())->toContain('throttle:capell-email-studio-tracking');
        $destination = 'https://example.test/article';

        foreach (range(1, 12) as $click) {
            $url = URL::signedRoute('mailTracker_n', ['h' => 'hash-' . $click, 'l' => $destination]);

            $this->get($url)->assertRedirect($destination);
        }
    });
});

it('stops one signed click link being replayed without limit while ordinary clicks pass', function (): void {
    withThrottledTrackerRoutes(function (): void {
        $destination = 'https://example.test/article';
        $url = URL::signedRoute('mailTracker_n', ['h' => 'replayed-hash', 'l' => $destination]);

        // Forty clicks of the same link in a minute is far beyond a person or a gateway scan.
        foreach (range(1, 40) as $click) {
            $this->get($url)->assertRedirect($destination);
        }

        $this->get($url)->assertStatus(429);
        $this->get(URL::signedRoute('mailTracker_n', ['h' => 'other-recipient', 'l' => $destination]))->assertRedirect($destination);
    });
});

it('stops a flood of clicks from one address even when every link is different', function (): void {
    withThrottledTrackerRoutes(function (): void {
        $destination = 'https://example.test/article';

        // The per-address ceiling is the limit times 20 times 5, which is 200 with a limit of 2.
        foreach (range(1, 200) as $click) {
            $this->get(URL::signedRoute('mailTracker_n', ['h' => 'flood-' . $click, 'l' => $destination]))->assertRedirect($destination);
        }

        $this->get(URL::signedRoute('mailTracker_n', ['h' => 'flood-201', 'l' => $destination]))->assertStatus(429);
    });
});

it('limits repeated opens of one message from one address without limiting other messages', function (): void {
    withThrottledTrackerRoutes(function (): void {
        foreach (range(1, 2) as $open) {
            $this->get('/email/t/shared-hash')->assertOk();
        }

        $this->get('/email/t/shared-hash')->assertStatus(429);
        $this->get('/email/t/another-hash')->assertOk()->assertHeader('Content-Type', 'image/gif');
    });
});

it('lets an image proxy open many messages but still stops a flood from one address', function (): void {
    withThrottledTrackerRoutes(function (): void {
        // An address may open twenty times the per-message limit across different messages.
        foreach (range(1, 40) as $message) {
            $this->get('/email/t/proxy-hash-' . $message)->assertOk();
        }

        $this->get('/email/t/proxy-hash-41')->assertStatus(429);
    });
});
