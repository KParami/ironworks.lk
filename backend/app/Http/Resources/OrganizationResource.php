<?php

namespace App\Http\Resources;

use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Private business view for members. The BR number itself is never returned (FR-ID-06). */
class OrganizationResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(Organization $resource, private readonly ?Membership $mine = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $org = $this->resource;

        return [
            'id' => $org->id,
            'actor_id' => $org->actor?->id,
            'legal_name' => $org->legal_name,
            'trading_name' => $org->trading_name,
            'business_type' => $org->business_type,
            'website' => $org->website,
            'status' => $org->status,
            'my_role' => $this->mine?->org_role->value,
            'has_br_number' => $org->br_number !== null && $org->br_number !== '',
        ];
    }
}
