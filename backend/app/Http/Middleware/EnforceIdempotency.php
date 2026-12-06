<?php

namespace App\Http\Middleware;

use App\Support\Api\DomainException;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency-Key for mutations that must not happen twice (API-07, TECH3-03, INT-02).
 *
 * - Key required (16–64 chars, letters/digits/_/-), scoped to the signed-in user, valid 24 hours.
 * - Same key + same route + same body → the original response is replayed (header Idempotent-Replayed).
 * - Same key with a different body or route → 409 idempotency.key_reused.
 * - Same key while the first request is still running → 409 idempotency.in_progress.
 * - Failed requests (exceptions, 5xx) are not stored, so the client may retry with the same key.
 * Use on routes: ->middleware('idempotent') (after auth:api).
 */
class EnforceIdempotency
{
    public const HEADER = 'Idempotency-Key';

    private const TTL_HOURS = 24;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            throw new DomainException('auth.unauthenticated', 401);
        }

        $key = (string) $request->headers->get(self::HEADER, '');
        if (preg_match('/^[A-Za-z0-9_-]{16,64}$/', $key) !== 1) {
            throw new DomainException('idempotency.key_required', 400);
        }

        $route = (string) ($request->route()?->getName() ?? $request->path());
        $hash = hash('sha256', $request->method().'|'.$route.'|'.$this->canonicalBody($request));

        $row = $this->claim($user->id, $key, $route, $hash);
        if ($row instanceof Response) {
            return $row;
        }

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            // Nothing was committed by a failed request: release the key so a retry runs again.
            DB::table('idempotency_keys')->where('id', $row)->delete();
            throw $e;
        }

        if ($response->getStatusCode() >= 500) {
            DB::table('idempotency_keys')->where('id', $row)->delete();
        } else {
            DB::table('idempotency_keys')->where('id', $row)->update([
                'status_code' => $response->getStatusCode(),
                'response_body' => (string) $response->getContent(),
                'completed_at' => now(),
            ]);
        }

        return $response;
    }

    /** @return string|Response the claimed row id, or a response to return immediately */
    private function claim(string $userId, string $key, string $route, string $hash): string|Response
    {
        $id = (string) Str::uuid7();
        try {
            DB::transaction(fn () => DB::table('idempotency_keys')->insert([
                'id' => $id, 'user_id' => $userId, 'idempotency_key' => $key, 'route' => $route,
                'request_hash' => $hash, 'created_at' => now(),
            ]));

            return $id;
        } catch (UniqueConstraintViolationException) {
            $existing = DB::table('idempotency_keys')->where('user_id', $userId)->where('idempotency_key', $key)->first();
        }

        if ($existing === null || now()->subHours(self::TTL_HOURS)->gt($existing->created_at)) {
            // Expired (or just deleted after a failure): start again with this key.
            DB::table('idempotency_keys')->where('user_id', $userId)->where('idempotency_key', $key)->delete();

            return $this->claim($userId, $key, $route, $hash);
        }
        if ($existing->route !== $route || ! hash_equals($existing->request_hash, $hash)) {
            throw new DomainException('idempotency.key_reused', 409);
        }
        if ($existing->completed_at === null) {
            throw new DomainException('idempotency.in_progress', 409);
        }

        $body = (string) $existing->response_body;
        $replay = $body === ''
            ? new Response('', (int) $existing->status_code)
            : new JsonResponse(json_decode($body, true), (int) $existing->status_code);
        $replay->headers->set('Idempotent-Replayed', 'true');

        return $replay;
    }

    private function canonicalBody(Request $request): string
    {
        $data = $request->json()->all();
        $sort = function (&$value) use (&$sort) {
            if (is_array($value)) {
                ksort($value);
                foreach ($value as &$v) {
                    $sort($v);
                }
            }
        };
        $sort($data);

        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    }
}
