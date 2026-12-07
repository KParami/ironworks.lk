<?php

namespace App\Domain\Identity\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Audit\Services\SecurityAlerts;
use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\Device;
use App\Domain\Identity\Models\RefreshToken;
use App\Domain\Identity\Models\User;
use App\Support\Api\DomainException;
use App\Support\Security\Secrets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sessions with short-lived access tokens and single-use rotating refresh tokens (SEC-01, ADR-004).
 * Only SHA-256-style keyed hashes of tokens are stored. Re-use of a spent refresh token is treated as
 * theft: the whole session is revoked (T-02).
 */
class TokenService
{
    public const REQUEST_SESSION = 'auth_session';

    public function __construct(private readonly AuditLog $audit, private readonly SecurityAlerts $alerts) {}

    /** @return array{access_token:string, refresh_token:string, token_type:string, expires_in:int, refresh_expires_in:int, session_id:string} */
    public function startSession(User $user, ?Device $device, ?string $ip): array
    {
        return DB::transaction(function () use ($user, $device, $ip) {
            $session = AuthSession::create([
                'user_id' => $user->id,
                'device_id' => $device?->id,
                'ip_hash' => $ip !== null ? Secrets::keyedHash('ip', $ip) : null,
                'last_seen_at' => now(),
            ]);
            $this->audit->record('auth.signed_in', $user, $session, ['device' => $device !== null]);

            return $this->issuePair($session);
        });
    }

    /** Website session (IW-050): no tokens; the session ID is kept server-side in the browser's cookie session. */
    public function startWebSession(User $user, ?Device $device, ?string $ip): AuthSession
    {
        return DB::transaction(function () use ($user, $device, $ip) {
            $session = AuthSession::create([
                'user_id' => $user->id,
                'device_id' => $device?->id,
                'ip_hash' => $ip !== null ? Secrets::keyedHash('ip', $ip) : null,
                'last_seen_at' => now(),
            ]);
            $this->audit->record('auth.signed_in', $user, $session, ['device' => $device !== null, 'web' => true]);

            return $session;
        });
    }

    public function refresh(string $plainRefreshToken): array
    {
        $hash = Secrets::keyedHash('refresh', $plainRefreshToken);

        $outcome = DB::transaction(function () use ($hash) {
            $token = RefreshToken::where('token_hash', $hash)->lockForUpdate()->first();
            if ($token === null) {
                return ['error' => 'auth.unauthenticated'];
            }
            $session = AuthSession::whereKey($token->session_id)->lockForUpdate()->first();

            if ($token->used_at !== null) {
                // Spent token presented again → assume it was stolen; end the session for everyone.
                $this->revokeSession($session, 'refresh_reuse');
                $this->alerts->raise('refresh_token_reuse', ['session_id' => $session->id]);

                return ['error' => 'auth.token_reused'];
            }
            if ($session->isRevoked() || $token->expires_at->isPast() || ! $this->userMaySignIn($session->user)) {
                return ['error' => 'auth.unauthenticated'];
            }

            $pair = $this->issuePair($session, $token);
            $session->update(['last_seen_at' => now()]);

            return ['pair' => $pair];
        });

        if (isset($outcome['error'])) {
            throw new DomainException($outcome['error'], 401);
        }

        return $outcome['pair'];
    }

    public function revokeSession(AuthSession $session, string $reason): void
    {
        if ($session->isRevoked()) {
            return;
        }
        DB::transaction(function () use ($session, $reason) {
            $session->update(['revoked_at' => now(), 'revoke_reason' => $reason]);
            AccessToken::where('session_id', $session->id)->delete();
            $this->audit->record('auth.session_revoked', $session->user, $session, ['reason' => $reason]);
        });
    }

    /** Resolves the bearer token for the "api" guard. Returns null for anything not valid right now. */
    public function userFromRequest(Request $request): ?User
    {
        $plain = $request->bearerToken();
        if ($plain === null || ! str_starts_with($plain, 'iwa_') || strlen($plain) > 200) {
            return null;
        }

        $token = AccessToken::with('session.user')->where('token_hash', Secrets::keyedHash('access', $plain))->first();
        if ($token === null || $token->expires_at->isPast()) {
            return null;
        }
        $session = $token->session;
        if ($session === null || $session->isRevoked() || ! $this->userMaySignIn($session->user)) {
            return null;
        }

        if ($session->last_seen_at === null || $session->last_seen_at->lt(now()->subMinutes(5))) {
            $session->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
        $request->attributes->set(self::REQUEST_SESSION, $session);

        return $session->user;
    }

    /**
     * Suspended users may still sign in to see obligations and appeal (FR-ID-08). Accounts waiting
     * for deletion may sign in to cancel within the recovery window (FR-ID-07); deleted ones may not.
     */
    public function userMaySignIn(?User $user): bool
    {
        return $user !== null && in_array($user->status, [User::STATUS_ACTIVE, User::STATUS_SUSPENDED, User::STATUS_DELETION_PENDING], true);
    }

    private function issuePair(AuthSession $session, ?RefreshToken $previous = null): array
    {
        $accessTtl = (int) config('ironworks.tokens.access_ttl_seconds');
        $refreshTtl = (int) config('ironworks.tokens.refresh_ttl_seconds');
        $access = Secrets::randomToken('iwa_');
        $refresh = Secrets::randomToken('iwr_');

        AccessToken::create([
            'session_id' => $session->id,
            'token_hash' => Secrets::keyedHash('access', $access),
            'expires_at' => now()->addSeconds($accessTtl),
        ]);
        $newRefresh = RefreshToken::create([
            'session_id' => $session->id,
            'token_hash' => Secrets::keyedHash('refresh', $refresh),
            'expires_at' => now()->addSeconds($refreshTtl),
        ]);
        $previous?->update(['used_at' => now(), 'replaced_by_id' => $newRefresh->id]);

        return [
            'access_token' => $access,
            'refresh_token' => $refresh,
            'token_type' => 'Bearer',
            'expires_in' => $accessTtl,
            'refresh_expires_in' => $refreshTtl,
            'session_id' => $session->id,
        ];
    }
}
