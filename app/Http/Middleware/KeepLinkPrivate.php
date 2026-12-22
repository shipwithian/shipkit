<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For a page whose address is its key, such as an invite: no copy is stored, no search engine lists
 * it, and no other site learns the address from a followed link. `bootstrap/app.php` puts it outside
 * the throttle, so a throttled answer carries the same headers.
 */
class KeepLinkPrivate
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
