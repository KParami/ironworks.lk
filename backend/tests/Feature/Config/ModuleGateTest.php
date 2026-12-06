<?php

namespace Tests\Feature\Config;

use App\Domain\Config\Support\ConfigRegistry;
use App\Infrastructure\Scanning\MalwareScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-026 / CFG-05: module switches per mode, enforced by the server; switching off keeps obligations. */
class ModuleGateTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $ok = fn () => response()->json(['ok' => true]);
        Route::middleware(['auth:api', 'module:jobs,provider'])->post('/api/v1/_test/jobs-provider', $ok);
        Route::middleware(['auth:api', 'module:jobs,customer'])->post('/api/v1/_test/jobs-customer', $ok);
        Route::middleware(['auth:api', 'module:does_not_exist'])->post('/api/v1/_test/unknown', $ok);
    }

    public function test_switching_a_module_off_stops_new_activity_but_keeps_existing_work(): void
    {
        $owner = $this->person('+94700000301');
        $orgId = $this->postJson('/api/v1/organizations', ['legal_name' => 'Gate Steel', 'business_type' => 'private_company'], $this->as($owner, true))
            ->assertCreated()->json('id');

        $this->setModule('business_accounts', false, false);
        $this->postJson('/api/v1/organizations', ['legal_name' => 'Second Co', 'business_type' => 'other'], $this->as($owner, true))
            ->assertForbidden()->assertJsonPath('error.code', 'feature.disabled');
        // Existing business stays reachable (CFG-05 "disabled module keeps obligations").
        $this->getJson("/api/v1/organizations/{$orgId}", $this->as($owner))->assertOk();
        $this->getJson("/api/v1/organizations/{$orgId}/members", $this->as($owner))->assertOk();
    }

    public function test_existing_files_stay_downloadable_after_uploads_are_switched_off(): void
    {
        Storage::fake('ironworks_files');
        config(['ironworks.files.scanner' => 'fake']);
        $this->app->forgetInstance(MalwareScanner::class);
        $user = $this->person('+94700000302');
        $h = $this->as($user, true) + ['X-Actor-Id' => $user->personalActor->id];

        // Default: uploads off until OD-12.
        $this->postJson('/api/v1/files/upload-intents', ['purpose' => 'job_attachment', 'mime' => 'application/pdf', 'size_bytes' => 100], $h)
            ->assertForbidden()->assertJsonPath('error.code', 'feature.disabled');

        $this->setModule('file_uploads', true, true);
        $pdf = "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n";
        $intent = $this->postJson('/api/v1/files/upload-intents', ['purpose' => 'job_attachment', 'mime' => 'application/pdf', 'size_bytes' => strlen($pdf)], $this->as($user, true) + ['X-Actor-Id' => $user->personalActor->id])->assertCreated();
        $this->call('PUT', $intent->json('upload_url'), [], [], [], $this->transformHeadersToServerVars($this->as($user) + ['Accept' => 'application/json']), $pdf)->assertOk();

        $this->setModule('file_uploads', false, false);
        $id = $intent->json('file.id');
        $this->getJson("/api/v1/files/{$id}/download-url", $this->as($user) + ['X-Actor-Id' => $user->personalActor->id])->assertOk();
    }

    public function test_switches_are_per_mode(): void
    {
        $user = $this->person('+94700000303');
        $this->setModule('jobs', true, false);
        $this->postJson('/api/v1/_test/jobs-customer', [], $this->as($user))->assertOk();
        $this->postJson('/api/v1/_test/jobs-provider', [], $this->as($user))->assertForbidden();
        $this->postJson('/api/v1/_test/unknown', [], $this->as($user))->assertForbidden(); // unknown module = off
    }

    public function test_old_app_builds_are_asked_to_update_for_a_module(): void
    {
        $user = $this->person('+94700000304');
        $this->setModule('business_accounts', true, true, '2.0.0');
        $body = ['legal_name' => 'Version Co', 'business_type' => 'other'];
        $this->postJson('/api/v1/organizations', $body, $this->as($user, true) + ['X-App-Version' => '1.9.9'])
            ->assertStatus(426)->assertJsonPath('error.code', 'app.update_required');
        $this->postJson('/api/v1/organizations', $body, $this->as($user, true) + ['X-App-Version' => '2.0.0'])->assertCreated();
        $this->postJson('/api/v1/organizations', ['legal_name' => 'Web Co', 'business_type' => 'other'], $this->as($user, true))->assertCreated(); // web: no app header
    }

    public function test_public_config_lists_modules_per_mode_and_keeps_old_flags(): void
    {
        $this->setModule('rentals', false, true);
        $this->getJson('/api/v1/config')
            ->assertJsonPath('schema_version', ConfigRegistry::SCHEMA_VERSION)
            ->assertJsonPath('modules.rentals.customer', false)->assertJsonPath('modules.rentals.provider', true)
            ->assertJsonPath('flags.rentals', true)->assertJsonPath('flags.file_uploads', false);
    }

    public function test_module_values_are_validated(): void
    {
        $bad = ConfigRegistry::validate([
            'module.jobs' => ['customer' => 'yes', 'provider' => true, 'min_app_version' => '1.0.0'],
            'module.quotes' => ['customer' => true, 'provider' => true, 'min_app_version' => 'latest'],
            'module.reviews' => ['customer' => true, 'provider' => true, 'min_app_version' => '1.0.0', 'region' => 'all'],
        ]);
        $this->assertSame(['module.jobs', 'module.quotes', 'module.reviews'], array_keys($bad['errors']));
    }

    public function test_errors_are_translated(): void
    {
        $user = $this->person('+94700000305');
        $this->setModule('business_accounts', false, false);
        foreach (['si', 'ta'] as $loc) {
            $msg = $this->postJson('/api/v1/organizations', ['legal_name' => 'X Co', 'business_type' => 'other'], $this->as($user, true) + ['Accept-Language' => $loc])->json('error.message');
            $this->assertSame(__('errors.feature.disabled', [], $loc), $msg);
        }
    }
}
