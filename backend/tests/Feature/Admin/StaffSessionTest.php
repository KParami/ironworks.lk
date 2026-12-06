<?php

namespace Tests\Feature\Admin;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** Session limits, step-up, enrolment window, separation of staff and app users. */
class StaffSessionTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase, StaffTestHelpers;

    public function test_suspending_staff_ends_an_open_session_at_once(): void
    {
        $staff = $this->enrolled();
        $this->signIn($staff);
        $this->get(self::ADMIN.'/')->assertOk();
        app(StaffAccountService::class)->setStatus($staff, StaffUser::STATUS_SUSPENDED);
        $this->get(self::ADMIN.'/')->assertRedirect(self::ADMIN.'/login');
        $this->assertGuest('staff');
    }

    public function test_reissued_mfa_ends_an_open_session(): void
    {
        $staff = $this->enrolled();
        $this->signIn($staff);
        app(StaffAccountService::class)->reissueMfa($staff);
        $this->get(self::ADMIN.'/')->assertRedirect(self::ADMIN.'/login');
    }

    public function test_idle_timeout(): void
    {
        $staff = $this->enrolled();
        $this->signIn($staff);
        $this->travel(29)->minutes();
        $this->get(self::ADMIN.'/')->assertOk();
        $this->travel(31)->minutes();
        $this->get(self::ADMIN.'/')->assertRedirect(self::ADMIN.'/login');
    }

    public function test_absolute_timeout_even_when_active(): void
    {
        $staff = $this->enrolled();
        $this->signIn($staff);
        for ($i = 0; $i < 28; $i++) { // 28 × 25 min = 11 h 40 min, always active
            $this->travel(25)->minutes();
            $this->get(self::ADMIN.'/')->assertOk();
        }
        $this->travel(25)->minutes(); // past 12 hours
        $this->get(self::ADMIN.'/')->assertRedirect(self::ADMIN.'/login');
    }

    public function test_sensitive_page_needs_a_fresh_code(): void
    {
        $staff = $this->enrolled();
        $this->signIn($staff);
        $this->get(self::ADMIN.'/security')->assertOk(); // just entered a code

        $this->travel(11)->minutes();
        $this->get(self::ADMIN.'/security')->assertRedirect(self::ADMIN.'/step-up');
        $this->post(self::ADMIN.'/security/recovery-codes')->assertRedirect(self::ADMIN.'/step-up');

        $this->post(self::ADMIN.'/step-up', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(self::ADMIN.'/step-up', ['code' => $this->codeFor($staff)])->assertRedirect(self::ADMIN.'/security');
        $this->get(self::ADMIN.'/security')->assertOk();
    }

    public function test_regenerating_recovery_codes_invalidates_old_ones(): void
    {
        $staff = $this->staff();
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()]);
        $this->get(self::ADMIN.'/mfa/setup')->assertOk(); // creates the secret shown to the staff member
        $first = $this->post(self::ADMIN.'/mfa/setup', ['code' => $this->codeFor($staff)])->getContent();
        preg_match_all('/<li>([a-z0-9-]{14})<\/li>/', (string) $first, $old);
        $second = $this->post(self::ADMIN.'/security/recovery-codes')->assertOk()->getContent();
        preg_match_all('/<li>([a-z0-9-]{14})<\/li>/', (string) $second, $new);
        $this->assertCount(10, $new[1]);
        $this->assertEmpty(array_intersect($old[1], $new[1]));
        $this->post(self::ADMIN.'/logout');

        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()]);
        $this->post(self::ADMIN.'/mfa', ['code' => $old[1][0]])->assertSessionHasErrors('code');
        $this->post(self::ADMIN.'/mfa', ['code' => $new[1][0]])->assertRedirect(self::ADMIN);
    }

    public function test_enrolment_window_closes(): void
    {
        $staff = $this->staff();
        $this->travel(4)->days();
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()])
            ->assertSessionHasErrors(['email' => __('admin.login_failed')]);
        $this->get(self::ADMIN.'/mfa/setup')->assertRedirect(self::ADMIN.'/login');
    }

    public function test_enrolled_staff_cannot_reach_setup_again(): void
    {
        $staff = $this->enrolled();
        $secret = $staff->mfa_secret;
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()])->assertRedirect(self::ADMIN.'/mfa');
        $this->get(self::ADMIN.'/mfa/setup')->assertRedirect(self::ADMIN.'/login');
        $this->assertSame($secret, $staff->fresh()->mfa_secret);
    }

    public function test_secrets_are_never_stored_or_serialized_in_plain_text(): void
    {
        $staff = $this->enrolled();
        $row = DB::table('staff_users')->where('id', $staff->id)->first();
        $this->assertNotSame($staff->mfa_secret, $row->mfa_secret);
        $this->assertStringStartsWith('$2y$', $row->password);
        $json = $staff->toJson();
        $this->assertStringNotContainsString('mfa_secret', $json);
        $this->assertStringNotContainsString('password', $json);
        Totp::base32Decode((string) $staff->mfa_secret); // decrypts to a valid secret
    }

    public function test_app_user_token_does_not_open_the_admin_console(): void
    {
        $user = $this->person('+94700000001');
        $this->get(self::ADMIN.'/', $this->as($user))->assertRedirect(self::ADMIN.'/login');
    }

    public function test_staff_session_does_not_open_the_app_api(): void
    {
        $staff = $this->enrolled();
        $this->signIn($staff);
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_database_refuses_self_granted_or_unknown_roles(): void
    {
        $staff = $this->staff('admin@example.test', [StaffRole::SecurityAdmin]);
        try {
            DB::table('staff_role_assignments')->insert([
                'id' => (string) Str::uuid(), 'staff_user_id' => $staff->id,
                'role' => 'super_admin', 'granted_by_staff_id' => $staff->id, 'created_at' => now(),
            ]);
            $this->fail('Self-grant was accepted');
        } catch (QueryException $e) {
            $this->assertStringContainsString('staff_role_assignments_no_self_grant', $e->getMessage());
        }
        $this->expectException(QueryException::class);
        DB::table('staff_role_assignments')->insert([
            'id' => (string) Str::uuid(), 'staff_user_id' => $staff->id,
            'role' => 'god_mode', 'granted_by_staff_id' => null, 'created_at' => now(),
        ]);
    }
}
