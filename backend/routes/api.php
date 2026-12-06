<?php

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

/*
| API v1 — prefix /api/v1 (set in bootstrap/app.php).
| Every route added here must exist in docs/api/openapi/ironworks-api-v1.yaml first (ADR-009)
| and must have an authorization policy unless it is deliberately public (SEC-02).
*/

Route::get('/health', HealthController::class)->name('api.v1.health');
