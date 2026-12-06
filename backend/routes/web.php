<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\StaffAuthController;
use Illuminate\Support\Facades\Route;

// Admin console: only on its own host (admin.ironworks.lk; admin.localhost on a laptop). SUR-03.
Route::domain((string) config('ironworks.hosts.admin'))->name('admin.')->group(function () {
    Route::get('/login', [StaffAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [StaffAuthController::class, 'login'])->name('login.submit');
    Route::get('/mfa/setup', [StaffAuthController::class, 'showSetup'])->name('mfa.setup');
    Route::post('/mfa/setup', [StaffAuthController::class, 'confirmSetup'])->name('mfa.setup.submit');
    Route::get('/mfa', [StaffAuthController::class, 'showChallenge'])->name('mfa');
    Route::post('/mfa', [StaffAuthController::class, 'challenge'])->name('mfa.submit');

    Route::middleware('staff')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('/logout', [StaffAuthController::class, 'logout'])->name('logout');
        Route::get('/step-up', [StaffAuthController::class, 'showStepUp'])->name('step-up');
        Route::post('/step-up', [StaffAuthController::class, 'stepUp'])->name('step-up.submit');

        Route::middleware('staff.step-up')->group(function () {
            Route::get('/security', [SecurityController::class, 'show'])->name('security');
            Route::post('/security/recovery-codes', [SecurityController::class, 'regenerateRecoveryCodes'])->name('security.recovery-codes');
        });
    });
});

Route::get('/', function () {
    return view('welcome');
});
