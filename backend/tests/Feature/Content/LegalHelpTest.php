<?php

namespace Tests\Feature\Content;

use App\Domain\Content\Models\HelpArticle;
use App\Domain\Content\Models\LegalDocument;
use App\Domain\Content\Models\PolicyAcceptance;
use App\Domain\Content\Services\LegalService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use App\Support\Api\DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** IW-028/047 acceptance: maker-checker legal publishing, frozen versions, acceptance per version, help articles, website pages. */
class LegalHelpTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase, StaffTestHelpers;

    private const SITE = 'http://localhost';

    private function member(array $roles, string $email): StaffUser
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

    private function form(string $en = 'Terms text v1', string $si = ''): array
    {
        return ['title' => ['en' => 'Terms of use', 'si' => $si === '' ? '' : 'භාවිත කොන්දේසි', 'ta' => ''],
            'body' => ['en' => $en, 'si' => $si, 'ta' => ''], 'requires_acceptance' => '1', 'change_note' => 'first'];
    }

    /** Editor drafts, publisher publishes — through the admin screens. */
    private function publishTerms(string $en = 'Terms text v1', string $si = ''): LegalDocument
    {
        $editor = StaffUser::query()->where('email', 'editor@example.test')->first() ?? $this->member([StaffRole::ContentEditor], 'editor@example.test');
        $pub = StaffUser::query()->where('email', 'pub@example.test')->first() ?? $this->member([StaffRole::Publisher], 'pub@example.test');
        $this->asStaff($editor)->post(self::ADMIN.'/legal/terms', $this->form($en, $si))->assertRedirect()->assertSessionHas('status');
        $draft = LegalDocument::query()->where('kind', 'terms')->where('status', 'draft')->sole();
        $this->asStaff($pub)->post(self::ADMIN."/legal/documents/{$draft->id}/publish")->assertSessionHas('status');

        return $draft->fresh();
    }

    public function test_maker_checker_publishing_and_permissions(): void
    {
        $editor = $this->member([StaffRole::ContentEditor], 'editor@example.test');
        $pub = $this->member([StaffRole::Publisher], 'pub@example.test');
        $agent = $this->member([StaffRole::SupportAgent], 'agent@example.test');

        $this->asStaff($agent)->get(self::ADMIN.'/legal')->assertForbidden();
        $this->asStaff($agent)->post(self::ADMIN.'/legal/terms', $this->form())->assertForbidden();
        $this->asStaff($editor, false)->post(self::ADMIN.'/legal/terms', $this->form());
        $this->assertSame(0, LegalDocument::query()->count(), 'step-up required');
        $this->asStaff($editor)->get(self::ADMIN.'/legal')->assertOk()->assertSee(__('admin.content.kind_terms'));
        $this->asStaff($editor)->post(self::ADMIN.'/legal/terms', $this->form())->assertSessionHas('status');
        $draft = LegalDocument::query()->sole();
        $this->assertSame(['draft', 1], [$draft->status, $draft->version]);
        // The editor has no publish permission at all.
        $this->asStaff($editor)->post(self::ADMIN."/legal/documents/{$draft->id}/publish")->assertForbidden();
        // A publisher cannot publish a draft they wrote themselves.
        $this->asStaff($pub)->post(self::ADMIN.'/legal/terms', $this->form('Edited by publisher'))->assertSessionHas('status');
        $this->asStaff($pub)->post(self::ADMIN."/legal/documents/{$draft->id}/publish")->assertSessionHasErrors();
        $this->assertSame('draft', $draft->fresh()->status);
        $this->asStaff($editor)->post(self::ADMIN.'/legal/terms', $this->form('Final v1'));
        $this->asStaff($pub)->get(self::ADMIN.'/legal/terms')->assertOk()->assertSee(__('admin.content.publish'));
        $this->asStaff($pub)->post(self::ADMIN."/legal/documents/{$draft->id}/publish")->assertSessionHas('status');
        $d = $draft->fresh();
        $this->assertSame(['published', $pub->id], [$d->status, $d->published_by_staff_id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'legal.published']);
        // Publishing it twice fails.
        $this->expectExceptionObject(new DomainException('legal.not_draft', 409));
        app(LegalService::class)->publish($pub, $d->id);
    }

    public function test_published_text_is_frozen_and_new_version_retires_the_old(): void
    {
        $v1 = $this->publishTerms();
        try {
            DB::transaction(fn () => DB::table('legal_documents')->where('id', $v1->id)->update(['body' => json_encode(['en' => 'sneaky edit'])]));
            $this->fail('published text must be frozen');
        } catch (QueryException) {
        }
        try {
            DB::transaction(fn () => DB::table('legal_documents')->where('id', $v1->id)->delete());
            $this->fail('published text cannot be deleted');
        } catch (QueryException) {
        }
        $v2 = $this->publishTerms('Terms text v2');
        $this->assertSame(2, $v2->version);
        $this->assertSame('retired', $v1->fresh()->status);
        $this->assertSame('Terms text v1', $v1->fresh()->body['en']);
        // Database rule: the drafter cannot be the publisher even if code is bypassed.
        $this->expectException(QueryException::class);
        DB::table('legal_documents')->insert(['id' => (string) Str::uuid(), 'kind' => 'privacy', 'version' => 1, 'title' => '{"en":"P"}', 'body' => '{"en":"P"}',
            'requires_acceptance' => true, 'status' => 'published', 'drafted_by_staff_id' => $v2->drafted_by_staff_id, 'published_by_staff_id' => $v2->drafted_by_staff_id,
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_api_reading_pending_and_acceptance_by_version(): void
    {
        $this->getJson('/api/v1/legal/terms')->assertNotFound();
        $this->getJson('/api/v1/me/policies/pending')->assertUnauthorized();
        $v1 = $this->publishTerms('English terms', 'සිංහල කොන්දේසි');
        $this->getJson('/api/v1/legal?locale=si')->assertOk()->assertJsonPath('data.0.title', 'භාවිත කොන්දේසි')->assertJsonMissingPath('data.0.body');
        $this->getJson('/api/v1/legal/terms?locale=si')->assertOk()->assertJsonPath('body', 'සිංහල කොන්දේසි')->assertJsonPath('translated', true);
        $this->getJson('/api/v1/legal/terms?locale=ta')->assertOk()->assertJsonPath('body', 'English terms')->assertJsonPath('translated', false);

        $u = $this->person('+94700000981');
        $h = $this->as($u);
        $this->getJson('/api/v1/me/policies/pending', $h)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.version', 1);
        $this->postJson('/api/v1/me/policies/accept', ['kind' => 'terms', 'version' => 7, 'locale' => 'si'], $h)->assertStatus(409)->assertJsonPath('error.code', 'legal.version_changed');
        $this->postJson('/api/v1/me/policies/accept', ['kind' => 'terms', 'version' => 1, 'locale' => 'si'], $h)->assertNoContent();
        $this->postJson('/api/v1/me/policies/accept', ['kind' => 'terms', 'version' => 1, 'locale' => 'si'], $h)->assertNoContent(); // harmless repeat
        $this->assertSame(1, PolicyAcceptance::query()->count());
        $this->assertDatabaseHas('policy_acceptances', ['user_id' => $u->id, 'document_id' => $v1->id, 'locale' => 'si', 'channel' => 'app']);
        $this->getJson('/api/v1/me/policies/pending', $h)->assertJsonCount(0, 'data');
        // Another person's acceptance is separate.
        $this->getJson('/api/v1/me/policies/pending', $this->as($this->person('+94700000982')))->assertJsonCount(1, 'data');
        // A new version asks again; the old version can no longer be accepted.
        $this->publishTerms('English terms v2');
        $this->getJson('/api/v1/me/policies/pending', $h)->assertJsonCount(1, 'data')->assertJsonPath('data.0.version', 2);
        $this->postJson('/api/v1/me/policies/accept', ['kind' => 'terms', 'version' => 1, 'locale' => 'en'], $h)->assertStatus(409);
    }

    public function test_help_articles_admin_api_and_audience(): void
    {
        $pub = $this->member([StaffRole::Publisher], 'pub@example.test');
        $editor = $this->member([StaffRole::ContentEditor], 'editor@example.test');
        $item = fn (string $slug, string $aud, bool $on, int $sort) => ['slug' => $slug, 'audience' => $aud, 'title' => ['en' => "Q {$slug}", 'si' => "ප්‍රශ්නය {$slug}", 'ta' => ''],
            'body' => ['en' => "A {$slug} <script>x</script>", 'si' => '', 'ta' => ''], 'sort_order' => $sort, 'published' => $on ? '1' : '0'];
        $this->asStaff($editor)->post(self::ADMIN.'/help', $item('a', 'all', true, 1))->assertForbidden();
        $this->asStaff($pub, false)->post(self::ADMIN.'/help', $item('a', 'all', true, 1));
        $this->assertSame(0, HelpArticle::query()->count(), 'step-up required');
        $this->asStaff($pub)->post(self::ADMIN.'/help', $item('a', 'all', true, 2))->assertSessionHas('status');
        $this->asStaff($pub)->post(self::ADMIN.'/help', $item('b', 'provider', true, 1));
        $this->asStaff($pub)->post(self::ADMIN.'/help', $item('c', 'customer', false, 3));
        $this->asStaff($pub)->post(self::ADMIN.'/help', $item('a', 'all', true, 9))->assertSessionHasErrors('slug'); // unique
        $this->asStaff($pub)->post(self::ADMIN.'/help', ['title' => ['en' => '<b>x</b>']] + $item('d', 'all', true, 1))->assertSessionHasErrors('title.en');
        $this->asStaff($pub)->get(self::ADMIN.'/help')->assertOk()->assertSee('Q b');

        $this->getJson('/api/v1/help')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.slug', 'b');
        $this->getJson('/api/v1/help?audience=customer&locale=si')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'ප්‍රශ්නය a')
            ->assertJsonPath('data.0.body', 'A a <script>x</script>'); // plain text, falls back to English; clients escape
        $a = HelpArticle::query()->where('slug', 'c')->sole();
        $this->asStaff($pub)->post(self::ADMIN."/help/{$a->id}", $item('c', 'customer', true, 3))->assertSessionHas('status');
        $this->getJson('/api/v1/help?audience=customer')->assertJsonCount(2, 'data');

        // Website: escaped, three languages.
        $page = $this->get(self::SITE.'/help?lang=si')->assertOk()->assertSee(__('site.help', [], 'si'))->assertSee('ප්‍රශ්නය a');
        $this->assertStringNotContainsString('<script>x</script>', $page->getContent());
        $this->get(self::SITE.'/help?lang=ta&for=provider')->assertOk()->assertSee(__('site.help_providers', [], 'ta'))->assertSee('Q b')->assertDontSee('Q c');
    }

    public function test_website_legal_pages_and_acceptance_on_the_web(): void
    {
        config(['ironworks.otp.test_code' => '246810']);
        $this->get(self::SITE.'/legal/terms')->assertNotFound();
        $this->get(self::SITE.'/legal/unknown')->assertNotFound();
        $this->publishTerms("Line one\nLine <b>two</b>", 'සිංහල පෙළ');
        $this->flushSession();
        $this->get(self::SITE.'/legal/terms?lang=si')->assertOk()->assertSee('සිංහල පෙළ')->assertSee('භාවිත කොන්දේසි')->assertDontSee(__('site.legal_english_only', [], 'si'));
        $en = $this->get(self::SITE.'/legal/terms?lang=ta')->assertOk()->assertSee(__('site.legal_english_only', [], 'ta'));
        $this->assertStringContainsString('Line &lt;b&gt;two&lt;/b&gt;', $en->getContent());
        $this->get(self::SITE.'/?lang=en')->assertSee(route('site.legal', 'terms'), false)->assertSee(route('site.help'), false);
        // Signed-out visitors cannot reach the acceptance page.
        $this->get(self::SITE.'/policies')->assertRedirect();

        $this->post(self::SITE.'/sign-in', ['phone' => '+94700000983']);
        $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect(self::SITE.'/policies'); // back to the page they wanted
        $this->get(self::SITE.'/account')->assertOk()->assertSee(__('site.policies_banner', [], 'en'));
        $this->get(self::SITE.'/policies')->assertOk()->assertSee(__('site.policy_accept', [], 'en'));
        $this->post(self::SITE.'/policies', ['kind' => 'terms', 'version' => 5])->assertRedirect(self::SITE.'/policies')->assertSessionHasErrors();
        $this->post(self::SITE.'/policies', ['kind' => 'terms', 'version' => 1])->assertRedirect(self::SITE.'/policies')->assertSessionHas('status');
        $this->assertDatabaseHas('policy_acceptances', ['kind' => 'terms', 'version' => 1, 'channel' => 'web', 'locale' => 'en']);
        $this->get(self::SITE.'/policies')->assertRedirect(self::SITE.'/account');
        $this->get(self::SITE.'/account')->assertDontSee(__('site.policies_banner', [], 'en'));
    }
}
