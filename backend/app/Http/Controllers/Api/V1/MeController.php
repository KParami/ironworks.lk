<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\Device;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Services\ActivitySummaryService;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Notifications\Services\ContactService;
use App\Domain\Privacy\Services\AccountDeletionService;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use App\Support\Security\Secrets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** The signed-in user's own account (FR-ID-02, FR-ID-07). Users can only ever see themselves. */
class MeController extends Controller
{
    public function show(Request $request): MeResource
    {
        return new MeResource($request->user());
    }

    /** Home "at a glance" numbers for the acting profile (IW-148): counts only, of its own records. */
    public function summary(Request $request, ActivitySummaryService $summary): JsonResponse
    {
        /** @var ActorContext $ctx */
        $ctx = $request->attributes->get(ActorContext::class);

        return response()->json(['data' => $summary->forActor($ctx->actor)]);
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

    /**
     * The app reports this phone's current push token (or null to stop pushes) for the device of this session (IW-104).
     * A token belongs to one install: it is removed from any other device row first. Stored encrypted; never returned.
     */
    public function pushToken(Request $request): Response
    {
        $d = $request->validate(['token' => ['present', 'nullable', 'string', 'min:20', 'max:4096']]);
        /** @var AuthSession $session */
        $session = $request->attributes->get(TokenService::REQUEST_SESSION);
        $device = $session->device_id === null ? null : Device::query()->find($session->device_id);
        if ($device === null) {
            throw new DomainException('device.unknown', 409);
        }
        DB::transaction(function () use ($device, $d) {
            $hash = $d['token'] === null ? null : Secrets::keyedHash('push', $d['token']);
            if ($hash !== null) {
                Device::query()->where('push_token_hash', $hash)->whereKeyNot($device->id)->update(['push_token' => null, 'push_token_hash' => null]);
            }
            $device->forceFill(['push_token' => $d['token'], 'push_token_hash' => $hash, 'last_seen_at' => now()])->save();
        });

        return response()->noContent();
    }

    /** Sets (starts the link check for) or removes the email used for notifications (IW-106). */
    public function email(Request $request, ContactService $contact): JsonResponse
    {
        $d = $request->validate(['email' => ['present', 'nullable', 'string', 'max:190', 'email:rfc']]);
        $contact->setEmail($request->user(), $d['email']);

        return response()->json(['email' => $request->user()->fresh()->email, 'email_pending' => $request->user()->fresh()->pending_email], 202);
    }

    /** Turns SMS or email notifications on or off for this person (IW-106). */
    public function channels(Request $request, ContactService $contact): JsonResponse
    {
        $d = $request->validate(['sms' => ['sometimes', 'boolean'], 'email' => ['sometimes', 'boolean']]);
        $u = $contact->setChannels($request->user(), $d);

        return response()->json(['notify_sms' => $u->notify_sms, 'notify_email' => $u->notify_email]);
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
