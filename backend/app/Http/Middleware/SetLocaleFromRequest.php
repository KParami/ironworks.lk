<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chooses en / si / ta for messages (LOC-01, TR5-01, BR-05).
 *
 * Order: explicit ?lang= (web links) → Accept-Language header → default "en".
 * The authenticated user's saved preference is applied later by the identity module (IW-010).
 */
class SetLocaleFromRequest
{
    public const SUPPORTED = ['en', 'si', 'ta'];

    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($this->resolve($request));

        $response = $next($request);
        $response->headers->set('Content-Language', App::getLocale());

        return $response;
    }

    private function resolve(Request $request): string
    {
        $query = strtolower((string) $request->query('lang', ''));
        if (in_array($query, self::SUPPORTED, true)) {
            return $query;
        }

        $preferred = $request->getPreferredLanguage(self::SUPPORTED);
        if ($preferred !== null) {
            $base = strtolower(substr($preferred, 0, 2));
            if (in_array($base, self::SUPPORTED, true)) {
                return $base;
            }
        }

        return 'en';
    }
}
