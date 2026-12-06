<?php

namespace Tests\Feature\Privacy;

use App\Domain\Files\Models\StoredFile;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\IndividualProfile;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Privacy\Models\LegalHold;
use App\Domain\Staff\Services\StaffAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** IW-018 acceptance: "deletion keeps only documented holds" (FR-ID-07, PRIV-03/04, OD-17 direction). */
class AccountDeletionTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    private function deleteAccount(User $user): TestResponse
    {
        return $this->postJson('/api/v1/me/deletion', [], $this->as($user, true));
    }

    public function test_request_signs_out_everywhere_and_can_be_cancelled_within_the_window(): void
    {
        $user = $this->person('+94700000401', 'Sunil');
        $other = $this->as($user); // another device
        $res = $this->deleteAccount($user)->assertStatus(202)->assertJsonPath('status', 'deletion_pending');
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, strtotime((string) $res->json('deletion_due_at')), 5);
        $this->getJson('/api/v1/me', $other)->assertUnauthorized(); // every session revoked
        $this->assertSame(0, AuthSession::query()->where('user_id', $user->id)->whereNull('revoked_at')->count());

        // Signing in again is allowed during the window; new activity is blocked until cancelled.
        $h = $this->as($user->fresh());
        $this->getJson('/api/v1/me', $h)->assertOk()->assertJsonPath('status', 'deletion_pending')->assertJsonPath('deletion_due_at', $res->json('deletion_due_at'));
        $this->postJson("/api/v1/actors/{$user->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $h + ['X-Actor-Id' => $user->personalActor->id, 'Idempotency-Key' => 'key-'.bin2hex(random_bytes(8))])
            ->assertForbidden()->assertJsonPath('error.code', 'account.deletion_pending');

        $this->deleteJson('/api/v1/me/deletion', [], $h)->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('deletion_due_at', null);
        $this->assertDatabaseHas('audit_events', ['action' => 'account.deletion_cancelled', 'actor_id' => $user->id]);
    }

    public function test_requires_a_recent_sign_in(): void
    {
        $user = $this->person('+94700000402');
        $pair = app(TokenService::class)->startSession($user, null, null);
        $this->travel(40)->minutes();
        $fresh = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $pair['refresh_token']])->assertOk()->json('access_token');
        $this->postJson('/api/v1/me/deletion', [], ['Authorization' => 'Bearer '.$fresh, 'Idempotency-Key' => 'key-reauth-0000001'])
            ->assertForbidden()->assertJsonPath('error.code', 'auth.reauth_required');
        $this->assertSame('active', $user->fresh()->status);
    }

    public function test_sole_business_owner_must_hand_over_first(): void
    {
        $owner = $this->person('+94700000403');
        $this->postJson('/api/v1/organizations', ['legal_name' => 'Solo Steel', 'business_type' => 'other'], $this->as($owner, true))->assertCreated();
        $this->deleteAccount($owner)->assertStatus(409)->assertJsonPath('error.code', 'account.last_owner');
        foreach (['si', 'ta'] as $loc) {
            $this->assertSame(__('errors.account.last_owner', [], $loc),
                $this->postJson('/api/v1/me/deletion', [], $this->as($owner, true) + ['Accept-Language' => $loc])->json('error.message'));
        }
    }

    public function test_after_the_window_the_account_is_anonymised_and_the_number_is_free_again(): void
    {
        Storage::fake('ironworks_files');
        $user = $this->person('+94700000404', 'Kamal');
        $actorId = $user->personalActor->id;
        Storage::disk('ironworks_files')->put('clean/x', 'bytes');
        $file = new StoredFile(['owner_actor_id' => $actorId, 'uploaded_by_user_id' => $user->id, 'purpose' => 'portfolio', 'mime' => 'image/png', 'declared_size_bytes' => 5, 'upload_expires_at' => now()]);
        $file->forceFill(['state' => 'clean', 'storage_key' => 'clean/x', 'sha256' => str_repeat('a', 64), 'scanned_at' => now(), 'size_bytes' => 5])->save();
        $oldHash = $user->phone_hash;

        $this->deleteAccount($user)->assertStatus(202);
        $this->travel(29)->days();
        $this->artisan('ironworks:retention')->assertSuccessful();
        $this->assertSame('deletion_pending', $user->fresh()->status); // still in the window

        $this->travel(2)->days();
        $this->artisan('ironworks:retention')->assertSuccessful();
        $gone = $user->fresh();
        $this->assertSame('deleted', $gone->status);
        $this->assertNotSame($oldHash, $gone->phone_hash);
        $this->assertSame('', $gone->phone_e164);
        $this->assertNull(IndividualProfile::query()->find($user->id));
        $this->assertNull(StoredFile::query()->find($file->id));
        $this->assertFalse(Storage::disk('ironworks_files')->exists('clean/x'));
        $this->assertFalse(app(TokenService::class)->userMaySignIn($gone));
        $this->assertDatabaseHas('audit_events', ['action' => 'account.deleted', 'subject_id' => $user->id]);
        $this->assertStringNotContainsString('Kamal', (string) DB::table('audit_events')->pluck('metadata')->implode(' '));

        // The same number can start a brand-new account.
        $new = app(AccountService::class)->findOrCreateByPhone('+94700000404');
        $this->assertNotSame($user->id, $new->id);
    }

    public function test_a_legal_hold_postpones_final_deletion(): void
    {
        $user = $this->person('+94700000405');
        $staff = app(StaffAccountService::class)->create('privacy@example.test', 'Privacy Admin', bin2hex(random_bytes(8)).'Aa1', []);
        $this->deleteAccount($user)->assertStatus(202);
        $hold = LegalHold::query()->create(['subject_type' => 'user', 'subject_id' => $user->id, 'reason' => 'Open dispute about a project', 'review_by' => now()->addDays(90)->toDateString(), 'created_by_staff_id' => $staff->id]);

        $this->travel(31)->days();
        $this->artisan('ironworks:retention')->assertSuccessful();
        $this->assertSame('deletion_pending', $user->fresh()->status);

        $hold->forceFill(['released_at' => now(), 'released_by_staff_id' => $staff->id, 'release_note' => 'Dispute closed'])->save();
        $this->artisan('ironworks:retention')->assertSuccessful();
        $this->assertSame('deleted', $user->fresh()->status);
    }
}
