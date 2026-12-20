<?php

namespace Tests\Feature\Content;

use App\Domain\Content\Models\HelpArticle;
use App\Domain\Content\Models\LegalDocument;
use App\Domain\Content\Services\ContentDraftImporter;
use App\Domain\Content\Services\LegalService;
use App\Domain\Content\Support\LegalPlaceholders;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use App\Support\Api\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** ADD-47: starter legal drafts (en/si/ta) and hidden help articles; placeholders filled from Settings at publish. */
class ContentDraftsTest extends TestCase
{
    use PublishesConfig, RefreshDatabase, StaffTestHelpers;

    private function member(array $roles, string $email): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, 'Staff', self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    private function company(): void
    {
        $this->publishConfig(['company.legal_name' => 'Example Platform (Pvt) Ltd', 'company.registration_no' => 'PV 000000',
            'company.address' => ['en' => '1 Example Road, Colombo', 'si' => '', 'ta' => ''], 'company.email' => 'help@example.test', 'company.phone' => '+94700000990']);
    }

    public function test_every_draft_file_exists_in_three_languages_with_known_placeholders_only(): void
    {
        $scripts = ['si' => '/\p{Sinhala}/u', 'ta' => '/\p{Tamil}/u'];
        foreach (LegalDocument::KINDS as $kind) {
            $d = ContentDraftImporter::readLegal($kind);
            foreach (['en', 'si', 'ta'] as $l) {
                $this->assertNotSame('', $d['title'][$l], "{$kind}.{$l} title");
                $this->assertGreaterThan(300, mb_strlen($d['body'][$l]), "{$kind}.{$l} body");
                $this->assertStringNotContainsString('<', $d['body'][$l], 'plain text only');
                if (isset($scripts[$l])) {
                    $this->assertMatchesRegularExpression($scripts[$l], $d['body'][$l]);
                }
            }
            $used = LegalPlaceholders::used([...$d['title'], ...$d['body']]);
            $this->assertSame([], LegalPlaceholders::unknown($used), $kind);
            // The same placeholders in every language (a translation must not drop the company name or contact).
            foreach (['si', 'ta'] as $l) {
                $this->assertEqualsCanonicalizing(LegalPlaceholders::used([$d['body']['en']]), LegalPlaceholders::used([$d['body'][$l]]), "{$kind}.{$l}");
            }
        }
        $faq = json_decode((string) file_get_contents(database_path('data/help/faq_v1.json')), true);
        $this->assertGreaterThanOrEqual(8, count($faq));
        foreach ($faq as $a) {
            foreach (['en', 'si', 'ta'] as $l) {
                $this->assertNotSame('', $a['title'][$l] ?? '');
                $this->assertNotSame('', $a['body'][$l] ?? '');
            }
            $this->assertContains($a['audience'], ['all', 'customer', 'provider']);
        }
    }

    public function test_command_loads_drafts_only_and_never_publishes(): void
    {
        $this->artisan('ironworks:content-drafts')->assertFailed();
        $this->member([StaffRole::SupportAgent], 'agent@example.test');
        $this->artisan('ironworks:content-drafts', ['--staff' => 'agent@example.test'])->assertFailed();
        $this->assertSame(0, LegalDocument::query()->count());

        $editor = $this->member([StaffRole::ContentEditor], 'editor@example.test');
        $this->artisan('ironworks:content-drafts', ['--staff' => 'editor@example.test'])->assertSuccessful();
        $this->assertSame(count(LegalDocument::KINDS), LegalDocument::query()->where('status', 'draft')->where('drafted_by_staff_id', $editor->id)->count());
        $this->assertFalse(LegalDocument::query()->where('kind', 'lease_terms')->value('requires_acceptance')); // never a sitewide prompt
        $this->assertSame(0, LegalDocument::query()->where('status', 'published')->count());
        $this->assertSame(['privacy', 'terms'], LegalDocument::query()->where('requires_acceptance', true)->orderBy('kind')->pluck('kind')->all());
        $this->assertSame(8, HelpArticle::query()->where('published', false)->count());
        $this->getJson('/api/v1/legal')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/help')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('audit_events', ['action' => 'content.drafts_imported']);

        // Running it again changes nothing; staff edits to drafts and articles are kept.
        LegalDocument::query()->where('kind', 'cookies')->update(['change_note' => 'edited by staff']);
        $this->artisan('ironworks:content-drafts', ['--staff' => 'editor@example.test'])->assertSuccessful();
        $this->assertSame(count(LegalDocument::KINDS), LegalDocument::query()->count());
        $this->assertSame('edited by staff', LegalDocument::query()->where('kind', 'cookies')->value('change_note'));
        $this->assertSame(8, HelpArticle::query()->count());
    }

    public function test_publishing_needs_company_details_and_freezes_the_filled_text(): void
    {
        $editor = $this->member([StaffRole::ContentEditor], 'editor@example.test');
        $pub = $this->member([StaffRole::Publisher], 'pub@example.test');
        app(ContentDraftImporter::class)->import($editor);
        $terms = LegalDocument::query()->where('kind', 'terms')->sole();

        // The publisher sees which settings are still empty.
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $pub->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now])
            ->get(self::ADMIN.'/legal/terms')->assertOk()->assertSee('Settings still empty')->assertSee('company.legal_name')->assertSee(__('admin.content.publish'));
        try {
            app(LegalService::class)->publish($pub, $terms->id);
            $this->fail('company details are required');
        } catch (DomainException $e) {
            $this->assertSame('legal.company_details_missing', $e->errorCode);
        }
        $this->assertSame('draft', $terms->fresh()->status);

        $this->company();
        $d = app(LegalService::class)->publish($pub, $terms->id);
        $this->assertSame('published', $d->status);
        foreach (['en', 'si', 'ta'] as $l) {
            $this->assertStringNotContainsString('{{', $d->body[$l]);
            $this->assertStringContainsString('Example Platform (Pvt) Ltd', $d->body[$l]);
            $this->assertStringContainsString('1 Example Road, Colombo', $d->body[$l]); // si/ta address empty → English
        }
        $this->assertStringContainsString('recovery period of 30 days', $d->body['en']);
        // A later settings change does not change the accepted text.
        $this->publishConfig(['company.legal_name' => 'Renamed Ltd']);
        $this->getJson('/api/v1/legal/terms?locale=si')->assertOk()->assertSee('Example Platform (Pvt) Ltd')->assertDontSee('Renamed Ltd');
        $this->get('http://localhost/legal/terms?lang=ta')->assertOk()->assertSee('Example Platform (Pvt) Ltd');
    }

    /** IW-132: kinds with an underscore (lease_terms) can be opened in the admin console. */
    public function test_lease_terms_kind_is_reachable(): void
    {
        $editor = $this->member([StaffRole::ContentEditor], 'editor2@example.test');
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $editor->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now])
            ->get(self::ADMIN.'/legal/lease_terms')->assertOk();
    }

    public function test_unknown_placeholder_is_refused(): void
    {
        $editor = $this->member([StaffRole::ContentEditor], 'editor@example.test');
        $pub = $this->member([StaffRole::Publisher], 'pub@example.test');
        $this->company();
        $d = app(LegalService::class)->saveDraft($editor, 'cookies', ['title' => ['en' => 'Cookies', 'si' => '', 'ta' => ''],
            'body' => ['en' => 'Write to {{company.bank_account_number}}', 'si' => '', 'ta' => ''], 'requires_acceptance' => false, 'change_note' => null]);
        $this->expectExceptionObject(new DomainException('legal.unknown_placeholder', 422));
        app(LegalService::class)->publish($pub, $d->id);
    }
}
