<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Privacy\Services\AccountDeletionService;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The signed-in user's own account (FR-ID-02, FR-ID-07). Users can only ever see themselves. */
class MeController extends Controller
{
    public function show(Request $request): MeResource
    {
        return new MeResource($request->user());
    }

    public function update(Request $request, AccountService $accounts): MeResource
    {
        $user = $request->user();
        if (! $user->isActive()) {
            throw new DomainException($user->inactiveErrorCode(), 403);
        }
        $data = $request->validate([
            'display_name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'preferred_locale' => ['sometimes', 'string', 'in:en,si,ta'],
        ]);

        if (isset($data['display_name'])) {
            $accounts->setDisplayName($user, $data['display_name']);
        }
        if (isset($data['preferred_locale'])) {
            $accounts->setPreferredLocale($user, $data['preferred_locale']);
        }

        return new MeResource($user->fresh());
    }

    public function sessions(Request $request): JsonResponse
    {
        $current = $request->attributes->get(TokenService::REQUEST_SESSION);
        $sessions = AuthSession::with('device')
            ->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')
            ->orderByDesc('last_seen_at')
            ->get()
            ->map(fn (AuthSession $s) => [
                'id' => $s->id,
                'platform' => $s->device?->platform,
                'app_version' => $s->device?->app_version,
                'created_at' => $s->created_at?->toIso8601ZuluString(),
                'last_seen_at' => $s->last_seen_at?->toIso8601ZuluString(),
                'current' => $current?->id === $s->id,
            ]);

        return response()->json(['data' => $sessions]);
    }

    public function revokeSession(Request $request, string $sessionId, TokenService $tokens): Response
    {
        $session = AuthSession::where('user_id', $request->user()->id)->find($sessionId);
        if ($session === null) {
            throw new DomainException('not_found', 404);
        }
        $tokens->revokeSession($session, 'user_revoked');

        return response()->noContent();
    }

    public function requestDeletion(Request $request, AccountDeletionService $deletion): JsonResponse
    {
        /** @var AuthSession $session */
        $session = $request->attributes->get(TokenService::REQUEST_SESSION);
        $user = $deletion->request($request->user(), $session);

        return response()->json(['status' => $user->status, 'deletion_due_at' => $user->deletion_due_at?->utc()->toIso8601String()], 202);
    }

    public function cancelDeletion(Request $request, AccountDeletionService $deletion): MeResource
    {
        return new MeResource($deletion->cancel($request->user()));
    }
}
