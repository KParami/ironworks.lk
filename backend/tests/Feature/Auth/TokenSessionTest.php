<?php

namespace Tests\Feature\Auth;

use App\Domain\Identity\Models\AuthSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Rotating refresh tokens, revocation, sessions (SEC-01, FR-ID-07, T-02, QA-01 "revoked session"). */
class TokenSessionTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(string $phone): array
    {
        config(['ironworks.otp.test_code' => '135790']);
        $challenge = $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->json('challenge_id');

        return $this->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challenge, 'code' => '135790', 'device' => ['platform' => 'android', 'app_version' => '0.1.0'],
        ])->assertOk()->json();
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_requests_without_valid_token_are_rejected_as_json(): void
    {
        $this->get('/api/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'auth.unauthenticated'); // no Accept header
        $this->getJson('/api/v1/me', $this->bearer('iwa_invalid'))->assertStatus(401);
        $this->getJson('/api/v1/me', $this->bearer('something-else'))->assertStatus(401);
    }

    public function test_access_token_expires_after_15_minutes(): void
    {
        $t = $this->signIn('0700000601');
        $this->travel(14)->minutes();
        $this->getJson('/api/v1/me', $this->bearer($t['access_token']))->assertOk();
        $this->travel(2)->minutes();
        $this->getJson('/api/v1/me', $this->bearer($t['access_token']))->assertStatus(401);
    }

    public function test_refresh_rotates_and_old_refresh_token_reuse_kills_the_session(): void
    {
        $t1 = $this->signIn('0700000602');
        $t2 = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $t1['refresh_token']])->assertOk()->json();

        $this->assertNotSame($t1['refresh_token'], $t2['refresh_token']);
        $this->getJson('/api/v1/me', $this->bearer($t2['access_token']))->assertOk();

        // An attacker replays the first refresh token → whole session revoked.
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $t1['refresh_token']])
            ->assertStatus(401)->assertJsonPath('error.code', 'auth.token_reused');
        $this->getJson('/api/v1/me', $this->bearer($t2['access_token']))->assertStatus(401);
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $t2['refresh_token']])->assertStatus(401);
        $this->assertSame('refresh_reuse', AuthSession::sole()->revoke_reason);
    }

    public function test_refresh_token_expires(): void
    {
        $t = $this->signIn('0700000603');
        $this->travel(31)->days();
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $t['refresh_token']])->assertStatus(401);
    }

    public function test_logout_revokes_the_session(): void
    {
        $t = $this->signIn('0700000604');
        $this->postJson('/api/v1/auth/logout', [], $this->bearer($t['access_token']))->assertNoContent();

        $this->getJson('/api/v1/me', $this->bearer($t['access_token']))->assertStatus(401);
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $t['refresh_token']])->assertStatus(401);
    }

    public function test_user_can_list_and_revoke_own_other_sessions(): void
    {
        $phone = $this->signIn('0700000605');
        $this->travel(2)->minutes();
        $tablet = $this->signIn('0700000605');

        $list = $this->getJson('/api/v1/me/sessions', $this->bearer($phone['access_token']))->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->assertCount(1, array_filter($list, fn ($s) => $s['current']));

        $this->deleteJson('/api/v1/me/sessions/'.$tablet['session_id'], [], $this->bearer($phone['access_token']))->assertNoContent();
        $this->getJson('/api/v1/me', $this->bearer($tablet['access_token']))->assertStatus(401);
        $this->getJson('/api/v1/me', $this->bearer($phone['access_token']))->assertOk();
    }

    public function test_cannot_see_or_revoke_another_persons_session(): void
    {
        $alice = $this->signIn('0700000606');
        $bob = $this->signIn('0700000607');

        $this->deleteJson('/api/v1/me/sessions/'.$alice['session_id'], [], $this->bearer($bob['access_token']))
            ->assertNotFound();
        $this->getJson('/api/v1/me', $this->bearer($alice['access_token']))->assertOk();

        $bobsList = $this->getJson('/api/v1/me/sessions', $this->bearer($bob['access_token']))->json('data');
        $this->assertSame([$bob['session_id']], array_column($bobsList, 'id'));
    }

    public function test_me_update_sets_name_and_language(): void
    {
        $t = $this->signIn('0700000608');

        $this->patchJson('/api/v1/me', ['display_name' => 'Kamal Silva', 'preferred_locale' => 'ta'], $this->bearer($t['access_token']))
            ->assertOk()->assertJsonPath('display_name', 'Kamal Silva')->assertJsonPath('preferred_locale', 'ta');
        $this->patchJson('/api/v1/me', ['preferred_locale' => 'fr'], $this->bearer($t['access_token']))->assertStatus(422);
    }

    public function test_api_token_works_with_actor_header(): void
    {
        $t = $this->signIn('0700000609');
        $me = $this->getJson('/api/v1/me', $this->bearer($t['access_token']))->json();

        Route::middleware(['auth:api', 'actor'])->post('/api/v1/_test/act', fn () => ['ok' => true]);
        $this->postJson('/api/v1/_test/act', [], $this->bearer($t['access_token']) + ['X-Actor-Id' => $me['actors'][0]['id']])->assertOk();
    }
}
