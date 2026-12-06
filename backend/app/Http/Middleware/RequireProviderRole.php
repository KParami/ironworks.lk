<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Models\ActorRole;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `provider` / `provider:setup` — Service Provider Mode endpoints (ADR-017). Runs after `actor`.
 * The app's mode is never trusted: the selected actor must hold an *active* provider-family role
 * (or, with `:setup`, a pending one for onboarding/verification screens). Optional role list:
 * `provider:active,SERVICE_PROVIDER,TOOL_RENTAL_PROVIDER`.
 */
class RequireProviderRole
{
    public function handle(Request $request, Closure $next, string $level = 'active', string ...$roles): Response
    {
        $ctx = $request->attributes->get(ActorContext::class);
        if (! $ctx instanceof ActorContext) {
            throw new DomainException('actor.required', 400);
        }
        $allowed = $level === 'setup'
            ? [ActorRole::STATUS_ACTIVE, ActorRole::STATUS_PENDING_VERIFICATION]
            : [ActorRole::STATUS_ACTIVE];
        $ok = $ctx->actor->roles()->get()->contains(fn (ActorRole $r) => $r->role->isProviderFamily()
            && in_array($r->status, $allowed, true)
            && ($roles === [] || in_array($r->role->value, $roles, true)));
        if (! $ok) {
            throw new DomainException('provider.required', 403);
        }

        return $next($request);
    }
}
