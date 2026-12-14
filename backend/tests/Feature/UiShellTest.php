<?php

namespace Tests\Feature;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\TestCase;

/** IW-050s: website/admin shell — popups script only with the page nonce, no inline handlers, dashboard counts only. */
class UiShellTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

    private function member(array $roles, string $email): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, 'Staff', self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    private function asStaff(StaffUser $s): static
    {
        $this->flushSession();
        $now = now()->getTimestamp();

        return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
    }

    public function test_website_loads_the_popup_script_with_the_csp_nonce_only(): void
    {
        $res = $this->get('http://localhost/')->assertOk();
        $csp = (string) $res->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'nonce-([A-Za-z0-9+\\/=]+)'/", $csp);
        preg_match("/script-src 'nonce-([A-Za-z0-9+\\/=]+)'/", $csp, $m);
        $html = $res->getContent();
        $this->assertStringContainsString('<script src="/js/iw-ui.js" nonce="'.$m[1].'" defer></script>', $html);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertDoesNotMatchRegularExpression('/\son(click|submit|load)=/i', $html);
        $this->assertFileExists(public_path('js/iw-ui.js'));
        // Messages are placed with textContent only, never as HTML.
        $js = file_get_contents(public_path('js/iw-ui.js'));
        $this->assertStringNotContainsString('innerHTML = opts', $js);
        $this->assertStringNotContainsString('innerHTML = text', $js);
    }

    public function test_admin_dashboard_shows_counts_and_grouped_menu(): void
    {
        $admin = $this->member([StaffRole::SuperAdmin], 'ui-admin@example.test');
        $res = $this->asStaff($admin)->get('http://'.config('ironworks.hosts.admin').'/')->assertOk()
            ->assertSee('id="kpi-users"', false)->assertSee('id="kpi-requests"', false)->assertSee(__('admin.grp.marketplace'));
        $this->assertStringContainsString('/js/iw-ui.js', $res->getContent());

        $agent = $this->member([StaffRole::SupportAgent], 'ui-agent@example.test');
        $this->asStaff($agent)->get('http://'.config('ironworks.hosts.admin').'/')->assertOk()
            ->assertDontSee('id="kpi-invoices"', false)->assertDontSee('id="kpi-verification"', false)->assertSee('id="kpi-support"', false);
    }
}
