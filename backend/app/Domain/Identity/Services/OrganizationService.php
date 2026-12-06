<?php

namespace App\Domain\Identity\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\DB;

/** Businesses (FR-ID-02). The creator becomes the first owner. */
class OrganizationService
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @param  array{legal_name:string, trading_name?:?string, business_type:string, br_number?:?string, website?:?string}  $data
     */
    public function create(User $creator, array $data): Organization
    {
        if (! $creator->isActive()) {
            throw new DomainException($creator->inactiveErrorCode(), 403);
        }

        return DB::transaction(function () use ($creator, $data) {
            $org = Organization::create([
                'legal_name' => trim($data['legal_name']),
                'trading_name' => isset($data['trading_name']) ? trim((string) $data['trading_name']) : null,
                'business_type' => $data['business_type'],
                'br_number' => $data['br_number'] ?? null,
                'website' => $data['website'] ?? null,
                'status' => 'active',
            ]);

            Membership::create([
                'user_id' => $creator->id,
                'organization_id' => $org->id,
                'org_role' => OrgRole::Owner,
                'status' => Membership::STATUS_ACTIVE,
                'accepted_at' => now(),
            ]);

            $actor = Actor::create(['owner_type' => OwnerType::Organization, 'organization_id' => $org->id]);
            ActorRole::create([
                'actor_id' => $actor->id,
                'role' => Role::Customer,
                'status' => ActorRole::STATUS_ACTIVE,
                'activated_at' => now(),
            ]);
            $this->audit->record('organization.created', $creator, $org, ['business_type' => $org->business_type]);

            return $org;
        });
    }
}
