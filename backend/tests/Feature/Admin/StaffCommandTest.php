<?php

namespace Tests\Feature\Admin;

use App\Domain\Staff\Models\StaffUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffCommandTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

    public function test_create_staff_with_hidden_password_prompt(): void
    {
        $this->artisan('ironworks:staff-create', ['email' => 'first.admin@example.test', '--name' => 'First Admin', '--role' => ['security_admin']])
            ->expectsQuestion('Password (min 12 characters, upper + lower case + number)', self::phrase())
            ->expectsQuestion('Repeat password', self::phrase())
            ->assertSuccessful();
        $staff = StaffUser::query()->where('email', 'first.admin@example.test')->firstOrFail();
        $this->assertSame(['security_admin'], $staff->roles());
        $this->assertFalse($staff->hasMfa());
        $this->assertTrue($staff->mfa_enrol_by->isFuture());
    }

    public function test_weak_password_and_unknown_role_are_refused(): void
    {
        $this->artisan('ironworks:staff-create', ['email' => 'weak@example.test', '--name' => 'Weak'])
            ->expectsQuestion('Password (min 12 characters, upper + lower case + number)', 'short')
            ->expectsQuestion('Repeat password', 'short')
            ->assertFailed();
        $this->artisan('ironworks:staff-create', ['email' => 'x@example.test', '--name' => 'X', '--role' => ['god_mode']])->assertFailed();
        $this->assertSame(0, StaffUser::query()->count());
    }

    public function test_manage_suspend_unlock_and_reissue(): void
    {
        $staff = $this->enrolled();
        $this->artisan('ironworks:staff', ['action' => 'suspend', 'email' => $staff->email])->assertSuccessful();
        $this->assertSame('suspended', $staff->fresh()->status);
        $this->artisan('ironworks:staff', ['action' => 'reissue-mfa', 'email' => $staff->email])->assertSuccessful();
        $this->assertFalse($staff->fresh()->hasMfa());
        $this->artisan('ironworks:staff', ['action' => 'explode', 'email' => $staff->email])->assertFailed();
        $this->artisan('ironworks:staff', ['action' => 'suspend', 'email' => 'nobody@example.test'])->assertFailed();
    }
}
