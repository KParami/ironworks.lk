<?php

namespace App\Providers;

use App\Domain\Config\Services\ConfigService;
use App\Domain\Identity\Services\TokenService;
use App\Infrastructure\Push\FakePushGateway;
use App\Infrastructure\Push\FcmPushGateway;
use App\Infrastructure\Push\NullPushGateway;
use App\Infrastructure\Push\PushGateway;
use App\Infrastructure\Scanning\FakeScanner;
use App\Infrastructure\Scanning\ImageSanitizerScanner;
use App\Infrastructure\Scanning\MalwareScanner;
use App\Infrastructure\Scanning\NullScanner;
use App\Infrastructure\Sms\FakeSmsGateway;
use App\Infrastructure\Sms\NotifyLkSmsGateway;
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
        // SMS adapter (API-08). 'null' until a provider is chosen and approved (OD-10); 'notifylk' refuses to start without
        // its three credentials.
        $this->app->singleton(SmsGateway::class, function () {
            return match (config('ironworks.sms.driver')) {
                'null', null, '' => new NullSmsGateway,
                // Mocks only on a developer laptop or in automated tests — never staging/production.
                'fake' => app()->environment(['local', 'testing'])
                    ? new FakeSmsGateway
                    : throw new InvalidArgumentException('The fake SMS driver is allowed only in local and testing environments.'),
                // The sender ID is not secret: Settings may override the server value (IW-106).
                'notifylk' => new NotifyLkSmsGateway((string) config('ironworks.sms.notifylk.user_id'), (string) config('ironworks.sms.notifylk.api_key'),
                    (string) ((app(ConfigService::class)->effectiveValues()['notify.sms.sender_id'] ?? '') ?: config('ironworks.sms.notifylk.sender_id'))),
                default => throw new InvalidArgumentException('Unknown SMS driver.'),
            };
        });

        // Push adapter (IW-104). 'null' until the owner approves a Firebase project; a selected but unconfigured 'fcm'
        // stops the app from starting instead of silently not sending.
        $this->app->singleton(PushGateway::class, function () {
            return match (config('ironworks.push.driver')) {
                'null', null, '' => new NullPushGateway,
                'fake' => app()->environment(['local', 'testing'])
                    ? new FakePushGateway
                    : throw new InvalidArgumentException('The fake push driver is allowed only in local and testing environments.'),
                'fcm' => FcmPushGateway::fromFile((string) config('ironworks.push.fcm_project'), (string) config('ironworks.push.fcm_credentials')),
                default => throw new InvalidArgumentException('Unknown push driver.'),
            };
        });

        // Upload malware scanner (SEC-05). 'null' keeps every upload in quarantine until OD-12 is decided.
        $this->app->singleton(MalwareScanner::class, function () {
            return match (config('ironworks.files.scanner')) {
                'null', null, '' => new NullScanner,
                // Pictures only (re-drawn on upload); documents stay in quarantine (IW-121).
                'images' => new ImageSanitizerScanner,
                'fake' => app()->environment(['local', 'testing'])
                    ? new FakeScanner
                    : throw new InvalidArgumentException('The fake malware scanner is allowed only in local and testing environments.'),
                default => throw new InvalidArgumentException('Unknown malware scanner.'),
            };
        });
    }

    public function boot(): void
    {
        // Bearer-token guard for the API (ADR-004). Used as middleware('auth:api').
        Auth::viaRequest('ironworks-token', fn (Request $request) => app(TokenService::class)->userFromRequest($request));
    }
}
