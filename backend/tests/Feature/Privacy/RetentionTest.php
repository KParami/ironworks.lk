<?php

namespace Tests\Feature\Privacy;

use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Privacy\Models\LegalHold;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** IW-018: retention schedule (provisional OD-17 periods) and legal holds (PRIV-04). */
class RetentionTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase, StaffTestHelpers;

    private function closedFile(string $actorId, string $userId): StoredFile
    {
        $f = new StoredFile(['owner_actor_id' => $actorId, 'uploaded_by_user_id' => $userId, 'purpose' => 'job_attachment', 'mime' => 'application/pdf', 'declared_size_bytes' => 10, 'upload_expires_at' => now()]);
        $f->forceFill(['state' => 'rejected', 'rejection_reason' => 'file.type_mismatch'])->save();

        return $f;
    }

    public function test_expired_data_is_removed_on_schedule_and_dry_run_changes_nothing(): void
    {
        $user = $this->person('+94700000501');
        $actor = $user->personalActor->id;
        $pair = app(TokenService::class)->startSession($user, null, null);
        DB::table('otp_challenges')->insert(['id' => (string) Str::uuid(), 'phone_hash' => str_repeat('b', 64), 'phone_e164' => 'x', 'purpose' => 'login', 'code_hash' => str_repeat('c', 64), 'attempts' => 0, 'expires_at' => now()->subMinutes(5), 'created_at' => now(), 'updated_at' => now()]);
        $held = $this->closedFile($actor, $user->id);
        $free = $this->closedFile($actor, $user->id);
        $staff = app(StaffAccountService::class)->create('privacy@example.test', 'Privacy Admin', self::phrase(), []);
        LegalHold::query()->create(['subject_type' => 'file', 'subject_id' => $held->id, 'reason' => 'Evidence in a dispute', 'review_by' => now()->addMonth()->toDateString(), 'created_by_staff_id' => $staff->id]);

        $this->travel(31)->days();
        $this->artisan('ironworks:retention', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(1, DB::table('otp_challenges')->count());
        $this->assertNotNull(StoredFile::query()->find($free->id));

        $this->artisan('ironworks:retention')->assertSuccessful();
        $this->assertSame(0, DB::table('otp_challenges')->count());
        $this->assertSame(0, DB::table('auth_access_tokens')->count()); // 15-minute token expired more than 30 days ago
        $this->assertSame(1, DB::table('auth_refresh_tokens')->count()); // 30-day refresh token expired only 1 day ago
        $this->assertNull(StoredFile::query()->find($free->id));
        $this->assertNotNull(StoredFile::query()->find($held->id)); // documented hold kept
        $this->assertDatabaseHas('audit_events', ['action' => 'retention.run']);
        unset($pair);
    }

    public function test_retention_periods_are_bounded_settings(): void
    {
        $bad = ConfigRegistry::validate(['retention.otp_hours' => 0, 'retention.account_recovery_days' => 1, 'retention.audit_months' => 6, 'retention.idempotency_hours' => 1]);
        $this->assertSame(['retention.otp_hours', 'retention.account_recovery_days', 'retention.audit_months', 'retention.idempotency_hours'], array_keys($bad['errors']));
        $this->getJson('/api/v1/config')->assertJsonMissingPath('retention'); // not public
    }

    public function test_security_admin_places_and_releases_holds_others_cannot(): void
    {
        $mk = function (string $email, array $roles): StaffUser {
            $s = app(StaffAccountService::class)->create($email, ucfirst(strtok($email, '@')), self::phrase(), $roles);
            $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

            return $s->fresh();
        };
        $as = function (StaffUser $s) {
            $now = now()->getTimestamp();

            return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
        };
        $sec = $mk('sec@example.test', [StaffRole::SecurityAdmin]);
        $verifier = $mk('verifier@example.test', [StaffRole::Verifier]);
        $user = $this->person('+94700000502');

        $as($verifier)->get(self::ADMIN.'/privacy/holds')->assertForbidden();
        $as($sec)->get(self::ADMIN.'/privacy/holds')->assertOk()->assertSee(__('admin.privacy.place'));
        $as($sec)->from(self::ADMIN.'/privacy/holds')->post(self::ADMIN.'/privacy/holds', ['subject_type' => 'user', 'subject_id' => (string) Str::uuid(), 'reason' => 'Police request reference', 'review_by' => now()->addMonth()->format('Y-m-d')])
            ->assertSessionHasErrors(['action' => __('errors.hold.subject_not_found')]);
        $as($sec)->post(self::ADMIN.'/privacy/holds', ['subject_type' => 'user', 'subject_id' => $user->id, 'reason' => 'Open dispute about payment', 'review_by' => now()->addMonth()->format('Y-m-d')])
            ->assertSessionHas('status', __('admin.privacy.placed'));
        $this->assertTrue(LegalHold::isHeld('user', $user->id));
        $hold = LegalHold::query()->sole();
        $as($sec)->post(self::ADMIN."/privacy/holds/{$hold->id}/release", ['note' => 'Dispute closed'])->assertSessionHas('status', __('admin.privacy.released'));
        $this->assertFalse(LegalHold::isHeld('user', $user->id));
        $this->assertDatabaseHas('audit_events', ['action' => 'legal_hold.placed', 'actor_id' => $sec->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'legal_hold.released', 'actor_id' => $sec->id]);
        foreach (['si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $as($sec)->get(self::ADMIN.'/privacy/holds?lang='.$loc)->assertOk()->assertSee(__('admin.privacy.place'));
        }
    }
}
