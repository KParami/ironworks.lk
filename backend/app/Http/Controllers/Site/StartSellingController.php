<?php

namespace App\Http\Controllers\Site;

use App\Domain\Config\Services\FeatureGate;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Identity\Services\RoleService;
use App\Domain\Portal\Support\PortalRoles;
use App\Http\Controllers\Controller;
use App\Http\Middleware\PortalActor;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Start selling on the website (IW-051j): pick a profile (yourself or a business you may manage) and add a selling role.
 * Same RoleService as the app: roles that publish offers start as "being checked" and work in My business while
 * staff verify them; documents for verification are added in the app (uploads are scanned, OD-12). Only roles whose
 * module is switched on for providers are offered. A suspended account or profile cannot add roles.
 */
class StartSellingController extends Controller
{
    public function __construct(private readonly ActorAccess $access) {}

    public function show(Request $request): View
    {
        $user = $this->session($request)->user;
        $profiles = $this->access->actorsFor($user)->load(['roles', 'organization'])
            ->filter(fn (Actor $a) => $this->access->can($user, $a, OrgAbility::ActivateRoles))
            ->map(fn (Actor $a) => [
                'id' => $a->id,
                'name' => $a->owner_type === OwnerType::Organization ? $a->organization->displayName() : ($user->profile?->display_name ?? __('site.pt_personal')),
                'business' => $a->owner_type === OwnerType::Organization,
                'suspended' => $a->isSuspended(),
                'roles' => collect($this->offered($a))->map(fn (Role $r) => [
                    'role' => $r->value,
                    'status' => $a->roles->first(fn (ActorRole $x) => $x->role === $r)?->status,
                ])->all(),
            ])->values();

        return view('site.portal.start', ['profiles' => $profiles, 'userActive' => $user->isActive()]);
    }

    public function add(Request $request, RoleService $roles): RedirectResponse
    {
        $user = $this->session($request)->user;
        $d = $request->validate(['actor_id' => ['required', 'uuid'], 'role' => ['required', Rule::in(array_map(fn (Role $r) => $r->value, PortalRoles::ROLES))]]);
        $actor = Actor::query()->find($d['actor_id']);
        // Someone else's profile and a business where this person may not add roles look the same.
        abort_if($actor === null || ! $this->access->canActAs($user, $actor) || ! $this->access->can($user, $actor, OrgAbility::ActivateRoles), 404);
        $role = Role::from($d['role']);
        if (! in_array($role, $this->offered($actor), true)) {
            abort(404); // module off or not allowed for this kind of profile
        }
        if (! $user->isActive() || $actor->isSuspended()) {
            return back()->with('status', __('site.pt_read_only'));
        }
        try {
            $added = $roles->activate($user, $actor, $role);
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return back()->withErrors(['form' => __('errors.'.$e->errorCode)]);
        }
        $request->session()->put(PortalActor::SESSION_KEY, $actor->id);

        return redirect()->route('site.portal.home')->with('status', $added->status === ActorRole::STATUS_ACTIVE
            ? __('site.ss_added_active') : __('site.ss_added_pending'));
    }

    /** @return list<Role> selling roles this profile may add now */
    private function offered(Actor $actor): array
    {
        $gate = app(FeatureGate::class);

        return array_values(array_filter(PortalRoles::ROLES, fn (Role $r) => $r->allowedFor($actor->owner_type)
            && $gate->enabled(PortalRoles::MODULE[$r->value], 'provider')));
    }

    private function session(Request $request): AuthSession
    {
        return $request->attributes->get(AuthSession::class);
    }
}
