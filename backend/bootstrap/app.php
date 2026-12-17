<?php

use App\Http\Middleware\AdminSurface;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnforceIdempotency;
use App\Http\Middleware\GuestFirstPage;
use App\Http\Middleware\PortalActor;
use App\Http\Middleware\PublicSite;
use App\Http\Middleware\RequireModule;
use App\Http\Middleware\RequireProviderRole;
use App\Http\Middleware\RequireStaffPermission;
use App\Http\Middleware\RequireStaffStepUp;
use App\Http\Middleware\ResolveActorContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocaleFromRequest;
use App\Http\Middleware\SiteAuthenticate;
use App\Http\Middleware\StaffAuthenticate;
use App\Support\Api\ApiExceptionRenderer;
use App\Support\Api\DomainException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Runs first for every request so logs and error bodies carry the same ID.
        $middleware->prepend(AssignRequestId::class);
        $middleware->append(SetLocaleFromRequest::class);
        $middleware->append(SecurityHeaders::class);
        // Admin host settings (own cookie, CSP) must be set before the session starts.
        $middleware->append(AdminSurface::class);
        $middleware->alias([
            'actor' => ResolveActorContext::class,
            'idempotent' => EnforceIdempotency::class,
            'provider' => RequireProviderRole::class,
            'module' => RequireModule::class,
            'staff' => StaffAuthenticate::class,
            'staff.step-up' => RequireStaffStepUp::class,
            'staff.can' => RequireStaffPermission::class,
            'site' => PublicSite::class,
            'site.auth' => SiteAuthenticate::class,
            'site.guest-page' => GuestFirstPage::class,
            'portal' => PortalActor::class,
        ]);
        // API callers get a 401 JSON error, never a redirect to a login page.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api', 'api/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API (and any JSON client) gets the stable error envelope from docs/api/openapi.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api', 'api/*') || $request->expectsJson()) {
                return ApiExceptionRenderer::render($e, $request);
            }

            if ($e instanceof DomainException) {
                // A business rule reached a web page outside a controller's own handling (e.g. a module switched off
                // in route middleware): show the normal error page with that status instead of a 500.
                return app(ExceptionHandler::class)->render($request, new HttpException($e->status, __('errors.'.$e->errorCode)));
            }

            return null; // web pages keep Laravel's normal error pages
        });
    })->create();
