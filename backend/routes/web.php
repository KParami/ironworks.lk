<?php

use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\StaffAdminController;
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

        // Staff & Permissions (IW-020). Every page names its permission; changes need a fresh code.
        Route::get('/staff', [StaffAdminController::class, 'index'])->middleware('staff.can:staff.view')->name('staff.index');
        Route::get('/staff/{staffId}', [StaffAdminController::class, 'show'])->whereUuid('staffId')->middleware('staff.can:staff.view')->name('staff.show');
        Route::post('/staff/{staffId}/role-changes', [StaffAdminController::class, 'proposeRoleChange'])->whereUuid('staffId')
            ->middleware(['staff.can:staff.roles.propose', 'staff.step-up'])->name('staff.role-changes');

        // Approval queue: visible to anyone who can view the dashboard; each item is checked again on decide.
        Route::get('/approvals', [ApprovalController::class, 'index'])->middleware('staff.can:dashboard.view')->name('approvals.index');
        Route::post('/approvals/{requestId}/approve', [ApprovalController::class, 'approve'])->whereUuid('requestId')->middleware(['staff.can:dashboard.view', 'staff.step-up'])->name('approvals.approve');
        Route::post('/approvals/{requestId}/reject', [ApprovalController::class, 'reject'])->whereUuid('requestId')->middleware(['staff.can:dashboard.view', 'staff.step-up'])->name('approvals.reject');
        Route::post('/approvals/{requestId}/cancel', [ApprovalController::class, 'cancel'])->whereUuid('requestId')->middleware('staff.can:dashboard.view')->name('approvals.cancel');

        Route::get('/audit', [AuditController::class, 'index'])->middleware('staff.can:audit.view')->name('audit.index');
    });
});

Route::get('/', function () {
    return view('welcome');
});
