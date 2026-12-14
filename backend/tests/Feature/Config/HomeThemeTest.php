<?php

namespace Tests\Feature\Config;

use App\Domain\Config\Models\ConfigVersion;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Config\Support\HomeSections;
use App\Domain\Config\Support\ThemeTokens;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-027: home sections per mode and theme versions (CFG-04, BRAND-01…05, MOB-C02). */
class HomeThemeTest extends TestCase
{
    use PublishesConfig, RefreshDatabase, StaffTestHelpers;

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

    /** @return array<string, mixed> the posted form for a draft, built from its stored values */
    private function form(ConfigVersion $draft): array
    {
        $v = $draft->fresh()->values;
        $out = ['theme' => $v['theme']];
        foreach (['customer', 'provider'] as $m) {
            $out['home__'.$m] = array_map(function (array $s) {
                $row = $s;
                $row['enabled'] = $s['enabled'] ? '1' : '0';
                $row['start_at'] = '';
                $row['end_at'] = '';
                foreach (['max', 'limit'] as $k) {
                    if (isset($row[$k])) {
                        $row[$k] = (string) $row[$k];
                    }
                }
                if (array_key_exists('action', $row) && $row['action'] === null) {
                    $row['action'] = '';
                }

                return $row;
            }, $v['home.'.$m]);
        }

        return $out;
    }

    public function test_defaults_are_valid_and_served_per_mode(): void
    {
        $this->assertSame([], ConfigRegistry::validate(ConfigRegistry::defaults())['errors']);
        $this->getJson('/api/v1/config')->assertOk()
            ->assertJsonPath('schema_version', ConfigRegistry::SCHEMA_VERSION)
            ->assertJsonPath('theme.light.primary', '#111111') // black, same as the app and website design (IW-110f)
            ->assertJsonPath('home.customer.0.type', 'quick_actions')
            ->assertJsonPath('home.customer.0.actions', ['post_job', 'find_providers', 'my_requests'])
            ->assertJsonPath('home.provider.0.actions', ['find_jobs', 'my_quotes', 'verification'])
            ->assertJsonPath('home_sections.0.id', 'start');
    }

    public function test_low_contrast_theme_is_rejected(): void
    {
        $theme = ThemeTokens::defaults();
        $theme['light']['on_primary'] = '#2A3644'; // dark text on dark primary
        $r = ConfigRegistry::validate(['theme' => $theme]);
        $this->assertSame('theme_contrast|light.on_primary/primary', $r['errors']['theme']);

        $bad = ThemeTokens::defaults();
        $bad['dark']['surface'] = 'red';
        $this->assertArrayHasKey('theme', ConfigRegistry::validate(['theme' => $bad])['errors']);
        $extra = ThemeTokens::defaults();
        $extra['light']['font'] = 'Comic Sans';
        $this->assertArrayHasKey('theme', ConfigRegistry::validate(['theme' => $extra])['errors']);
    }

    public function test_sections_only_allow_known_types_in_app_actions_and_plain_text(): void
    {
        $base = HomeSections::defaults()['customer'][0];
        $cases = [
            'unknown type' => ['type' => 'webview'] + $base,
            'external link' => ['actions' => ['https://evil.example']] + $base,
            'markup' => ['title' => ['en' => '<img src=x onerror=alert(1)>', 'si' => '', 'ta' => '']] + $base,
            'extra field' => $base + ['url' => 'https://example.test'],
            'bad id' => ['id' => 'Has Spaces'] + $base,
            'too many buttons' => ['actions' => ['post_job', 'find_providers', 'find_jobs', 'my_requests', 'my_quotes', 'my_projects', 'support']] + $base,
            'end before start' => ['start_at' => '2027-01-02T00:00Z', 'end_at' => '2027-01-01T00:00Z'] + $base,
        ];
        foreach ($cases as $name => $section) {
            $this->assertArrayHasKey('home.customer', ConfigRegistry::validate(['home.customer' => [$section]])['errors'], $name);
        }
        $this->assertArrayHasKey('home.customer', ConfigRegistry::validate(['home.customer' => [$base, $base]])['errors'], 'duplicate id');
    }

