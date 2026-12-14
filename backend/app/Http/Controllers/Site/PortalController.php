<?php

namespace App\Http\Controllers\Site;

use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Portal\Services\PortalDashboard;
use App\Domain\Portal\Support\PortalRoles;
use App\Http\Controllers\Controller;
use App\Http\Middleware\PortalActor;
use App\Support\ActorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Seller portal core on the website (IW-051a, SUR-04; ADD-92): choose which profile to work as, then a dashboard with a
 * section per selling role. Work pages per module follow in IW-051b–h. Never indexed (SeoService) and never cached.
 */
class PortalController extends Controller
{
    public function choose(Request $request): View
    {
        $user = $this->session($request)->user;
        $current = $request->session()->get(PortalActor::SESSION_KEY);
        $profiles = PortalRoles::actorsFor($user)->map(fn (Actor $a) => [
            'id' => $a->id,
            'name' => $this->name($a),
            'business' => $a->owner_type === OwnerType::Organization,
            'roles' => PortalRoles::of($a),
            'suspended' => $a->isSuspended(),
            'current' => $a->id === $current,
        ]);

        return view('site.portal.choose', ['profiles' => $profiles]);
    }

    public function select(Request $request, ActorAccess $access): RedirectResponse
    {
        $data = $request->validate(['actor_id' => ['required', 'uuid']]);
        $user = $this->session($request)->user;
        $actor = Actor::query()->with('roles')->find($data['actor_id']);
        // Someone else's profile, an unknown one and one without a selling role all look the same.
        abort_if($actor === null || ! $access->canActAs($user, $actor) || PortalRoles::of($actor) === [], 404);
        $request->session()->put(PortalActor::SESSION_KEY, $actor->id);
        $request->session()->regenerateToken();

        return redirect()->route('site.portal.home');
    }

    public function home(Request $request, PortalDashboard $dashboard): View
    {
        /** @var ActorContext $ctx */
        $ctx = $request->attributes->get(ActorContext::class);

        return view('site.portal.home', [
            'profileName' => $this->name($ctx->actor),
            'business' => $ctx->actor->owner_type === OwnerType::Organization,
            'suspended' => $ctx->actor->isSuspended() || ! $ctx->user->isActive(),
            'sections' => $dashboard->sections($ctx->user, $ctx->actor),
            'unpaid' => $dashboard->unpaidInvoices($ctx->user, $ctx->actor),
            'otherProfiles' => PortalRoles::actorsFor($ctx->user)->count() > 1,
        ]);
    }

    private function session(Request $request): AuthSession
    {
        return $request->attributes->get(AuthSession::class);
    }

    private function name(Actor $a): string
    {
        return $a->owner_type === OwnerType::Organization
            ? $a->organization->displayName()
            : ($a->user?->profile?->display_name ?? __('site.pt_personal'));
    }
}
