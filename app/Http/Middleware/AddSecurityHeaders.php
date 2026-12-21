<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Add the browser protections every response should have, leaving a header the response already set.
 * The Content-Security-Policy only covers framing, the base URL, and plugins: a script policy needs
 * a nonce on every inline script and depends on the third parties a project loads.
 */
class AddSecurityHeaders
{
    private const array HEADERS = [
        'Content-Security-Policy' => "base-uri 'self'; frame-ancestors 'none'; object-src 'none'",
        'Permissions-Policy' => 'camera=(), geolocation=(), microphone=()',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
    ];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = self::HEADERS;

        // Browsers remember this and refuse plain HTTP for the host, so it covers this host only,
        // for a year. Subdomains and preloading are for the project to opt into.
        if ($request->isSecure() && app()->isProduction()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