    public function test_hidden_and_out_of_window_sections_are_not_served(): void
    {
        $t = ['en' => 'Festival offer', 'si' => 'උත්සව දීමනාව', 'ta' => 'திருவிழா சலுகை'];
        $this->publishConfig(['home.customer' => [
            ['id' => 'off', 'type' => 'text', 'enabled' => false, 'title' => $t, 'body' => $t, 'start_at' => null, 'end_at' => null],
            ['id' => 'later', 'type' => 'announcement', 'enabled' => true, 'title' => $t, 'body' => $t, 'style' => 'success',
                'start_at' => now()->addDay()->toIso8601ZuluString(), 'end_at' => now()->addDays(3)->toIso8601ZuluString()],
        ]]);
        $this->getJson('/api/v1/config')->assertJsonCount(0, 'home.customer');
        $this->travel(2)->days();
        $this->getJson('/api/v1/config')->assertJsonCount(1, 'home.customer')->assertJsonPath('home.customer.0.title.si', 'උත්සව දීමනාව');
        $this->travel(2)->days();
        $this->getJson('/api/v1/config')->assertJsonCount(0, 'home.customer');
    }

    public function test_editor_builds_a_home_screen_another_publisher_approves_it(): void
    {
        $editor = $this->member('editor@example.test', [StaffRole::ContentEditor]);
        $publisher = $this->member('publisher@example.test', [StaffRole::Publisher]);
        $this->as($editor)->post(self::ADMIN.'/settings/drafts');
        $draft = ConfigVersion::query()->where('state', 'draft')->sole();
        $url = self::ADMIN.'/settings/drafts/'.$draft->id;

        // Add a banner to the provider home, then move it to the top.
        $this->as($editor)->from($url)->post($url, $this->form($draft) + ['op' => 'add:home.provider:banner'])->assertSessionHasNoErrors();
        $sections = $draft->fresh()->values['home.provider'];
        $this->assertSame('banner', $sections[1]['type']);
        $form = $this->form($draft);
        $form['home__provider'][1]['enabled'] = '1';
        $form['home__provider'][1]['title'] = ['en' => 'Get verified', 'si' => 'සත්‍යාපනය වන්න', 'ta' => 'சரிபார்க்கப்படுங்கள்'];
        $form['home__provider'][1]['body'] = ['en' => 'Verified providers win more jobs.', 'si' => 'සත්‍යාපිත සපයන්නන්ට වැඩි රැකියා.', 'ta' => 'சரிபார்க்கப்பட்டவர்களுக்கு அதிக வேலைகள்.'];
        $form['home__provider'][1]['action'] = 'verification';
        $this->as($editor)->from($url)->post($url, $form + ['op' => 'up:home.provider:1'])->assertSessionHasNoErrors();
        $this->assertSame('banner', $draft->fresh()->values['home.provider'][0]['type']);

        // A low-contrast theme in the same draft is refused and nothing is saved.
        $bad = $this->form($draft);
        $bad['theme']['dark']['on_surface'] = '#2A2C30';
        $this->as($editor)->from($url)->post($url, $bad)->assertSessionHasErrors('theme');
        $this->assertSame('#E5E7EB', $draft->fresh()->values['theme']['dark']['on_surface']);

        // Preview shows both modes; then approval publishes it.
        $this->as($editor)->get($url)->assertOk()->assertSee(__('admin.config.preview'))->assertSee('Get verified');
        $this->as($editor)->post($url.'/submit', ['reason' => 'Push providers to verification'])->assertSessionHas('status');
        $req = StaffChangeRequest::query()->where('state', 'pending')->sole();
        $this->as($publisher)->post(self::ADMIN."/approvals/{$req->id}/approve")->assertSessionHas('status', __('admin.approved'));

        $this->getJson('/api/v1/config')->assertJsonPath('home.provider.0.action', 'verification')
            ->assertJsonPath('home.provider.0.title.ta', 'சரிபார்க்கப்படுங்கள்');
    }

    public function test_delete_section_and_pages_in_three_languages(): void
    {
        $editor = $this->member('editor@example.test', [StaffRole::ContentEditor]);
        $this->as($editor)->post(self::ADMIN.'/settings/drafts');
        $draft = ConfigVersion::query()->where('state', 'draft')->sole();
        $url = self::ADMIN.'/settings/drafts/'.$draft->id;
        $this->as($editor)->from($url)->post($url, $this->form($draft) + ['op' => 'delete:home.customer:1'])->assertSessionHasNoErrors();
        $this->assertCount(1, $draft->fresh()->values['home.customer']);
        foreach (['en', 'si', 'ta'] as $loc) {
            app()->setLocale($loc);
            $this->as($editor)->get($url.'?lang='.$loc)->assertOk()->assertSee(__('admin.config.keys.home_provider'))->assertSee(__('admin.config.token.primary'));
        }
    }
}
