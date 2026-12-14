<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Portal\Support\PortalRoles;
use App\Support\ActorContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seller portal pages (IW-051a, SUR-04). Runs after `site` and `site.auth`. The chosen profile is kept in the website
 * session but is never trusted: on every request the person must still be allowed to act as it (own profile, or an
 * active member of the business) and it must still hold a selling role. Otherwise the choice is dropped and the person
 * is sent to choose again. Suspended accounts/profiles keep read access (FR-ID-08) but cannot change anything.
 */
class PortalActor
{
    public const SESSION_KEY = 'portal.actor_id';

    public function __construct(private readonly ActorAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var AuthSession $session */
        $session = $request->attributes->get(AuthSession::class);
        $user = $session->user;

        $id = $request->session()->get(self::SESSION_KEY);
        $actor = is_string($id) ? Actor::query()->with(['roles', 'organization'])->find($id) : null;
        if ($actor === null || ! $this->access->canActAs($user, $actor) || PortalRoles::of($actor) === []) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('site.portal.choose');
        }
        if (! $request->isMethodSafe() && (! $user->isActive() || $actor->isSuspended())) {
            return back()->with('status', __('site.pt_read_only'));
        }

        $ctx = new ActorContext($user, $actor, $this->access->membershipFor($user, $actor));
        $request->attributes->set(ActorContext::class, $ctx);
        app()->instance(ActorContext::class, $ctx);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
