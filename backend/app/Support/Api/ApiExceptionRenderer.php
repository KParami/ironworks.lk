<?php

namespace App\Support\Api;

use App\Http\Middleware\AssignRequestId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * One error envelope for every API failure (API-06, TECH3-03, docs/api/openapi Error schema):
 *
 *   {"error": {"code": "machine.code", "message": "localized text", "request_id": "...", "fields": {...}}}
 *
 * Stack traces, SQL and exception class names are never returned, even in debug mode.
 * Unexpected exceptions are still reported to the log by Laravel's handler.
 */
final class ApiExceptionRenderer
{
    public static function render(Throwable $e, Request $request): JsonResponse
    {
        [$status, $code, $fields] = self::classify($e);

        $error = [
            'code' => $code,
            'message' => self::message($code, $status),
            'request_id' => AssignRequestId::current($request),
        ];
        if ($fields !== null) {
            $error['fields'] = $fields;
        }

        $response = new JsonResponse(['error' => $error], $status);

        if ($e instanceof ThrottleRequestsException || ($e instanceof HttpExceptionInterface && $status === 429)) {
            foreach (['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'] as $h) {
                $value = $e->getHeaders()[$h] ?? null;
                if ($value !== null) {
                    $response->headers->set($h, (string) $value);
                }
            }
        }
        if ($e instanceof MethodNotAllowedHttpException) {
            $allow = $e->getHeaders()['Allow'] ?? null;
            if ($allow !== null) {
                $response->headers->set('Allow', (string) $allow);
            }
        }

        return $response;
    }

    /** @return array{0:int,1:string,2:array<string,list<string>>|null} */
    private static function classify(Throwable $e): array
    {
        return match (true) {
            $e instanceof ValidationException => [422, 'validation.failed', $e->errors()],
            $e instanceof AuthenticationException => [401, 'auth.unauthenticated', null],
            $e instanceof AuthorizationException,
            $e instanceof AccessDeniedHttpException => [403, 'auth.forbidden', null],
            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException => [404, 'not_found', null],
            $e instanceof MethodNotAllowedHttpException => [405, 'method_not_allowed', null],
            $e instanceof ThrottleRequestsException => [429, 'rate_limited', null],
            $e instanceof DomainException => [$e->status, $e->errorCode, null],
            $e instanceof HttpExceptionInterface => [$e->getStatusCode(), self::httpCode($e->getStatusCode()), null],
            default => [500, 'server.error', null],
        };
    }

    private static function httpCode(int $status): string
    {
        return match ($status) {
            400 => 'bad_request',
            401 => 'auth.unauthenticated',
            403 => 'auth.forbidden',
            404 => 'not_found',
            409 => 'conflict',
            413 => 'payload_too_large',
            415 => 'unsupported_media_type',
            429 => 'rate_limited',
            503 => 'service_unavailable',
            default => $status >= 500 ? 'server.error' : 'http.'.$status,
        };
    }

    private static function message(string $code, int $status): string
    {
        $key = 'errors.'.$code;
        $text = __($key);
        if ($text !== $key) {
            return $text;
        }

        return $status >= 500 ? __('errors.server.error') : __('errors.generic');
    }
}
