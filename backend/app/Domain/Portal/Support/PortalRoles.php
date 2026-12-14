<?php

namespace App\Domain\Portal\Support;

use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use Illuminate\Support\Collection;

/**
 * Who may use the seller portal on the website (IW-051a, SUR-04): a profile holding at least one selling role that is
 * active or still being checked. Derived from roles only; every page and every action still checks the role itself.
 */
final class PortalRoles
{
    /** Order shown on the dashboard. WORKER is a job-seeker role and stays on the customer side (/my-worker-profile). */
    public const ROLES = [Role::ServiceProvider, Role::MaterialSupplier, Role::ToolRentalProvider, Role::LabourProvider,
        Role::PropertyProvider, Role::Employer, Role::Advertiser];

    /** Module switch behind each role (ConfigRegistry::MODULES), checked for the provider side. */
    public const MODULE = ['SERVICE_PROVIDER' => 'jobs', 'MATERIAL_SUPPLIER' => 'materials', 'TOOL_RENTAL_PROVIDER' => 'rentals',
        'LABOUR_PROVIDER' => 'labour', 'PROPERTY_PROVIDER' => 'property', 'EMPLOYER' => 'employment', 'ADVERTISER' => 'advertising'];

    /** @return list<array{role: string, status: string}> selling roles of this profile that are active or being checked */
    public static function of(Actor $actor): array
    {
        $roles = $actor->relationLoaded('roles') ? $actor->roles : $actor->roles()->get();
        $out = [];
        foreach (self::ROLES as $want) {
            $r = $roles->first(fn (ActorRole $x) => $x->role === $want
                && in_array($x->status, [ActorRole::STATUS_ACTIVE, ActorRole::STATUS_PENDING_VERIFICATION], true));
            if ($r !== null) {
                $out[] = ['role' => $want->value, 'status' => $r->status];
            }
        }

        return $out;
    }

    /** @return Collection<int, Actor> profiles of this user that can open the portal */
    public static function actorsFor(User $user): Collection
    {
        return app(ActorAccess::class)->actorsFor($user)->load(['roles', 'organization'])
            ->filter(fn (Actor $a) => self::of($a) !== [])->values();
    }
}
