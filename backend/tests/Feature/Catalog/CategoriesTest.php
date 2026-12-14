<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CategoryImporter;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use App\Support\Api\DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\TestCase;

/** IW-024 acceptance: seeded categories in en/si/ta, idempotent import, staff edits kept, public tree. */
class CategoriesTest extends TestCase
{
    use RefreshDatabase, StaffTestHelpers;

    private function member(array $roles, string $email = 'pub@example.test'): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, 'Staff', self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    private function asStaff(StaffUser $s, bool $stepUp = true): static
    {
        $this->flushSession();
        $now = now()->getTimestamp();

        return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now] + ($stepUp ? ['staff.step_up_at' => $now] : []));
    }

    public function test_seed_is_loaded_with_three_languages_and_reimport_changes_nothing(): void
    {
        $this->assertSame(235, Category::query()->count());
        $this->assertSame(11, Category::query()->where('level', 'family')->count());
        $c = Category::query()->where('code', 'C.12')->sole();
        $this->assertSame('Gates (swing/sliding/manual/automatic)', $c->title['en']);
        $this->assertNotSame('', $c->title['si']);
        $this->assertNotSame('', $c->title['ta']);
        $this->assertSame('C', $c->parent->code);
        $this->assertSame(0, Category::query()->where('titles_reviewed', true)->count()); // drafts until a native speaker reviews

        $r = app(CategoryImporter::class)->import(database_path('data/service_categories_v1.csv'));
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 235], $r);
        $this->artisan('ironworks:categories-import --dry-run')->expectsOutputToContain('unchanged 235')->assertSuccessful();
        $this->assertSame(235, Category::query()->count());
    }

    public function test_bad_file_imports_nothing(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cat');
        file_put_contents($path, "code,parent_code,level,title_en,title_si,title_ta,workflow,role_eligibility,verification_level,alert_tags,proposed_pilot_enabled\n"
            ."Z,,family,New family,,,service_request,SERVICE_PROVIDER,standard,z,yes\nZ.01,Q,leaf,Orphan,,,service_request,SERVICE_PROVIDER,standard,z,yes\n");
        try {
            app(CategoryImporter::class)->import($path);
            $this->fail('invalid file accepted');
        } catch (DomainException $e) {
            $this->assertSame('categories.invalid_row', $e->errorCode);
        }
        $this->assertFalse(Category::query()->where('code', 'Z')->exists());
        unlink($path);
    }

    public function test_public_tree_follows_language_and_only_shows_enabled_categories(): void
    {
        $si = $this->getJson('/api/v1/categories?locale=si')->assertOk()->assertHeader('Cache-Control', 'max-age=300, public');
        $fam = collect($si->json('data'))->firstWhere('code', 'C');
        $this->assertSame(Category::query()->where('code', 'C')->sole()->title['si'], $fam['title']);
        $this->assertContains('C.12', array_column($fam['children'], 'code'));
        // R2 modules (materials, labour, rental) start switched off.
        $codes = collect($this->getJson('/api/v1/categories')->json('data'))->pluck('code')->all();
        $this->assertNotContains('I', $codes);
        $this->assertSame([], $this->getJson('/api/v1/categories?module=materials')->json('data'));
        $this->assertArrayNotHasKey('role', $fam['children'][0]);
        // ETag: unchanged tree → 304.
        $etag = $si->headers->get('ETag');
        $this->getJson('/api/v1/categories?locale=si', ['If-None-Match' => $etag])->assertStatus(304);
        $this->getJson('/api/v1/categories?locale=xx')->assertStatus(422);
    }

    public function test_publisher_edits_titles_and_switches_off_and_import_keeps_the_edit(): void
    {
        $pub = $this->member([StaffRole::Publisher]);
        $c = Category::query()->where('code', 'C.12')->sole();
        $this->asStaff($pub)->get(self::ADMIN.'/categories')->assertOk()->assertSee('C.12');
        $etag = $this->getJson('/api/v1/categories')->headers->get('ETag');
        $form = ['title' => ['en' => 'Gates', 'si' => 'ගේට්ටු', 'ta' => 'வாயில்கள்'], 'synonyms' => ['en' => 'gate, gates', 'si' => 'ගේට්ටුව', 'ta' => ''], 'enabled' => '1', 'titles_reviewed' => '1'];
        $this->asStaff($pub, false)->post(self::ADMIN."/categories/{$c->id}", $form); // step-up required
        $this->assertSame('Gates (swing/sliding/manual/automatic)', $c->fresh()->title['en']);
        $this->asStaff($pub)->post(self::ADMIN."/categories/{$c->id}", $form)->assertSessionHas('status', __('admin.categories.saved'));
        $c->refresh();
        $this->assertSame(['ගේට්ටු', ['gate', 'gates'], true, true], [$c->title['si'], $c->synonyms['en'], $c->titles_edited, $c->titles_reviewed]);
        $this->assertNotSame($etag, $this->getJson('/api/v1/categories')->headers->get('ETag'));
        $this->assertDatabaseHas('audit_events', ['action' => 'category.updated']);

        app(CategoryImporter::class)->import(database_path('data/service_categories_v1.csv'));
        $this->assertSame('Gates', $c->fresh()->title['en']); // staff edit survives a re-import

        $this->asStaff($pub)->post(self::ADMIN."/categories/{$c->id}", ['enabled' => '0'] + $form);
        $leaves = collect($this->getJson('/api/v1/categories')->json('data'))->firstWhere('code', 'C')['children'];
        $this->assertNotContains('C.12', array_column($leaves, 'code'));
        $this->asStaff($pub)->post(self::ADMIN."/categories/{$c->id}", ['title' => ['en' => '<b>x</b>', 'si' => '', 'ta' => '']] + $form)->assertSessionHasErrors('title.en');
    }

    public function test_staff_without_content_rights_cannot_change_categories_and_codes_cannot_be_broken(): void
    {
        $agent = $this->member([StaffRole::SupportAgent], 'agent@example.test');
        $c = Category::query()->where('code', 'A.01')->sole();
        $this->asStaff($agent)->get(self::ADMIN.'/categories')->assertForbidden();
        $this->asStaff($agent)->post(self::ADMIN."/categories/{$c->id}", ['title' => ['en' => 'X'], 'enabled' => '0', 'titles_reviewed' => '0'])->assertForbidden();
        $this->assertTrue($c->fresh()->enabled);
        $this->expectException(QueryException::class);
        DB::table('categories')->where('id', $c->id)->update(['code' => 'bad code']);
    }

    /** @return list<string> codes of the siblings of $code (or of all families), in display order */
    private function order(?string $parentCode): array
    {
        $parent = $parentCode === null ? null : Category::query()->where('code', $parentCode)->value('id');

        return Category::query()->when($parent === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parent))
            ->orderBy('sort_order')->orderBy('code')->pluck('code')->all();
    }

    public function test_publisher_reorders_families_and_sub_categories_and_people_see_the_new_order(): void
    {
        $pub = $this->member([StaffRole::Publisher], 'pub-order@example.test');
        Category::query()->update(['enabled' => true]);
        $families = $this->order(null);
        $this->assertSame('A', $families[0]);
        $b = Category::query()->where('code', 'B')->sole();

        $this->asStaff($pub)->get(self::ADMIN.'/categories')->assertOk()->assertSee('id="move-B"', false)->assertSee('id="move-C.12"', false);
        $this->asStaff($pub, false)->post(self::ADMIN."/categories/{$b->id}/move/up")->assertRedirect(); // step-up first
        $this->assertSame($families, $this->order(null));
        $this->asStaff($pub)->post(self::ADMIN."/categories/{$b->id}/move/up")->assertSessionHas('status', __('admin.categories.moved'));
        $this->assertSame(['B', 'A'], array_slice($this->order(null), 0, 2));
        $this->asStaff($pub)->post(self::ADMIN."/categories/{$b->id}/move/up"); // already first: no change
        $this->assertSame(['B', 'A'], array_slice($this->order(null), 0, 2));
        $this->asStaff($pub)->post(self::ADMIN."/categories/{$b->id}/move/sideways")->assertNotFound();
        $this->assertSame('B', $this->getJson('/api/v1/categories?locale=en')->assertOk()->json('data.0.code'));

        $c12 = Category::query()->where('code', 'C.12')->sole();
        $before = $this->order('C');
        $pos = array_search('C.12', $before, true);
        $this->asStaff($pub)->post(self::ADMIN."/categories/{$c12->id}/move/up")->assertSessionHas('status');
        $after = $this->order('C');
        $this->assertSame('C.12', $after[$pos - 1]);
        $this->assertSame($before[$pos - 1], $after[$pos]);
        $this->assertSame(count($before), count($after));
        $this->assertSame($after, array_column(collect($this->getJson('/api/v1/categories?locale=en')->json('data'))->firstWhere('code', 'C')['children'], 'code'));
        $this->assertDatabaseHas('audit_events', ['action' => 'category.reordered']);

        // A re-import of the seed file keeps the order staff chose.
        app(CategoryImporter::class)->import(base_path('database/data/service_categories_v1.csv'));
        $this->assertSame(['B', 'A'], array_slice($this->order(null), 0, 2));
        $this->assertSame($after, $this->order('C'));
    }

    public function test_staff_without_publish_rights_cannot_reorder(): void
    {
        $draft = $this->member([StaffRole::ContentEditor], 'editor-order@example.test');
        $agent = $this->member([StaffRole::SupportAgent], 'agent-order@example.test');
        $b = Category::query()->where('code', 'B')->sole();
        $families = $this->order(null);
        $this->asStaff($draft)->get(self::ADMIN.'/categories')->assertOk()->assertDontSee('id="move-B"', false);
        $this->asStaff($draft)->post(self::ADMIN."/categories/{$b->id}/move/up")->assertForbidden();
        $this->asStaff($agent)->post(self::ADMIN."/categories/{$b->id}/move/up")->assertForbidden();
        $this->assertSame($families, $this->order(null));
    }

    public function test_category_tree_works_from_a_real_cache_store(): void
    {
        // Database/redis stores never unserialize objects; the tree must come back whole from the cache (IW-050r).
        config(['cache.default' => 'database']);
        Category::query()->update(['enabled' => true]);
        $first = app(CategoryService::class)->tree('en');
        $second = app(CategoryService::class)->tree('en'); // from the cache
        $this->assertNotSame([], $first);
        $this->assertSame($first, $second);
        $this->getJson('/api/v1/categories?locale=en')->assertOk()->assertJsonPath('data.0.code', $first[0]['code']);
    }

    public function test_website_lists_services_in_the_chosen_language(): void
    {
        $si = Category::query()->where('code', 'B.03')->sole()->title['si'];
        $this->get('http://localhost/services?lang=si')->assertOk()->assertSee($si)->assertSee(__('site.services', [], 'si'));
        $this->get('http://localhost/services?lang=en')->assertSee('Roof repair and leak rectification');
    }
}
