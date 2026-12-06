<?php

namespace App\Http\Resources;

use App\Domain\Identity\Models\Membership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Membership $resource */
class MembershipResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $m = $this->resource;

        return [
            'id' => $m->id,
            'organization_id' => $m->organization_id,
            'display_name' => $m->user?->profile?->display_name,
            'phone_masked' => $m->user?->maskedPhone() ?? '',
            'org_role' => $m->org_role->value,
            'status' => $m->status,
            'is_me' => $request->user()?->id === $m->user_id,
        ];
    }
}
