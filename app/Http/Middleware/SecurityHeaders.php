<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security headers on every page and API answer, and no PHP version in the response.
 *
 *  - Strict-Transport-Security: browsers use HTTPS only for this site (sent on HTTPS requests only).
 *  - X-Content-Type-Options: a file is never treated as another type than the one the server says.
 *  - X-Frame-Options: other websites cannot show our pages inside a frame (click-jacking).
 *  - Referrer-Policy: other sites only learn our domain, not the full page address.
 *  - Permissions-Policy: pages cannot ask for the camera, microphone, location or payment APIs.
 *
 * A header a page already sets itself is left as it is. There is no Content-Security-Policy here on purpose:
 * the pages use inline scripts and outside fonts, and a strict policy would need a careful rollout.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $set = fn (string $name, string $value) => $response->headers->has($name) ?: $response->headers->set($name, $value);

        if ($request->isSecure()) {
            $set('Strict-Transport-Security', 'max-age=15552000');
        }
        $set('X-Content-Type-Options', 'nosniff');
        $set('X-Frame-Options', 'SAMEORIGIN');
        $set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        // PHP adds this itself at the end; asking it to drop the header hides the PHP version.
        header_remove('X-Powered-By');
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
