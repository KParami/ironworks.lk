<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Correlation ID for every request (API-06, TECH3-03).
 *
 * A client may send X-Request-Id; it is accepted only if it is a short, safe token,
 * otherwise a new UUID is generated. The ID is added to the log context and echoed
 * back in the response header so support can trace a problem without personal data.
 */
class AssignRequestId
{
    public const HEADER = 'X-Request-Id';

    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->headers->get(self::HEADER, '');
        $id = preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming) === 1
            ? $incoming
            : (string) Str::uuid();

        $request->attributes->set('request_id', $id);
        $request->headers->set(self::HEADER, $id);
        Context::add('request_id', $id);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }

    public static function current(?Request $request = null): string
    {
        $request ??= request();

        return (string) ($request->attributes->get('request_id') ?? $request->headers->get(self::HEADER) ?? '');
    }
}
