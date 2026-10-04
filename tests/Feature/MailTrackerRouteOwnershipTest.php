<?php

declare(strict_types=1);

use Capell\EmailStudio\Providers\EmailStudioServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use jdavidbakr\MailTracker\MailTrackerServiceProvider;

it('leaves the root route to the host and retains tracker pixel routes', function (): void {
    // The tracker provider boots before Email Studio in the real provider order.
    expect(Route::has('mailTracker_Index'))->toBeFalse();
    Route::get('/', static fn (): string => 'Host homepage');
    $route = Route::getRoutes()->match(Request::create('/'));
    expect($route->getActionName())->not->toContain('MailTracker')
        ->and(Route::getRoutes()->getByName('mailTracker_t')?->uri())->toBe('t/{hash}');
    $this->get('/')->assertOk()->assertSee('Host homepage');
});

it('serves existing tracker pixels and signed clicks including unsubscribe destinations', function (): void {
    $this->get('/t/already-sent-hash')->assertOk()->assertHeader('Content-Type', 'image/gif');
    $this->get('/n')->assertRedirect('/');
    foreach (['https://example.test/article', 'https://example.test/newsletter/unsubscribe/already-sent-token?signature=original'] as $destination) {
        $url = URL::signedRoute('mailTracker_n', ['h' => 'already-sent-hash', 'l' => $destination]);
        expect(parse_url($url, PHP_URL_PATH))->toBe('/n');
        $this->get($url)->assertRedirect($destination);
        $this->get($url . '&tampered=true')->assertRedirect('/');
    }
});

it('preserves a published tracker prefix when registering email studio before tracker boot', function (): void {
    $routes = Route::getRoutes();
    if (! $routes instanceof RouteCollection) {
        throw new LogicException('Tracker route registration requires the uncompiled route collection.');
    }

    Route::setRoutes(new RouteCollection);
    config(['mail-tracker.route' => ['prefix' => 'published-tracking', 'middleware' => ['api']]]);
    try {
        new EmailStudioServiceProvider(app())->packageRegistered();
        new MailTrackerServiceProvider(app())->boot();
        Route::getRoutes()->refreshNameLookups();
        $this->get('/published-tracking/t/already-sent-hash')->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->get('/published-tracking/n')->assertRedirect('/');
        foreach (['https://example.test/article', 'https://example.test/newsletter/unsubscribe/already-sent-token?signature=original'] as $destination) {
            $url = URL::signedRoute('mailTracker_n', ['h' => 'already-sent-hash', 'l' => $destination]);
            expect(parse_url($url, PHP_URL_PATH))->toBe('/published-tracking/n');
            $this->get($url)->assertRedirect($destination);
        }

        expect(Route::has('mailTracker_Index'))->toBeFalse();
        Route::get('/', static fn (): string => 'Published host homepage');
        $this->get('/')->assertOk()->assertSee('Published host homepage');
    } finally {
        Route::setRoutes($routes);
    }
});
