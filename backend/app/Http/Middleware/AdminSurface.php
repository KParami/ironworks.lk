<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies to every request on the admin host (SUR-03):
 * - its own session cookie (never shared with the public site), SameSite=Strict, host-only;
 * - strict Content-Security-Policy with a per-request nonce for the inline stylesheet;
 * - no caching and no search indexing.
 * Runs as global middleware so the session settings are in place before the session starts.
 */
class AdminSurface
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! self::isAdminHost($request)) {
            return $next($request);
        }

        config([
            'session.cookie' => 'iw_admin_session',
            'session.same_site' => 'strict',
            'session.expire_on_close' => true,
            'session.domain' => null, // host-only cookie: never sent to ironworks.lk or portal.
            'session.lifetime' => (int) config('ironworks.staff.idle_minutes'),
            'session.secure' => ! app()->environment(['local', 'testing']) ? true : config('session.secure'),
        ]);

        // The store may already exist; give it the admin cookie name before the session starts.
        app('session')->driver()->setName('iw_admin_session');

        $nonce = base64_encode(random_bytes(16));
        View::share('cspNonce', $nonce);

        $response = $next($request);

        $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'; font-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    public static function isAdminHost(Request $request): bool
    {
        return strcasecmp($request->getHost(), (string) config('ironworks.hosts.admin')) === 0;
    }
}
