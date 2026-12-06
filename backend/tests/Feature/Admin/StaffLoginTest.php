<?php

namespace Tests\Feature\Admin;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** AT-SEC-03: staff sign-in needs password + MFA; failures are uniform; locks and throttles hold. */
class StaffLoginTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

    public function test_admin_pages_exist_only_on_the_admin_host(): void
    {
        $this->get('http://localhost/login')->assertNotFound();
        $res = $this->get(self::ADMIN.'/login')->assertOk()->assertSee(__('admin.sign_in'));
        $res->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertMatchesRegularExpression("/style-src 'nonce-[A-Za-z0-9+\\/=]+'/", (string) $res->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $res->headers->get('Content-Security-Policy'));
        $res->assertCookie('iw_admin_session');
    }

    public function test_dashboard_requires_sign_in(): void
    {
        $this->get(self::ADMIN.'/')->assertRedirect(self::ADMIN.'/login');
        $this->get(self::ADMIN.'/security')->assertRedirect(self::ADMIN.'/login');
    }

    public function test_full_sign_in_with_password_and_code(): void
    {
        $staff = $this->enrolled();
        $this->signIn($staff);
        $this->get(self::ADMIN.'/')->assertOk()->assertSee('Test Officer')->assertSee(__('admin.roles.verifier'));
        $this->assertNotNull($staff->fresh()->last_login_at);
        $this->assertAuthenticatedAs($staff->fresh(), 'staff');
    }

    public function test_password_alone_does_not_sign_in(): void
    {
        $staff = $this->enrolled();
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()])->assertRedirect(self::ADMIN.'/mfa');
        $this->assertGuest('staff');
        $this->get(self::ADMIN.'/')->assertRedirect(self::ADMIN.'/login');
    }

    public function test_wrong_password_and_unknown_email_give_the_same_answer(): void
    {
        $staff = $this->enrolled();
        $a = $this->from(self::ADMIN.'/login')->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => 'Wrong-password-1']);
        $b = $this->from(self::ADMIN.'/login')->post(self::ADMIN.'/login', ['email' => 'nobody@example.test', 'password' => 'Wrong-password-1']);
        $a->assertRedirect(self::ADMIN.'/login')->assertSessionHasErrors(['email' => __('admin.login_failed')]);
        $b->assertRedirect(self::ADMIN.'/login')->assertSessionHasErrors(['email' => __('admin.login_failed')]);
        $this->assertSame(1, $staff->fresh()->failed_logins);
    }

    public function test_email_is_case_insensitive(): void
    {
        $staff = $this->enrolled('Officer.Two@Example.test');
        $this->assertSame('officer.two@example.test', $staff->email);
        $this->post(self::ADMIN.'/login', ['email' => 'OFFICER.TWO@example.TEST', 'password' => self::phrase()])->assertRedirect(self::ADMIN.'/mfa');
    }

    public function test_account_locks_after_ten_failures_even_for_the_right_password(): void
    {
        $staff = $this->enrolled();
        for ($i = 0; $i < 10; $i++) {
            if ($i % 5 === 0) {
                $this->travel(61)->seconds(); // stay under the per-minute throttle; we test the lock here
            }
            $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => 'Wrong-password-'.$i]);
        }
        $this->assertTrue($staff->fresh()->isLocked());

        $this->travel(61)->seconds();
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()])
            ->assertSessionHasErrors(['email' => __('admin.login_failed')]);

        $this->travel(16)->minutes();
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()])->assertRedirect(self::ADMIN.'/mfa');
    }

    public function test_per_minute_throttle_blocks_even_a_correct_password(): void
    {
        $staff = $this->enrolled();
        for ($i = 0; $i < 5; $i++) {
            $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => 'Wrong-password-'.$i]);
        }
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()])
            ->assertSessionHasErrors(['email' => __('admin.login_failed')]);
        $this->assertGuest('staff');
    }

    public function test_a_used_code_cannot_be_replayed(): void
    {
        $staff = $this->enrolled();
        $code = $this->codeFor($staff);
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()]);
        $this->post(self::ADMIN.'/mfa', ['code' => $code])->assertRedirect(self::ADMIN);
        $this->post(self::ADMIN.'/logout')->assertRedirect(self::ADMIN.'/login');
        $this->assertGuest('staff');

        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()]);
        $this->post(self::ADMIN.'/mfa', ['code' => $code])->assertRedirect(self::ADMIN.'/mfa')->assertSessionHasErrors('code');
        $this->assertGuest('staff');
        // The next 30-second code is accepted.
        $this->post(self::ADMIN.'/mfa', ['code' => $this->codeFor($staff, 1)])->assertRedirect(self::ADMIN);
    }

    public function test_five_wrong_codes_restart_the_sign_in(): void
    {
        $staff = $this->enrolled();
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()]);
        for ($i = 0; $i < 4; $i++) {
            $this->post(self::ADMIN.'/mfa', ['code' => '000000'])->assertRedirect(self::ADMIN.'/mfa');
        }
        $this->post(self::ADMIN.'/mfa', ['code' => '000000'])->assertRedirect(self::ADMIN.'/login');
        // Pending state is gone: even a correct code now needs the password again.
        $this->post(self::ADMIN.'/mfa', ['code' => $this->codeFor($staff)])->assertRedirect(self::ADMIN.'/login');
        $this->assertGuest('staff');
        $this->assertSame(5, $staff->fresh()->failed_logins);
    }

    public function test_pending_password_step_expires(): void
    {
        $staff = $this->enrolled();
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()]);
        $this->travel(6)->minutes();
        $this->post(self::ADMIN.'/mfa', ['code' => $this->codeFor($staff)])->assertRedirect(self::ADMIN.'/login');
        $this->assertGuest('staff');
    }

    public function test_recovery_code_works_exactly_once(): void
    {
        $staff = $this->staff();
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()])->assertRedirect(self::ADMIN.'/mfa/setup');
        $this->get(self::ADMIN.'/mfa/setup')->assertOk();
        $page = $this->post(self::ADMIN.'/mfa/setup', ['code' => $this->codeFor($staff)])->assertOk();
        preg_match_all('/<li>([a-z0-9]{4}-[a-z0-9]{4}-[a-z0-9]{4})<\/li>/', (string) $page->getContent(), $m);
        $this->assertCount(10, $m[1]);
        $this->post(self::ADMIN.'/logout');

        $this->travel(31)->seconds(); // new step, so the replay guard is not what we test here
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()]);
        $this->post(self::ADMIN.'/mfa', ['code' => $m[1][0]])->assertRedirect(self::ADMIN);
        $this->post(self::ADMIN.'/logout');

        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()]);
        $this->post(self::ADMIN.'/mfa', ['code' => $m[1][0]])->assertSessionHasErrors('code');
        $this->assertGuest('staff');
    }

    public function test_break_glass_sign_in_is_alerted(): void
    {
        Log::spy();
        $staff = $this->enrolled('emergency@example.test', breakGlass: true);
        $this->signIn($staff);
        Log::shouldHaveReceived('critical')->withArgs(fn ($msg, $ctx) => $msg === 'security_alert.break_glass_login' && $ctx['staff_id'] === $staff->id)->once();
        $this->assertDatabaseHas('audit_events', ['action' => 'staff.login_succeeded', 'actor_id' => $staff->id]);
        $this->get(self::ADMIN.'/')->assertSee(__('admin.break_glass_notice'));
    }

    public function test_suspended_or_disabled_staff_cannot_sign_in(): void
    {
        $staff = $this->enrolled();
        app(StaffAccountService::class)->setStatus($staff, StaffUser::STATUS_SUSPENDED);
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()])
            ->assertSessionHasErrors(['email' => __('admin.login_failed')]);
    }

    public function test_sign_in_page_in_all_three_languages(): void
    {
        foreach (['en', 'si', 'ta'] as $locale) {
            app()->setLocale($locale);
            $expected = __('admin.sign_in');
            $this->get(self::ADMIN.'/login?lang='.$locale)->assertOk()->assertSee($expected)->assertHeader('Content-Language', $locale);
        }
    }
}
