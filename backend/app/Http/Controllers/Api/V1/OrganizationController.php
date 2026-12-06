<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\MembershipService;
use App\Domain\Identity\Services\OrganizationService;
use App\Http\Controllers\Controller;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\OrganizationResource;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Business accounts and their members (FR-ID-02, FR-ID-04). Non-members always get 404. */
class OrganizationController extends Controller
{
    public function store(Request $request, OrganizationService $orgs): JsonResponse
    {
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'min:2', 'max:160'],
            'trading_name' => ['nullable', 'string', 'max:160'],
            'business_type' => ['required', Rule::in(['sole_proprietor', 'partnership', 'private_company', 'public_company', 'other'])],
            'br_number' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url:https,http', 'max:255'],
        ]);
        $user = $request->user();
        $org = $orgs->create($user, $data);

        return (new OrganizationResource($org, $this->activeMembership($user, $org)))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $organizationId): OrganizationResource
    {
        [$org, $mine] = $this->visible($request->user(), $organizationId);

        return new OrganizationResource($org, $mine);
    }

    public function members(Request $request, string $organizationId): JsonResponse
    {
        [$org] = $this->visible($request->user(), $organizationId);
        $members = Membership::with('user.profile')
            ->where('organization_id', $org->id)
            ->whereIn('status', [Membership::STATUS_ACTIVE, Membership::STATUS_INVITED])
            ->orderBy('created_at')
            ->get();

        return response()->json(['data' => MembershipResource::collection($members)->resolve($request)]);
    }

    public function invite(Request $request, string $organizationId, MembershipService $members): JsonResponse
    {
        [$org] = $this->visible($request->user(), $organizationId);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'org_role' => ['required', Rule::enum(OrgRole::class)],
        ]);
        $members->inviteByPhone($request->user(), $org, $data['phone'], OrgRole::from($data['org_role']));

        return response()->json(['status' => 'accepted'], 202);
    }

    /** @return array{0: Organization, 1: Membership} */
    private function visible(User $user, string $organizationId): array
    {
        $org = Organization::find($organizationId);
        $mine = $org ? $this->activeMembership($user, $org) : null;
        if ($org === null || $mine === null) {
            throw new DomainException('not_found', 404);
        }

        return [$org, $mine];
    }

    private function activeMembership(User $user, Organization $org): ?Membership
    {
        return Membership::where('organization_id', $org->id)->where('user_id', $user->id)
            ->where('status', Membership::STATUS_ACTIVE)->first();
    }
}
