<?php

namespace Tests\Feature\Admin;

use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** IW-020: deny-by-default staff permissions and maker-checker with no self-approval (CFG3-04/05). */
class AdminRbacTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

    /** @param list<StaffRole> $roles */
    private function member(string $email, array $roles): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, ucfirst(strtok($email, '@')), self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    /** Signed in with password + MFA already done (session as the real login leaves it). */
    private function actingStaff(StaffUser $s, bool $freshStepUp = true): static
    {
        $now = now()->getTimestamp();

        // TestCase::call() forgets guards between requests, so put the guard's own session key in place,
        // exactly as Auth::guard('staff')->login() does after the real MFA step.
        return $this->withSession([
            Auth::guard('staff')->getName() => $s->id,
            'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $freshStepUp ? $now : 0,
        ]);
    }

    private function propose(StaffUser $maker, StaffUser $target, string $action, StaffRole $role): TestResponse
    {
        return $this->actingStaff($maker)->from(self::ADMIN.'/staff/'.$target->id)
            ->post(self::ADMIN.'/staff/'.$target->id.'/role-changes', ['action' => $action, 'role' => $role->value, 'reason' => 'Needs publishing for launch content']);
    }

    public function test_every_admin_page_is_behind_sign_in_and_every_work_page_names_a_permission(): void
    {
        $open = ['admin.login', 'admin.login.submit', 'admin.mfa.setup', 'admin.mfa.setup.submit', 'admin.mfa', 'admin.mfa.submit',
            'admin.welcome', 'admin.welcome.submit']; // IW-138: one-time set-up link, guarded by its secret token
        $signedInOnly = ['admin.dashboard', 'admin.logout', 'admin.step-up', 'admin.step-up.submit', 'admin.security', 'admin.security.recovery-codes'];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'admin.') || in_array($name, $open, true)) {
                continue;
            }
            $mw = $route->gatherMiddleware();
            $this->assertContains('staff', $mw, "{$name} is not behind staff sign-in");
            if (! in_array($name, $signedInOnly, true)) {
                $this->assertNotEmpty(array_filter($mw, fn ($m) => str_starts_with($m, 'staff.can:')), "{$name} has no permission check");
            }
        }
    }

    public function test_staff_see_and_reach_only_what_their_role_allows(): void
    {
        $verifier = $this->member('verifier@example.test', [StaffRole::Verifier]);
        $this->actingStaff($verifier)->get(self::ADMIN.'/')->assertOk()->assertDontSee(__('admin.nav.staff'))->assertDontSee(__('admin.nav.audit'));
        $this->actingStaff($verifier)->get(self::ADMIN.'/staff')->assertForbidden();
        $this->actingStaff($verifier)->get(self::ADMIN.'/audit')->assertForbidden();
        $this->actingStaff($verifier)->post(self::ADMIN.'/staff/'.$verifier->id.'/role-changes', ['action' => 'grant', 'role' => 'super_admin', 'reason' => 'I would like more access'])->assertForbidden();

        $noRoles = $this->member('newcomer@example.test', []);
        $this->actingStaff($noRoles)->get(self::ADMIN.'/approvals')->assertForbidden();

        $sec = $this->member('sec@example.test', [StaffRole::SecurityAdmin]);
        $this->actingStaff($sec)->get(self::ADMIN.'/')->assertSee(__('admin.nav.staff'))->assertSee(__('admin.nav.audit'));
        $this->actingStaff($sec)->get(self::ADMIN.'/staff')->assertOk()->assertSee('verifier@example.test');
        $this->actingStaff($sec)->get(self::ADMIN.'/audit')->assertOk()->assertSee('staff.created');
    }

    public function test_role_grant_needs_a_second_security_admin_and_then_applies(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        $b = $this->member('bravo@example.test', [StaffRole::SecurityAdmin]);
        $target = $this->member('editor@example.test', [StaffRole::ContentEditor]);

        $this->propose($a, $target, 'grant', StaffRole::Publisher)->assertSessionHas('status', __('admin.proposal_sent'));
        $req = StaffChangeRequest::query()->sole();
        $this->assertNotContains('publisher', $target->fresh()->roles()); // nothing changes on proposal

        // The maker cannot approve their own request.
        $this->actingStaff($a)->from(self::ADMIN.'/approvals')->post(self::ADMIN."/approvals/{$req->id}/approve")
            ->assertSessionHasErrors(['action' => __('errors.staff_change.self_approval')]);
        $this->assertSame('pending', $req->fresh()->state);

        // A second, different authorised person approves → applied.
        $this->actingStaff($b)->from(self::ADMIN.'/approvals')->post(self::ADMIN."/approvals/{$req->id}/approve", ['note' => 'Checked with owner'])
            ->assertSessionHas('status', __('admin.approved'));
        $this->assertContains('publisher', $target->fresh()->roles());
        $this->assertSame(['state' => 'applied', 'checker' => $b->id], ['state' => $req->fresh()->state, 'checker' => $req->fresh()->checker_staff_id]);
        $this->assertDatabaseHas('staff_role_assignments', ['staff_user_id' => $target->id, 'role' => 'publisher', 'granted_by_staff_id' => $a->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'change_request.approved_applied', 'actor_id' => $b->id]);

        // Deciding twice is refused.
        $this->actingStaff($b)->from(self::ADMIN.'/approvals')->post(self::ADMIN."/approvals/{$req->id}/reject", ['note' => 'Changed my mind'])
            ->assertSessionHasErrors(['action' => __('errors.staff_change.not_pending')]);
    }

    public function test_nobody_changes_or_approves_changes_about_themselves_not_even_super_admin(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        $b = $this->member('bravo@example.test', [StaffRole::SecurityAdmin]);
        $root = $this->member('root@example.test', [StaffRole::SuperAdmin]);

        $this->propose($a, $a, 'grant', StaffRole::SuperAdmin)->assertSessionHasErrors(['action' => __('errors.staff_change.self')]);
        $this->propose($root, $root, 'revoke', StaffRole::SuperAdmin)->assertSessionHasErrors(['action' => __('errors.staff_change.self')]);
        $this->assertSame(0, StaffChangeRequest::query()->count());

        // A proposes removing B's admin role: B (the subject) may not decide it.
        $this->propose($a, $b, 'revoke', StaffRole::SecurityAdmin);
        $req = StaffChangeRequest::query()->sole();
        $this->actingStaff($b)->from(self::ADMIN.'/approvals')->post(self::ADMIN."/approvals/{$req->id}/reject", ['note' => 'I object to this'])
            ->assertSessionHasErrors(['action' => __('errors.staff_change.self_approval')]);

        // Super admin proposing: still needs someone else.
        $this->propose($root, $a, 'grant', StaffRole::Publisher);
        $own = StaffChangeRequest::query()->where('maker_staff_id', $root->id)->sole();
        $this->actingStaff($root)->from(self::ADMIN.'/approvals')->post(self::ADMIN."/approvals/{$own->id}/approve")
            ->assertSessionHasErrors(['action' => __('errors.staff_change.self_approval')]);
    }

    public function test_database_refuses_self_approval_even_if_code_were_bypassed(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        $t = $this->member('target@example.test', []);
        $req = StaffChangeRequest::query()->create(['kind' => 'staff.role_change', 'payload' => ['action' => 'grant', 'role' => 'analyst', 'staff_id' => $t->id], 'reason' => 'direct insert test', 'maker_staff_id' => $a->id, 'target_staff_id' => $t->id]);
        foreach ([$a->id, $t->id] as $checker) {
            try {
                DB::transaction(fn () => DB::table('staff_change_requests')->where('id', $req->id)->update(['checker_staff_id' => $checker, 'state' => 'applied', 'decided_at' => now()]));
                $this->fail('Self-approval accepted by the database');
            } catch (QueryException $e) {
                $this->assertMatchesRegularExpression('/maker_not_checker|checker_not_target/', $e->getMessage());
            }
        }
    }

    public function test_reject_and_withdraw(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        $b = $this->member('bravo@example.test', [StaffRole::SecurityAdmin]);
        $t = $this->member('target@example.test', []);

        $this->propose($a, $t, 'grant', StaffRole::Analyst);
        $first = StaffChangeRequest::query()->latest()->first();
        $this->actingStaff($b)->post(self::ADMIN."/approvals/{$first->id}/reject", ['note' => 'Not needed now'])->assertSessionHas('status');
        $this->assertSame('rejected', $first->fresh()->state);
        $this->assertSame([], $t->fresh()->roles());

        $this->propose($a, $t, 'grant', StaffRole::Analyst);
        $second = StaffChangeRequest::query()->where('state', 'pending')->sole();
        $this->actingStaff($b)->from(self::ADMIN.'/approvals')->post(self::ADMIN."/approvals/{$second->id}/cancel")->assertSessionHasErrors('action'); // only the maker
        $this->actingStaff($a)->post(self::ADMIN."/approvals/{$second->id}/cancel")->assertSessionHas('status');
        $this->assertSame('cancelled', $second->fresh()->state);
    }

    public function test_proposing_and_deciding_need_a_fresh_code(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        $t = $this->member('target@example.test', []);
        $this->actingStaff($a, freshStepUp: false)->post(self::ADMIN.'/staff/'.$t->id.'/role-changes', ['action' => 'grant', 'role' => 'analyst', 'reason' => 'Needs reports access'])
            ->assertRedirect(self::ADMIN.'/step-up');
        $this->assertSame(0, StaffChangeRequest::query()->count());
    }

    public function test_pages_render_in_all_three_languages(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        foreach (['en', 'si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $expected = __('admin.nav.approvals');
            foreach (['/', '/staff', '/approvals', '/audit', '/staff/'.$a->id] as $path) {
                $this->actingStaff($a)->get(self::ADMIN.$path.'?lang='.$loc)->assertOk()->assertSee($expected);
            }
        }
    }
}
