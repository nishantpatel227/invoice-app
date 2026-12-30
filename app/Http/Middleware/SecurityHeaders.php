<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Browser protections every page gets: no framing, no MIME sniffing, a strict referrer. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // No page reads a list from its address; one typed by hand (?q[]=x) used to crash the lists
        $request->query->replace(array_filter($request->query->all(), fn ($value) => ! is_array($value)));

        $response = $next($request);
        header_remove('X-Powered-By'); // the PHP version

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Files set a stricter one. shortcut: scripts aren't limited here, add script-src with nonces if a page ever shows people's own HTML
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'");
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
