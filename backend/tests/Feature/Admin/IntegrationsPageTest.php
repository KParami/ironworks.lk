<?php

namespace Tests\Feature\Admin;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use App\Infrastructure\Scanning\ImageSanitizerScanner;
use App\Infrastructure\Scanning\MalwareScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** IW-121: launch settings page (read-only, never shows secret values) and the pictures-only scanner. */
class IntegrationsPageTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

    private function staffWith(StaffRole $role): StaffUser
    {
        $s = app(StaffAccountService::class)->create(strtolower($role->name).'@example.test', 'Staff', self::phrase(), [$role]);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    private function asStaff(StaffUser $s): static
    {
        $now = now()->getTimestamp();

        return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
    }

    private function admin(string $path): string
    {
        return self::ADMIN.$path;
    }

    public function test_page_shows_whether_keys_are_set_but_never_the_keys(): void
    {
        config(['ironworks.sms.driver' => 'notifylk', 'ironworks.sms.notifylk.user_id' => '99999', 'ironworks.sms.notifylk.api_key' => 'SECRET-KEY-VALUE-xyz',
            'ironworks.sms.notifylk.sender_id' => 'IronWorks', 'ironworks.files.scanner' => 'images']);
        $staff = $this->staffWith(StaffRole::TechnicalOperator);
        foreach (['en', 'si', 'ta'] as $l) {
            $html = $this->asStaff($staff)->get($this->admin("/integrations?lang={$l}"))->assertOk()->assertSee(__('admin.nav.integrations', [], $l))->getContent();
            $this->assertStringNotContainsString('SECRET-KEY-VALUE-xyz', $html);
            $this->assertStringNotContainsString('99999', $html);
            $this->assertMatchesRegularExpression('#id="int-sms".*?state ok#s', $html);
        }
    }

    public function test_staff_without_the_permission_cannot_open_it(): void
    {
        $this->asStaff($this->staffWith(StaffRole::Moderator))->get($this->admin('/integrations'))->assertForbidden();
        $this->flushSession();
        $this->get($this->admin('/integrations'))->assertRedirect();
    }

    public function test_scanner_releases_redrawn_pictures_only(): void
    {
        $dir = sys_get_temp_dir().'/iw-scan-'.uniqid();
        mkdir($dir);
        $img = imagecreatetruecolor(4, 4);
        imagejpeg($img, "{$dir}/a.jpg");
        imagepng($img, "{$dir}/b.png");
        file_put_contents("{$dir}/c.pdf", "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        file_put_contents("{$dir}/d.jpg", "<?php echo 'x'; ?>"); // pretends to be a picture
        $s = new ImageSanitizerScanner;
        $this->assertSame(MalwareScanner::CLEAN, $s->scan("{$dir}/a.jpg"));
        $this->assertSame(MalwareScanner::CLEAN, $s->scan("{$dir}/b.png"));
        $this->assertSame(MalwareScanner::UNAVAILABLE, $s->scan("{$dir}/c.pdf"));
        $this->assertSame(MalwareScanner::UNAVAILABLE, $s->scan("{$dir}/d.jpg"));
        $this->assertSame(MalwareScanner::UNAVAILABLE, $s->scan("{$dir}/missing.jpg"));
        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);
    }
}
