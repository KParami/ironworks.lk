<?php

namespace Tests\Feature\Config;

use App\Domain\Config\Models\ConfigVersion;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\TestCase;

/** IW-021: typed settings, draft → approval by another publisher → immutable versions, /config with ETag. */
class ConfigRegistryTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

    /** @param list<StaffRole> $roles */
    private function member(string $email, array $roles): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, ucfirst(strtok($email, '@')), self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    private function as(StaffUser $s): static
    {
        $now = now()->getTimestamp();

        return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
    }

    private function newDraft(StaffUser $editor): ConfigVersion
    {
        $this->as($editor)->post(self::ADMIN.'/settings/drafts')->assertRedirect();

        return ConfigVersion::query()->where('created_by_staff_id', $editor->id)->where('state', 'draft')->latest()->firstOrFail();
    }

    /** @param array<string, mixed> $fields */
    private function save(StaffUser $editor, ConfigVersion $draft, array $fields): TestResponse
    {
        return $this->as($editor)->from(self::ADMIN.'/settings/drafts/'.$draft->id)->post(self::ADMIN.'/settings/drafts/'.$draft->id, $fields);
    }

    private function submit(StaffUser $editor, ConfigVersion $draft, ?string $at = null): TestResponse
    {
        return $this->as($editor)->from(self::ADMIN.'/settings/drafts/'.$draft->id)
            ->post(self::ADMIN.'/settings/drafts/'.$draft->id.'/submit', ['reason' => 'Planned maintenance window tonight', 'effective_at' => $at]);
    }

    private function approve(StaffUser $publisher): TestResponse
    {
        $req = StaffChangeRequest::query()->where('kind', 'config.publish')->where('state', 'pending')->sole();

        return $this->as($publisher)->from(self::ADMIN.'/approvals')->post(self::ADMIN."/approvals/{$req->id}/approve");
    }

    public function test_registry_rejects_unknown_keys_markup_and_out_of_range_values(): void
    {
        $r = ConfigRegistry::validate([
            'db.password' => 'x', 'limits.max_upload_mb' => 500, 'app.min_version.android' => '1.2',
            'announcement.text' => ['en' => '<script>alert(1)</script>', 'si' => '', 'ta' => ''],
            'support.email' => 'not-an-email', 'maintenance.enabled' => 'yes',
        ]);
        $this->assertSame(['db.password', 'limits.max_upload_mb', 'app.min_version.android', 'announcement.text', 'support.email', 'maintenance.enabled'], array_keys($r['errors']));
        $this->assertSame([], ConfigRegistry::validate(['limits.max_upload_mb' => 10, 'announcement.text' => ['en' => 'Hello', 'si' => 'ආයුබෝවන්', 'ta' => 'வணக்கம்']])['errors']);
    }

    public function test_public_config_works_without_sign_in_with_defaults_and_etag(): void
    {
        $res = $this->getJson('/api/v1/config')->assertOk()
            ->assertJsonPath('version', 0)->assertJsonPath('maintenance.enabled', false)
            ->assertJsonPath('min_app_version.android', '0.1.0')->assertJsonPath('flags.file_uploads', false);
        $this->assertStringContainsString('public', (string) $res->headers->get('Cache-Control'));
        $etag = (string) $res->headers->get('ETag');
        $this->assertNotSame('', $etag);
        $this->get('/api/v1/config', ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_editor_drafts_another_publisher_approves_and_the_app_sees_the_new_version(): void
    {
        $editor = $this->member('editor@example.test', [StaffRole::ContentEditor]);
        $publisher = $this->member('publisher@example.test', [StaffRole::Publisher]);
        $oldEtag = (string) $this->getJson('/api/v1/config')->headers->get('ETag');

        $draft = $this->newDraft($editor);
        $this->save($editor, $draft, ['maintenance__enabled' => '1', 'maintenance__message' => ['en' => 'Back at 6 am', 'si' => 'පෙ.ව. 6 ට නැවත', 'ta' => 'காலை 6 மணிக்கு மீண்டும்']])
            ->assertSessionHas('status', __('admin.config.saved'));
        $this->submit($editor, $draft)->assertSessionHas('status', __('admin.proposal_sent'));
        $this->assertSame('pending', $draft->fresh()->state);
        $this->getJson('/api/v1/config')->assertJsonPath('maintenance.enabled', false); // nothing live yet

        // The editor cannot approve their own change; the publisher can.
        $this->approve($editor)->assertSessionHasErrors(['action' => __('errors.staff_change.self_approval')]);
        $this->assertSame('pending', $draft->fresh()->state);
        $this->approve($publisher)->assertSessionHas('status', __('admin.approved'));

        $res = $this->getJson('/api/v1/config')->assertJsonPath('version', 1)->assertJsonPath('maintenance.enabled', true)
            ->assertJsonPath('maintenance.message.si', 'පෙ.ව. 6 ට නැවත');
        $this->assertNotSame($oldEtag, $res->headers->get('ETag'));
        $this->assertDatabaseHas('audit_events', ['action' => 'config.published', 'actor_id' => $publisher->id]);
    }

    public function test_invalid_values_are_refused_in_the_editor(): void
    {
        $editor = $this->member('editor@example.test', [StaffRole::ContentEditor]);
        $draft = $this->newDraft($editor);
        $this->save($editor, $draft, ['limits__max_upload_mb' => '999', 'support__email' => 'nope', 'announcement__text' => ['en' => '<b>x</b>', 'si' => '', 'ta' => '']])
            ->assertSessionHasErrors(['limits__max_upload_mb', 'support__email', 'announcement__text']);
        $this->assertSame(20, $draft->fresh()->values['limits.max_upload_mb']);
    }

    public function test_scheduled_publish_goes_live_at_its_time(): void
    {
        $editor = $this->member('editor@example.test', [StaffRole::ContentEditor]);
        $publisher = $this->member('publisher@example.test', [StaffRole::Publisher]);
        $draft = $this->newDraft($editor);
        $this->save($editor, $draft, ['announcement__enabled' => '1']);
        $at = now()->addHours(2)->timezone('Asia/Colombo')->format('Y-m-d\TH:i');
        $this->submit($editor, $draft, $at)->assertSessionHas('status');
        $this->approve($publisher);

        $this->getJson('/api/v1/config')->assertJsonPath('version', 0)->assertJsonPath('announcement.enabled', false);
        $this->travel(3)->hours();
        $this->getJson('/api/v1/config')->assertJsonPath('version', 1)->assertJsonPath('announcement.enabled', true);
    }

    public function test_published_versions_are_immutable_and_rollback_creates_a_new_version(): void
    {
        $editor = $this->member('editor@example.test', [StaffRole::ContentEditor]);
        $publisher = $this->member('publisher@example.test', [StaffRole::Publisher]);
        foreach (['10', '5'] as $mb) {
            $d = $this->newDraft($editor);
            $this->save($editor, $d, ['limits__max_upload_mb' => $mb]);
            $this->submit($editor, $d);
            $this->approve($publisher);
        }
        $this->getJson('/api/v1/config')->assertJsonPath('version', 2)->assertJsonPath('limits.max_upload_mb', 5);

        $v1 = ConfigVersion::query()->where('version', 1)->sole();
        try {
            DB::transaction(fn () => DB::table('config_versions')->where('id', $v1->id)->update(['values' => json_encode(['limits.max_upload_mb' => 1])]));
            $this->fail('Published version was edited');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // Restore v1 → new draft → approval → v3 with v1's values; v1 and v2 untouched.
        $this->as($editor)->post(self::ADMIN.'/settings/drafts', ['from_version' => 1])->assertRedirect();
        $rollback = ConfigVersion::query()->where('state', 'draft')->sole();
        $this->assertSame(10, $rollback->values['limits.max_upload_mb']);
        $this->submit($editor, $rollback);
        $this->approve($publisher);
        $this->getJson('/api/v1/config')->assertJsonPath('version', 3)->assertJsonPath('limits.max_upload_mb', 10);
        $this->assertSame(3, ConfigVersion::query()->where('state', 'published')->count());
    }

    public function test_reject_and_withdraw_return_the_draft_correctly(): void
    {
        $editor = $this->member('editor@example.test', [StaffRole::ContentEditor]);
        $publisher = $this->member('publisher@example.test', [StaffRole::Publisher]);
        $d = $this->newDraft($editor);
        $this->save($editor, $d, ['module__file_uploads' => ['customer' => '1', 'provider' => '1', 'min_app_version' => '0.0.0']]);
        $this->submit($editor, $d);
        $req = StaffChangeRequest::query()->where('state', 'pending')->sole();
        $this->as($editor)->post(self::ADMIN."/approvals/{$req->id}/cancel")->assertSessionHas('status');
        $this->assertSame('draft', $d->fresh()->state);

        $this->submit($editor, $d);
        $req2 = StaffChangeRequest::query()->where('state', 'pending')->sole();
        $this->as($publisher)->post(self::ADMIN."/approvals/{$req2->id}/reject", ['note' => 'Scanner not ready (OD-12)'])->assertSessionHas('status');
        $this->assertSame('rejected', $d->fresh()->state);
        $this->getJson('/api/v1/config')->assertJsonPath('flags.file_uploads', false);
    }

    public function test_permissions_and_draft_ownership(): void
    {
        $editor = $this->member('editor@example.test', [StaffRole::ContentEditor]);
        $editor2 = $this->member('editor2@example.test', [StaffRole::ContentEditor]);
        $publisher = $this->member('publisher@example.test', [StaffRole::Publisher]);
        $verifier = $this->member('verifier@example.test', [StaffRole::Verifier]);

        $this->as($verifier)->get(self::ADMIN.'/settings')->assertForbidden();
        $this->as($publisher)->get(self::ADMIN.'/settings')->assertOk();
        $this->as($publisher)->post(self::ADMIN.'/settings/drafts')->assertForbidden(); // publishers approve, they do not draft

        $d = $this->newDraft($editor);
        $this->save($editor2, $d, ['limits__max_upload_mb' => '3'])->assertSessionHasErrors('action'); // not their draft
        $this->assertSame(20, $d->fresh()->values['limits.max_upload_mb']);
        $this->submit($editor, $d)->assertSessionHasErrors(['action' => __('errors.config.no_changes')]);
    }

    public function test_settings_pages_in_three_languages(): void
    {
        $editor = $this->member('editor@example.test', [StaffRole::ContentEditor]);
        $d = $this->newDraft($editor);
        foreach (['en', 'si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $label = __('admin.config.keys.maintenance_enabled');
            $this->as($editor)->get(self::ADMIN.'/settings?lang='.$loc)->assertOk()->assertSee($label);
            $this->as($editor)->get(self::ADMIN.'/settings/drafts/'.$d->id.'?lang='.$loc)->assertOk()->assertSee($label);
        }
    }
}
