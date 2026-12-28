<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support;

use Capell\Core\Models\SiteDomain;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Keeps a link in an account email on one of the installation's own addresses. Admin has a service
 * for this. With a release of Admin from before it, a link on an address that is neither APP_URL, a
 * panel's domain, the domain of the application's own account pages nor an active site domain moves to
 * APP_URL here.
 */
final class AccountEmailLink
{
    private const string ADMIN_SERVICE = 'Capell\\Admin\\Support\\Auth\\AccountLinkAddress';

    /** A link that PHP and every browser read the same way: only a host and a port before the path. */
    private const string PLAIN_LINK = '~^(?<scheme>[Hh][Tt][Tt][Pp][Ss]?)://(?<host>\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9._-]+)(?::(?<port>[0-9]{1,5}))?(?<path>(?:/[^\x00-\x1f\x7f\\\\?#]*)?)(?:\?(?<query>[^\x00-\x1f\x7f#]*))?(?:#[^\x00-\x1f\x7f]*)?$~uD';

    public static function trusted(string $url): string
    {
        if (class_exists(self::ADMIN_SERVICE)) {
            $service = resolve(self::ADMIN_SERVICE);
            $trusted = is_object($service) && method_exists($service, 'trusted') ? $service->trusted($url) : null;

            if (is_string($trusted)) {
                return $trusted;
            }
        }

        if (preg_match(self::PLAIN_LINK, $url, $parts, PREG_UNMATCHED_AS_NULL) !== 1 || (int) $parts['port'] > 65535) {
            return self::rebuilt($url);
        }

        $port = (int) $parts['port'];
        $usual = in_array($port, [0, self::defaultPort((string) $parts['scheme'])], true);

        return self::isKnown(strtolower((string) $parts['host']), $usual ? null : $port)
            ? $url
            : self::moved($url, (string) $parts['path'], (string) $parts['query']);
    }

    private static function isKnown(string $host, ?int $port): bool
    {
        $application = parse_url(self::applicationUrl());
        $applicationHost = is_array($application) ? strtolower($application['host'] ?? '') : '';
        $applicationPort = is_array($application) ? ($application['port'] ?? null) : null;

        // Only the computer itself can open localhost, whichever port it uses.
        if ($port !== null && $port !== $applicationPort && ! ($host === 'localhost' && $applicationHost === 'localhost')) {
            return false;
        }

        if ($host === $applicationHost) {
            return true;
        }

        foreach (Filament::getPanels() as $panel) {
            if (in_array($host, array_map(strtolower(...), $panel->getDomains()), true)) {
                return true;
            }
        }

        // An application can serve its own account pages on a domain it writes in its routes.
        foreach (['password.reset', 'verification.verify'] as $page) {
            $domain = Route::getRoutes()->getByName($page)?->getDomain();

            if (is_string($domain) && ! str_contains($domain, '{') && strtolower($domain) === $host) {
                return true;
            }
        }

        try {
            return SiteDomain::query()->enabled()->where('domain', $host)->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /** Everything behind the host, on APP_URL. A signature stays as it is, so it is not good for the new address. */
    private static function rebuilt(string $url): string
    {
        $url = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', '', $url));
        $behindHost = (string) preg_replace('~^(?:[a-z][a-z0-9+.-]*:[/\\\\]*|[/\\\\]{2,})[^/?#]*~i', '', $url);
        [$address] = explode('#', $behindHost, 2);
        [$path, $query] = [...explode('?', $address, 2), ''];

        if ($path !== '' && $path[0] !== '/') {
            $path = '/' . $path;
        }

        return self::onApplicationUrl($path) . ($query === '' ? '' : '?' . $query);
    }

    private static function onApplicationUrl(string $path): string
    {
        $base = self::applicationUrl();
        $folder = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
        $origin = $folder === '' ? $base : substr($base, 0, -strlen($folder));

        return $origin . ($folder === '' || $path === $folder || str_starts_with($path, $folder . '/') ? $path : $folder . $path);
    }

    /** A signature covers the whole address, so a moved link is signed again when the first signature was good. */
    private static function moved(string $from, string $path, string $query): string
    {
        $moved = self::onApplicationUrl($path);

        if ($query === '' || ! URL::hasCorrectSignature(Request::create($from))) {
            return $moved . ($query === '' ? '' : '?' . $query);
        }

        $unsigned = rtrim($moved . '?' . implode('&', array_filter(
            explode('&', $query),
            static fn (string $parameter): bool => ! str_starts_with($parameter, 'signature='),
        )), '?');

        return $unsigned . (str_contains($unsigned, '?') ? '&' : '?')
            . 'signature=' . hash_hmac('sha256', $unsigned, Config::string('app.key'));
    }

    private static function applicationUrl(): string
    {
        $url = config('app.url');
        $parts = is_string($url) ? parse_url(trim($url)) : false;

        if (! is_array($parts) || ! isset($parts['host']) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return 'http://localhost';
        }

        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? null;

        // A browser sends the host in lower case and leaves the usual port out, and a signature covers both.
        return $scheme . '://' . strtolower($parts['host'])
            . ($port === null || $port === self::defaultPort($scheme) ? '' : ':' . $port)
            . rtrim($parts['path'] ?? '', '/');
    }

    private static function defaultPort(string $scheme): int
    {
        return strtolower($scheme) === 'https' ? 443 : 80;
    }
}
