<?php

namespace App\Providers;

use App\Domain\Identity\Services\TokenService;
use App\Infrastructure\Sms\FakeSmsGateway;
use App\Infrastructure\Sms\NullSmsGateway;
use App\Infrastructure\Sms\SmsGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // SMS adapter (API-08). Only 'null' and 'fake' exist until a provider is approved (OD-10).
        $this->app->singleton(SmsGateway::class, function () {
            return match (config('ironworks.sms.driver')) {
                'null', null, '' => new NullSmsGateway,
                // Mocks only on a developer laptop or in automated tests — never staging/production.
                'fake' => app()->environment(['local', 'testing'])
                    ? new FakeSmsGateway
                    : throw new InvalidArgumentException('The fake SMS driver is allowed only in local and testing environments.'),
                default => throw new InvalidArgumentException('Unknown SMS driver.'),
            };
        });
    }

    public function boot(): void
    {
        // Bearer-token guard for the API (ADR-004). Used as middleware('auth:api').
        Auth::viaRequest('ironworks-token', fn (Request $request) => app(TokenService::class)->userFromRequest($request));
    }
}
