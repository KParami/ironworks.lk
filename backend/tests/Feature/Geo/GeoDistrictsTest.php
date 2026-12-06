<?php

namespace Tests\Feature\Geo;

use App\Domain\Config\Models\ConfigVersion;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Geo\GeoService;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\TestCase;

/** IW-023 / GEO-01 / OD-05: 9 provinces, 25 districts in 3 languages; open districts set by admin with approval. */
class GeoDistrictsTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

    public function test_all_provinces_and_districts_exist_with_three_language_names(): void
    {
        $this->assertSame(9, DB::table('provinces')->count());
        $this->assertSame(25, DB::table('districts')->count());
        $this->assertSame(0, DB::table('districts')->where(fn ($q) => $q->where('name_si', '')->orWhere('name_ta', '')->orWhere('name_en', ''))->count());

        $res = $this->getJson('/api/v1/geo/districts')->assertOk()->assertJsonCount(9, 'data');
        $all = collect($res->json('data'))->flatMap(fn ($p) => $p['districts']);
        $this->assertCount(25, $all);
        $this->assertSame(['LK-11', 'LK-12', 'LK-13'], $all->where('open', true)->pluck('code')->values()->all()); // pilot direction
        $this->assertSame('ගම්පහ', $all->firstWhere('code', 'LK-12')['name']['si']);
        $this->assertSame('யாழ்ப்பாணம்', $all->firstWhere('code', 'LK-41')['name']['ta']);

        $etag = (string) $res->headers->get('ETag');
        $this->get('/api/v1/geo/districts', ['If-None-Match' => $etag])->assertStatus(304);
        $this->getJson('/api/v1/config')->assertJsonPath('districts_open', ['LK-11', 'LK-12', 'LK-13']);
    }

    public function test_open_district_list_is_validated(): void
    {
        $this->assertArrayHasKey('geo.open_districts', ConfigRegistry::validate(['geo.open_districts' => ['LK-99']])['errors']);
        $this->assertArrayHasKey('geo.open_districts', ConfigRegistry::validate(['geo.open_districts' => ['LK-11', 'LK-11']])['errors']);
        $this->assertArrayHasKey('geo.open_districts', ConfigRegistry::validate(['geo.open_districts' => 'LK-11'])['errors']);
        $ok = ConfigRegistry::validate(['geo.open_districts' => ['LK-21', 'LK-11']]);
        $this->assertSame(['LK-11', 'LK-21'], $ok['values']['geo.open_districts']); // official order
    }

    public function test_admin_opens_kandy_through_the_approval_flow(): void
    {
        $make = function (string $email, StaffRole $role) {
            $s = app(StaffAccountService::class)->create($email, ucfirst(strtok($email, '@')), self::phrase(), [$role]);
            $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

            return $s->fresh();
        };
        $editor = $make('editor@example.test', StaffRole::ContentEditor);
        $publisher = $make('publisher@example.test', StaffRole::Publisher);
        $as = function ($s) {
            $now = now()->getTimestamp();

            return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
        };

        $as($editor)->post(self::ADMIN.'/settings/drafts');
        $draft = ConfigVersion::query()->where('state', 'draft')->sole();
        $url = self::ADMIN.'/settings/drafts/'.$draft->id;
        $as($editor)->get($url)->assertOk()->assertSee('Kandy')->assertSee(__('admin.config.keys.geo_open_districts'));
        $as($editor)->get($url.'?lang=si')->assertOk()->assertSee('මහනුවර');
        $as($editor)->get($url.'?lang=ta')->assertOk()->assertSee('கண்டி');
        $as($editor)->from($url)->post($url, ['geo__open_districts' => ['', 'LK-11', 'LK-12', 'LK-13', 'LK-21']])->assertSessionHasNoErrors();
        $as($editor)->post($url.'/submit', ['reason' => 'Open Kandy for the second pilot phase'])->assertSessionHas('status');
        $this->assertFalse(app(GeoService::class)->isOpen('LK-21')); // not before approval
        $req = StaffChangeRequest::query()->where('state', 'pending')->sole();
        $as($publisher)->post(self::ADMIN."/approvals/{$req->id}/approve")->assertSessionHas('status', __('admin.approved'));

        $this->assertTrue(app(GeoService::class)->isOpen('LK-21'));
        $this->getJson('/api/v1/config')->assertJsonPath('districts_open', ['LK-11', 'LK-12', 'LK-13', 'LK-21']);
    }

    public function test_reference_data_cannot_be_dropped_while_referenced(): void
    {
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('provinces')->where('code', 'LK-1')->delete()); // districts reference it
    }
}
