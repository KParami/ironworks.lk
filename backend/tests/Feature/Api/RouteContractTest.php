<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Guards ADR-009 and SEC-02 automatically:
 *  1. every /api/v1 route is documented in docs/api/openapi/ironworks-api-v1.yaml
 *  2. every /api/v1 route requires authentication unless it is on the reviewed public list.
 */
class RouteContractTest extends TestCase
{
    private const PUBLIC = [
        'GET /health', 'GET /config', 'GET /geo/districts', 'POST /auth/otp/request', 'POST /auth/otp/verify', 'POST /auth/refresh',
        // Adverts (IW-071): live, sponsored-labelled campaigns only; counting is rate-limited and de-duplicated.
        'GET /ads', 'GET /ads/{campaignId}/creative', 'POST /ads/{campaignId}/events',
        // Service categories (IW-024): enabled titles only.
        'GET /categories',
        // Legal documents and help (IW-028/047): published texts only.
        'GET /legal', 'GET /legal/{kind}', 'GET /help',
        // Provider directory (IW-031): listed profiles, public fields only.
        'GET /providers', 'GET /providers/{providerId}',
        // Equipment rental (IW-091): listed items, price check; public fields only.
        'GET /rentals', 'GET /rentals/{itemId}', 'GET /rentals/{itemId}/price',
        // Building materials (IW-093): listed products, public fields only.
        'GET /materials', 'GET /materials/{productId}', 'GET /materials/compare',
        'GET /properties', 'GET /properties/{listingId}', 'GET /properties/compare',
        // Employment (IW-094): published vacancies, approximate workplace only.
        'GET /vacancies', 'GET /vacancies/{vacancyId}',
    ];

    /** @return array<string, true> "METHOD /path" from the OpenAPI file (simple line parser for our layout). */
    private function documented(): array
    {
        $ops = [];
        $path = null;
        foreach (file(base_path('../docs/api/openapi/ironworks-api-v1.yaml')) as $line) {
            if (preg_match('#^  (/\S*):\s*$#', $line, $m)) {
                $path = $m[1];
            } elseif ($path !== null && preg_match('#^    (get|post|put|patch|delete):#', $line, $m)) {
                $ops[strtoupper($m[1]).' '.$path] = true;
            } elseif (preg_match('#^\S#', $line)) {
                $path = null;
            }
        }

        return $ops;
    }

    public function test_every_api_route_is_documented_and_protected(): void
    {
        $documented = $this->documented();
        $this->assertNotEmpty($documented);

        foreach (Route::getRoutes() as $route) {
            $uri = '/'.ltrim($route->uri(), '/');
            if (! str_starts_with($uri, '/api/v1/') || str_starts_with($uri, '/api/v1/_test')) {
                continue;
            }
            $path = substr($uri, strlen('/api/v1'));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $op = $method.' '.$path;
                $this->assertArrayHasKey($op, $documented, "Route {$op} is missing from the OpenAPI contract");

                $authenticated = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth:'));
                $this->assertTrue($authenticated || in_array($op, self::PUBLIC, true), "Route {$op} has no authentication and is not on the public list");
            }
        }
    }
}
