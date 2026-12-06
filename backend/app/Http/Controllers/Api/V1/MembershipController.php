<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\MembershipService;
use App\Http\Controllers\Controller;
use App\Http\Resources\MembershipResource;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Invitations and membership changes (FR-ID-04). Rules live in MembershipService. */
class MembershipController extends Controller
{
    public function myInvitations(Request $request): JsonResponse
    {
        $invites = Membership::with('organization')
            ->where('user_id', $request->user()->id)
            ->where('status', Membership::STATUS_INVITED)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Membership $m) => [
                'membership_id' => $m->id,
                'organization_id' => $m->organization_id,
                'organization_name' => $m->organization->displayName(),
                'org_role' => $m->org_role->value,
                'invited_at' => $m->created_at?->toIso8601ZuluString(),
            ]);

        return response()->json(['data' => $invites]);
    }

    public function accept(Request $request, string $membershipId, MembershipService $members): MembershipResource
    {
        $membership = Membership::find($membershipId) ?? throw new DomainException('not_found', 404);

        return new MembershipResource($members->accept($request->user(), $membership)->load('user.profile'));
    }

    public function update(Request $request, string $membershipId, MembershipService $members): MembershipResource
    {
        $membership = $this->visible($request->user(), $membershipId);
        $data = $request->validate(['org_role' => ['required', Rule::enum(OrgRole::class)]]);

        return new MembershipResource($members->changeRole($request->user(), $membership, OrgRole::from($data['org_role']))->load('user.profile'));
    }

    public function destroy(Request $request, string $membershipId, MembershipService $members): Response
    {
        $members->revoke($request->user(), $this->visible($request->user(), $membershipId));

        return response()->noContent();
    }

    /** Visible to the member themself and to active members of the same business; 404 otherwise. */
    private function visible(User $user, string $membershipId): Membership
    {
        $membership = Membership::find($membershipId);
        $allowed = $membership !== null && (
            $membership->user_id === $user->id
            || Membership::where('organization_id', $membership->organization_id)->where('user_id', $user->id)
                ->where('status', Membership::STATUS_ACTIVE)->exists()
        );
        if (! $allowed) {
            throw new DomainException('not_found', 404);
        }

        return $membership;
    }
}
