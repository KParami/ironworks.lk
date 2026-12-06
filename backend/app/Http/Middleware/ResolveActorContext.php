<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Services\ActorAccess;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads X-Actor-Id and checks the signed-in user may act as that actor (INT-01, SEC-02, T-04).
 *
 * Usage on routes: ->middleware('actor')  or  ->middleware('actor:allow-suspended')
 * for routes suspended accounts must still reach (existing obligations, support, appeals — FR-ID-08).
 * Unknown actor and someone else's actor both return 404, so IDs cannot be probed.
 */
class ResolveActorContext
{
    public const HEADER = 'X-Actor-Id';

    public function __construct(private readonly ActorAccess $access) {}

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $user = $request->user();
        if ($user === null) {
            throw new DomainException('auth.unauthenticated', 401);
        }

        $actorId = (string) $request->headers->get(self::HEADER, '');
        if (! Str::isUuid($actorId)) {
            throw new DomainException('actor.required', 400);
        }

        $actor = Actor::find($actorId);
        if ($actor === null || ! $this->access->canActAs($user, $actor)) {
            throw new DomainException('actor.not_found', 404);
        }

        $mutating = ! $request->isMethodSafe();
        if ($mutating && $mode !== 'allow-suspended') {
            if (! $user->isActive()) {
                throw new DomainException($user->inactiveErrorCode(), 403);
            }
            if ($actor->isSuspended()) {
                throw new DomainException('actor.suspended', 403);
            }
        }

        $context = new ActorContext($user, $actor, $this->access->membershipFor($user, $actor));
        $request->attributes->set(ActorContext::class, $context);
        app()->instance(ActorContext::class, $context);

        return $next($request);
    }
}
