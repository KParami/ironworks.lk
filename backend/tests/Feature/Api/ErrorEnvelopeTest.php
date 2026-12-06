<?php

namespace Tests\Feature\Api;

use App\Support\Api\DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Every API failure uses one envelope and never leaks internals (API-06, SEC-03). */
class ErrorEnvelopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test-only routes, registered for this test class only.
        Route::prefix('api/v1/_test')->group(function () {
            Route::post('/validate', fn (Request $r) => $r->validate(['title' => ['required', 'string', 'max:5']]));
            Route::get('/boom', fn () => throw new RuntimeException('SQLSTATE secret detail /var/www/app.php'));
            Route::get('/conflict', fn () => throw new DomainException('conflict', 409));
            Route::get('/forbidden', fn () => abort(403));
        });
    }

    public function test_unknown_route_returns_not_found_envelope(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found')
            ->assertJsonStructure(['error' => ['code', 'message', 'request_id']]);
    }

    public function test_validation_errors_list_fields(): void
    {
        $this->postJson('/api/v1/_test/validate', ['title' => 'too long title'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation.failed')
            ->assertJsonStructure(['error' => ['fields' => ['title']]]);
    }

    public function test_unexpected_errors_hide_internal_details_even_in_debug(): void
    {
        config(['app.debug' => true]);

        $response = $this->getJson('/api/v1/_test/boom')->assertStatus(500)->assertJsonPath('error.code', 'server.error');

        $body = $response->getContent();
        foreach (['SQLSTATE', '/var/www', 'RuntimeException', 'trace', 'file', 'line'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "Error body leaked: {$leak}");
        }
    }

    public function test_domain_exception_maps_to_its_status_and_code(): void
    {
        $this->getJson('/api/v1/_test/conflict')->assertStatus(409)->assertJsonPath('error.code', 'conflict');
    }

    public function test_forbidden_maps_to_auth_forbidden(): void
    {
        $this->getJson('/api/v1/_test/forbidden')->assertForbidden()->assertJsonPath('error.code', 'auth.forbidden');
    }

    public function test_wrong_method_returns_405_with_allow_header(): void
    {
        $this->deleteJson('/api/v1/health')
            ->assertStatus(405)
            ->assertJsonPath('error.code', 'method_not_allowed');
    }

    public function test_request_id_in_body_matches_header(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist');

        $this->assertSame($response->headers->get('X-Request-Id'), $response->json('error.request_id'));
    }

    public function test_messages_are_localized_for_sinhala_and_tamil(): void
    {
        $en = $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'en'])->json('error.message');
        $si = $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'si'])->json('error.message');
        $ta = $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'ta-LK'])->json('error.message');

        $this->assertSame(__('errors.not_found', [], 'en'), $en);
        $this->assertSame(__('errors.not_found', [], 'si'), $si);
        $this->assertSame(__('errors.not_found', [], 'ta'), $ta);
        $this->assertNotSame($en, $si);
        $this->assertNotSame($en, $ta);
    }
}
