<?php

namespace App\Http\Middleware;

use App\Domain\Config\Services\FeatureGate;
use App\Support\Api\DomainException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `module:<name>[,customer|provider|any]` on routes that start NEW activity (CFG-05).
 * Off → 403 feature.disabled. App older than the module's minimum (X-App-Version) → 426.
 */
class RequireModule
{
    public function __construct(private readonly FeatureGate $gate) {}

    public function handle(Request $request, Closure $next, string $module, string $audience = 'any'): Response
    {
        if (! $this->gate->enabled($module, $audience)) {
            throw new DomainException('feature.disabled', 403);
        }
        if ($this->gate->appTooOld($module, $request->headers->get('X-App-Version'))) {
            throw new DomainException('app.update_required', 426);
        }

        return $next($request);
    }
}
