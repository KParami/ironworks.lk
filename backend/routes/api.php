<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use Illuminate\Support\Facades\Route;

/*
| API v1 — prefix /api/v1 (set in bootstrap/app.php).
| Every route added here must exist in docs/api/openapi/ironworks-api-v1.yaml first (ADR-009)
| and must have an authorization check unless it is deliberately public (SEC-02).
| tests/Feature/Api/RouteContractTest.php enforces both.
*/

Route::get('/health', HealthController::class)->name('api.v1.health');

// Public sign-in endpoints. Extra coarse throttle on top of the per-number/per-address rules in OtpService.
Route::middleware('throttle:30,1')->group(function () {
    Route::post('/auth/otp/request', [AuthController::class, 'requestOtp'])->name('api.v1.auth.otp.request');
    Route::post('/auth/otp/verify', [AuthController::class, 'verifyOtp'])->name('api.v1.auth.otp.verify');
    Route::post('/auth/refresh', [AuthController::class, 'refresh'])->name('api.v1.auth.refresh');
});

Route::middleware('auth:api')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
    Route::get('/me', [MeController::class, 'show'])->name('api.v1.me.show');
    Route::patch('/me', [MeController::class, 'update'])->name('api.v1.me.update');
    Route::get('/me/sessions', [MeController::class, 'sessions'])->name('api.v1.me.sessions');
    Route::delete('/me/sessions/{sessionId}', [MeController::class, 'revokeSession'])->whereUuid('sessionId')->name('api.v1.me.sessions.revoke');
});
