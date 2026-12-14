<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser security headers (SEC-03, SAFE3-02).
 *
 * HSTS is sent only over HTTPS and only when enabled in config, because a wrong HSTS
 * setting is hard to undo (enable after TLS is verified on the host).
 * A full Content-Security-Policy for the web pages is added with the first Blade screens (IW-050).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if ($request->is('api', 'api/*')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; frame-ancestors 'none'";
            // The API is for the app and the website, never for search engines (IW-103).
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }

        if ($request->isSecure() && config('ironworks.security.hsts_enabled')) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // API responses may contain personal data: never let shared caches keep them,
        // unless a controller deliberately marked the response public (e.g. /config).
        if ($request->is('api', 'api/*') && ! str_contains((string) $response->headers->get('Cache-Control'), 'public')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        // Never advertise server software versions.
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
