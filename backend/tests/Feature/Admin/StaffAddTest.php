<?php

namespace Tests\Feature\Admin;

use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffInvite;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** IW-138: add staff with roles in the console (two people), then a one-time set-up link for their password. */
class StaffAddTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

    /** @param list<StaffRole> $roles */
    private function member(string $email, array $roles): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, ucfirst(strtok($email, '@')), self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null, 'last_login_at' => now()])->save();

        return $s->fresh();
    }

    private function as(StaffUser $s): static
    {
        $now = now()->getTimestamp();

        return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
    }

    private function add(StaffUser $maker, array $over = [])
    {
        return $this->as($maker)->from(self::ADMIN.'/staff/new')->post(self::ADMIN.'/staff', array_merge([
            'name' => 'Nimali Support', 'email' => 'nimali@example.test', 'roles' => ['support_agent', 'moderator'], 'reason' => 'New support person for launch week',
        ], $over));
    }

    public function test_add_needs_a_second_admin_then_creates_the_account_with_roles(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        $b = $this->member('bravo@example.test', [StaffRole::SecurityAdmin]);
        $this->as($a)->get(self::ADMIN.'/staff/new')->assertOk()->assertSee(__('admin.roles.support_agent'))->assertSee(__('admin.perm.support_cases'));

        $this->add($a)->assertRedirect(self::ADMIN.'/staff');
        $this->assertNull(StaffUser::query()->where('email', 'nimali@example.test')->first()); // nothing until approved
        $req = StaffChangeRequest::query()->where('kind', 'staff.create')->sole();
        $this->assertArrayNotHasKey('password', $req->payload);

        $this->as($a)->from(self::ADMIN.'/approvals')->post(self::ADMIN."/approvals/{$req->id}/approve")->assertSessionHasErrors('action');
        $this->as($b)->from(self::ADMIN.'/approvals')->post(self::ADMIN."/approvals/{$req->id}/approve", ['note' => 'OK'])->assertSessionHas('status');

        $new = StaffUser::query()->where('email', 'nimali@example.test')->sole();
        $this->assertEqualsCanonicalizing(['support_agent', 'moderator'], $new->roles());
        $this->assertNull($new->last_login_at);
        $this->assertDatabaseHas('staff_role_assignments', ['staff_user_id' => $new->id, 'role' => 'moderator', 'granted_by_staff_id' => $a->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'staff.created', 'actor_id' => $b->id]);
    }

    public function test_refusals_email_taken_super_admin_and_no_permission(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        $mod = $this->member('mod@example.test', [StaffRole::Moderator]);
        $this->add($a, ['email' => 'mod@example.test'])->assertSessionHasErrors(['action' => __('errors.staff.email_taken')]);
        $this->add($a, ['roles' => ['super_admin']])->assertSessionHasErrors(['action' => __('errors.staff_change.not_allowed')]);
        $this->add($a); // pending
        $this->add($a)->assertSessionHasErrors(['action' => __('errors.staff.email_taken')]); // already waiting
        $this->as($mod)->get(self::ADMIN.'/staff/new')->assertForbidden();
        $this->as($mod)->post(self::ADMIN.'/staff', ['name' => 'X', 'email' => 'x@example.test', 'roles' => ['analyst'], 'reason' => 'Trying without permission'])->assertForbidden();
        $this->assertSame(1, StaffChangeRequest::query()->where('kind', 'staff.create')->count());
    }

    public function test_set_up_link_works_once_expires_and_only_for_new_accounts(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        $new = app(StaffAccountService::class)->create('new@example.test', 'New', self::phrase(), [StaffRole::Analyst]);

        $r = $this->as($a)->from(self::ADMIN.'/staff/'.$new->id)->post(self::ADMIN.'/staff/'.$new->id.'/invite')->assertSessionHas('invite_link');
        $link = (string) session('invite_link');
        $token = basename($link);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertDatabaseMissing('staff_invites', ['token_hash' => $token]); // only the hash is stored
        $this->assertDatabaseHas('staff_invites', ['token_hash' => hash('sha256', $token)]);

        $pw = self::phrase().'-new';   // made at run time: no password-looking text in the code
        $other = 'X'.self::phrase();
        $this->get(self::ADMIN.'/welcome/'.$token)->assertOk()->assertSee(__('admin.st_welcome_title'))->assertDontSee(__('errors.staff_invite.invalid'));
        $this->post(self::ADMIN.'/welcome/'.$token, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post(self::ADMIN.'/welcome/'.$token, ['password' => $pw, 'password_confirmation' => $pw])->assertRedirect(self::ADMIN.'/login');
        $this->assertTrue(Hash::check($pw, $new->fresh()->password));
        // second use refused
        $this->get(self::ADMIN.'/welcome/'.$token)->assertOk()->assertSee(__('errors.staff_invite.invalid'));
        $this->post(self::ADMIN.'/welcome/'.$token, ['password' => $other, 'password_confirmation' => $other])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check($pw, $new->fresh()->password));

        // expired link refused
        $r2 = $this->as($a)->from(self::ADMIN.'/staff/'.$new->id)->post(self::ADMIN.'/staff/'.$new->id.'/invite');
        $t2 = basename((string) session('invite_link'));
        StaffInvite::query()->where('token_hash', hash('sha256', $t2))->update(['expires_at' => now()->subMinute()]);
        $this->get(self::ADMIN.'/welcome/'.$t2)->assertSee(__('errors.staff_invite.invalid'));

        // accounts that already signed in never get a link (that would be a password reset by another person)
        $this->as($a)->from(self::ADMIN.'/staff/'.$a->id)->post(self::ADMIN.'/staff/'.$a->id.'/invite')->assertSessionHasErrors('action');
        $new->forceFill(['last_login_at' => now()])->save();
        $this->as($a)->from(self::ADMIN.'/staff/'.$new->id)->post(self::ADMIN.'/staff/'.$new->id.'/invite')->assertSessionHasErrors(['action' => __('errors.staff_invite.not_allowed')]);
        $this->get(self::ADMIN.'/welcome/'.str_repeat('a', 64))->assertSee(__('errors.staff_invite.invalid'));
    }

    public function test_pages_in_three_languages(): void
    {
        $a = $this->member('alpha@example.test', [StaffRole::SecurityAdmin]);
        foreach (['en', 'si', 'ta'] as $l) {
            $this->as($a)->get(self::ADMIN.'/staff/new?lang='.$l)->assertOk()->assertSee(__('admin.st_add_title', [], $l));
        }
    }
}
