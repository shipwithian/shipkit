<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Route;

/**
 * The optional split between the public site and the signed-in app.
 *
 * When `PUBLIC_DOMAIN` and `APP_DOMAIN` name two different hosts, the landing page and the public
 * MCP server answer on the public domain, and sign-in, the app, the API, and the signed-in MCP
 * server answer on the app domain. When either is unset, or both are the same, everything shares
 * one host and every method here behaves as if there were no split.
 */
final class AppDomains
{
    public static function isSplit(): bool
    {
        $public = self::configuredDomain('app.public_domain');
        $app = self::configuredDomain('app.app_domain');

        return $public !== null && $app !== null && $public !== $app;
    }

    public static function publicDomain(): ?string
    {
        return self::isSplit() ? self::configuredDomain('app.public_domain') : null;
    }

    public static function appDomain(): ?string
    {
        return self::isSplit() ? self::configuredDomain('app.app_domain') : null;
    }

    /**
     * Register routes on the domain when the app is split, or on every host when it is not.
     */
    public static function group(?string $domain, Closure $routes): void
    {
        if ($domain === null) {
            $routes();

            return;
        }

        Route::domain($domain)->group($routes);
    }

    public static function publicUrl(string $path = '/'): string
    {
        return self::urlOn(self::publicDomain(), $path);
    }

    public static function appUrl(string $path = '/'): string
    {
        return self::urlOn(self::appDomain(), $path);
    }

    private static function configuredDomain(string $key): ?string
    {
        $value = config($key);

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    /**
     * An absolute URL on the domain, keeping APP_URL's scheme and port, or `url()` without a domain.
     */
    private static function urlOn(?string $domain, string $path): string
    {
        if ($domain === null) {
            return url($path);
        }

        $appUrl = (string) config('app.url', 'http://localhost');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME);
        $port = parse_url($appUrl, PHP_URL_PORT);
        $path = '/'.ltrim($path, '/');

        return (is_string($scheme) && $scheme !== '' ? $scheme : 'https').'://'.$domain
            .(is_int($port) ? ':'.$port : '')
            .($path === '/' ? '' : $path);
    }
}
