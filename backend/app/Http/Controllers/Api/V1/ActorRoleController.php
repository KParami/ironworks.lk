<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Identity\Services\RoleService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Add a role to one of your profiles (FR-ID-03). Someone else's profile looks like an unknown one (404). */
class ActorRoleController extends Controller
{
    public function store(Request $request, string $actorId, RoleService $roles, ActorAccess $access): JsonResponse
    {
        $user = $request->user();
        $actor = Actor::find($actorId);
        if ($actor === null || ! $access->canActAs($user, $actor)) {
            throw new DomainException('actor.not_found', 404);
        }
        $data = $request->validate(['role' => ['required', Rule::enum(Role::class)]]);

        $existedBefore = $actor->roles()->where('role', $data['role'])->exists();
        $role = $roles->activate($user, $actor, Role::from($data['role']));

        return response()->json([
            'actor_id' => $actor->id,
            'role' => $role->role->value,
            'status' => $role->status,
        ], $existedBefore ? 200 : 201);
    }
}
