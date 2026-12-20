<?php

use App\Http\Controllers\Admin\AdController;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ContentController as AdminContentController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmploymentController as AdminEmploymentController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\IntegrationsController;
use App\Http\Controllers\Admin\LabourController as AdminLabourController;
use App\Http\Controllers\Admin\LegalHoldController;
use App\Http\Controllers\Admin\MaterialController as AdminMaterialController;
use App\Http\Controllers\Admin\NotificationChannelController;
use App\Http\Controllers\Admin\PrivacyRequestController;
use App\Http\Controllers\Admin\PropertyController as AdminPropertyController;
use App\Http\Controllers\Admin\ProviderController as AdminProviderController;
use App\Http\Controllers\Admin\RentalController as AdminRentalController;
use App\Http\Controllers\Admin\RequestController as AdminRequestController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\SafetyController as AdminSafetyController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffAdminController;
use App\Http\Controllers\Admin\StaffAuthController;
use App\Http\Controllers\Admin\StaffWelcomeController;
use App\Http\Controllers\Admin\SupportController;
use App\Http\Controllers\Admin\VerificationController;
use App\Http\Controllers\Site\BusinessAdsBillingController;
use App\Http\Controllers\Site\BusinessEmployerController;
use App\Http\Controllers\Site\BusinessHardwareController;
use App\Http\Controllers\Site\BusinessLabourController;
use App\Http\Controllers\Site\BusinessPropertyController;
use App\Http\Controllers\Site\BusinessRentalsController;
use App\Http\Controllers\Site\BusinessServicesController;
use App\Http\Controllers\Site\PortalController;
use App\Http\Controllers\Site\SiteContentController;
use App\Http\Controllers\Site\SiteController;
use App\Http\Controllers\Site\SiteJobController;
use App\Http\Controllers\Site\SiteLabourController;
use App\Http\Controllers\Site\SiteMaterialController;
use App\Http\Controllers\Site\SitePropertyController;
use App\Http\Controllers\Site\SiteRentalController;
use App\Http\Controllers\Site\SiteRequestController;
use App\Http\Controllers\Site\SiteRfqController;
use App\Http\Controllers\Site\SiteSafetyController;
use App\Http\Controllers\Site\SiteSeoController;
use App\Http\Controllers\Site\StartSellingController;
use Illuminate\Support\Facades\Route;

// Admin console: only on its own host (admin.ironworks.lk; admin.localhost on a laptop). SUR-03.
Route::domain((string) config('ironworks.hosts.admin'))->name('admin.')->group(function () {
    Route::get('/login', [StaffAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [StaffAuthController::class, 'login'])->name('login.submit');
    Route::get('/mfa/setup', [StaffAuthController::class, 'showSetup'])->name('mfa.setup');
    Route::post('/mfa/setup', [StaffAuthController::class, 'confirmSetup'])->name('mfa.setup.submit');
    // IW-138: one-time set-up link for staff added in the console (no sign-in yet).
    Route::get('/welcome/{token}', [StaffWelcomeController::class, 'show'])->where('token', '[0-9a-f]{64}')->middleware('throttle:20,1')->name('welcome');
    Route::post('/welcome/{token}', [StaffWelcomeController::class, 'store'])->where('token', '[0-9a-f]{64}')->middleware('throttle:10,1')->name('welcome.submit');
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
        Route::get('/staff/new', [StaffAdminController::class, 'create'])->middleware('staff.can:staff.roles.propose')->name('staff.create');
        Route::post('/staff', [StaffAdminController::class, 'store'])->middleware(['staff.can:staff.roles.propose', 'staff.step-up'])->name('staff.store');
        Route::post('/staff/{staffId}/invite', [StaffAdminController::class, 'invite'])->whereUuid('staffId')->middleware(['staff.can:staff.roles.propose', 'staff.step-up'])->name('staff.invite');
        Route::get('/staff/{staffId}', [StaffAdminController::class, 'show'])->whereUuid('staffId')->middleware('staff.can:staff.view')->name('staff.show');
        Route::post('/staff/{staffId}/role-changes', [StaffAdminController::class, 'proposeRoleChange'])->whereUuid('staffId')
            ->middleware(['staff.can:staff.roles.propose', 'staff.step-up'])->name('staff.role-changes');

        // Approval queue: visible to anyone who can view the dashboard; each item is checked again on decide.
        Route::get('/approvals', [ApprovalController::class, 'index'])->middleware('staff.can:dashboard.view')->name('approvals.index');
        Route::post('/approvals/{requestId}/approve', [ApprovalController::class, 'approve'])->whereUuid('requestId')->middleware(['staff.can:dashboard.view', 'staff.step-up'])->name('approvals.approve');
        Route::post('/approvals/{requestId}/reject', [ApprovalController::class, 'reject'])->whereUuid('requestId')->middleware(['staff.can:dashboard.view', 'staff.step-up'])->name('approvals.reject');
        Route::post('/approvals/{requestId}/cancel', [ApprovalController::class, 'cancel'])->whereUuid('requestId')->middleware('staff.can:dashboard.view')->name('approvals.cancel');

        Route::get('/integrations', [IntegrationsController::class, 'index'])->middleware('staff.can:system.health')->name('integrations.index');
        Route::get('/audit', [AuditController::class, 'index'])->middleware('staff.can:audit.view')->name('audit.index');

        // Legal holds (IW-018): block retention and account deletion for a subject while active.
        Route::get('/privacy/holds', [LegalHoldController::class, 'index'])->middleware('staff.can:privacy.manage')->name('privacy.holds');
        Route::post('/privacy/holds', [LegalHoldController::class, 'store'])->middleware(['staff.can:privacy.manage', 'staff.step-up'])->name('privacy.holds.store');
        Route::post('/privacy/holds/{holdId}/release', [LegalHoldController::class, 'release'])->whereUuid('holdId')->middleware(['staff.can:privacy.manage', 'staff.step-up'])->name('privacy.holds.release');
        // Platform income and expenses (IW-073, ADR-019).
        Route::get('/finance', [FinanceController::class, 'index'])->middleware('staff.can:finance.prepare|finance.approve')->name('finance.index');
        Route::get('/finance/export.csv', [FinanceController::class, 'export'])->middleware(['staff.can:finance.prepare|finance.approve', 'staff.step-up'])->name('finance.export');
        Route::get('/finance/new', [FinanceController::class, 'create'])->middleware('staff.can:finance.prepare')->name('finance.create');
        Route::post('/finance', [FinanceController::class, 'store'])->middleware(['staff.can:finance.prepare', 'staff.step-up'])->name('finance.store');
        Route::get('/finance/categories', [FinanceController::class, 'categories'])->middleware('staff.can:finance.prepare|finance.approve')->name('finance.categories');
        Route::post('/finance/categories', [FinanceController::class, 'storeCategory'])->middleware(['staff.can:finance.approve', 'staff.step-up'])->name('finance.categories.store');
        Route::post('/finance/categories/{categoryId}/toggle', [FinanceController::class, 'toggleCategory'])->whereUuid('categoryId')->middleware(['staff.can:finance.approve', 'staff.step-up'])->name('finance.categories.toggle');
        Route::get('/finance/{entryId}', [FinanceController::class, 'show'])->whereUuid('entryId')->middleware('staff.can:finance.prepare|finance.approve')->name('finance.show');
        Route::post('/finance/{entryId}/decide', [FinanceController::class, 'decide'])->whereUuid('entryId')->middleware(['staff.can:finance.approve', 'staff.step-up'])->name('finance.decide');
        Route::post('/finance/{entryId}/reverse', [FinanceController::class, 'reverse'])->whereUuid('entryId')->middleware(['staff.can:finance.prepare', 'staff.step-up'])->name('finance.reverse');
        // Payment methods and the LankaQR image (IW-072).
        Route::get('/billing/methods', [BillingController::class, 'methods'])->middleware('staff.can:finance.prepare|finance.approve|config.view')->name('billing.methods');
        Route::post('/billing/methods/qr', [BillingController::class, 'uploadQr'])->middleware(['staff.can:finance.prepare', 'staff.step-up'])->name('billing.methods.qr.upload');
        Route::post('/billing/methods/qr/{qrId}/decide', [BillingController::class, 'decideQr'])->whereUuid('qrId')->middleware(['staff.can:finance.approve', 'staff.step-up'])->name('billing.methods.qr.decide');
        Route::get('/billing/methods/qr/{qrId}', [BillingController::class, 'qrImage'])->whereUuid('qrId')->middleware('staff.can:finance.prepare|finance.approve')->name('billing.methods.qr.image');
        // Invoices and payment checks (IW-074).
        Route::get('/billing', [BillingController::class, 'index'])->middleware('staff.can:finance.prepare|finance.approve')->name('billing.index');
        Route::get('/billing/new', [BillingController::class, 'create'])->middleware('staff.can:finance.prepare')->name('billing.create');
        Route::post('/billing', [BillingController::class, 'store'])->middleware(['staff.can:finance.prepare', 'staff.step-up'])->name('billing.store');
        Route::get('/billing/payments', [BillingController::class, 'payments'])->middleware('staff.can:finance.prepare|finance.approve')->name('billing.payments');
        Route::post('/billing/payments/{paymentId}/decide', [BillingController::class, 'decidePayment'])->whereUuid('paymentId')->middleware(['staff.can:finance.prepare|finance.approve', 'staff.step-up'])->name('billing.payments.decide');
        Route::get('/billing/payments/{paymentId}/slip', [BillingController::class, 'slip'])->whereUuid('paymentId')->middleware('staff.can:finance.prepare|finance.approve')->name('billing.payments.slip');
        Route::get('/billing/{invoiceId}', [BillingController::class, 'show'])->whereUuid('invoiceId')->middleware('staff.can:finance.prepare|finance.approve')->name('billing.show');
        Route::get('/billing/{invoiceId}/print', [BillingController::class, 'print'])->whereUuid('invoiceId')->middleware('staff.can:finance.prepare|finance.approve')->name('billing.print');
        Route::post('/billing/{invoiceId}/cancel', [BillingController::class, 'cancel'])->whereUuid('invoiceId')->middleware(['staff.can:finance.approve', 'staff.step-up'])->name('billing.cancel');
        Route::post('/billing/{invoiceId}/payments', [BillingController::class, 'recordPayment'])->whereUuid('invoiceId')->middleware(['staff.can:finance.prepare', 'staff.step-up'])->name('billing.payments.record');
        // Support queue (IW-043).
        Route::get('/support', [SupportController::class, 'index'])->middleware('staff.can:support.cases')->name('support.index');
        Route::get('/support/{ticketId}', [SupportController::class, 'show'])->whereUuid('ticketId')->middleware('staff.can:support.cases')->name('support.show');
        Route::post('/support/{ticketId}/take', [SupportController::class, 'take'])->whereUuid('ticketId')->middleware('staff.can:support.cases')->name('support.take');
        Route::post('/support/{ticketId}/assign', [SupportController::class, 'assign'])->whereUuid('ticketId')->middleware('staff.can:support.cases')->name('support.assign');
        Route::post('/support/{ticketId}/reply', [SupportController::class, 'reply'])->whereUuid('ticketId')->middleware('staff.can:support.cases')->name('support.reply');
        Route::post('/support/{ticketId}/priority', [SupportController::class, 'priority'])->whereUuid('ticketId')->middleware('staff.can:support.cases')->name('support.priority');
        Route::post('/support/{ticketId}/escalate', [SupportController::class, 'escalate'])->whereUuid('ticketId')->middleware('staff.can:support.cases')->name('support.escalate');
        Route::get('/support/{ticketId}/attachments/{attachmentId}', [SupportController::class, 'attachment'])->whereUuid('ticketId')->whereUuid('attachmentId')->middleware('staff.can:support.cases')->name('support.attachment');
        // Verification queue and case-bound document viewer (IW-017).
        // Service categories (IW-024).
        Route::get('/categories', [CategoryController::class, 'index'])->middleware('staff.can:content.publish|content.draft')->name('categories.index');
        Route::get('/categories/{categoryId}', [CategoryController::class, 'edit'])->whereUuid('categoryId')->middleware('staff.can:content.publish|content.draft')->name('categories.edit');
        Route::post('/categories/{categoryId}', [CategoryController::class, 'update'])->whereUuid('categoryId')->middleware(['staff.can:content.publish', 'staff.step-up'])->name('categories.update');
        Route::post('/categories/{categoryId}/move/{direction}', [CategoryController::class, 'move'])->whereUuid('categoryId')->whereIn('direction', ['up', 'down'])->middleware(['staff.can:content.publish', 'staff.step-up', 'throttle:120,1'])->name('categories.move');
        // Provider public profiles (IW-030).
        Route::get('/providers', [AdminProviderController::class, 'index'])->middleware('staff.can:moderation.act|verification.review|support.cases')->name('providers.index');
        Route::post('/providers/{profileId}/hide', [AdminProviderController::class, 'hide'])->whereUuid('profileId')->middleware(['staff.can:moderation.act', 'staff.step-up'])->name('providers.hide');
        // Building materials (IW-093).
        Route::get('/materials', [AdminMaterialController::class, 'index'])->middleware('staff.can:moderation.act|support.cases')->name('materials.index');
        Route::post('/materials/products/{productId}/hide', [AdminMaterialController::class, 'hide'])->whereUuid('productId')->middleware(['staff.can:moderation.act', 'staff.step-up'])->name('materials.hide');
        // Industrial property moderation (IW-081).
        Route::get('/property', [AdminPropertyController::class, 'index'])->middleware('staff.can:moderation.act|support.cases')->name('property.index');
        Route::get('/property/leases', [AdminPropertyController::class, 'leases'])->middleware('staff.can:moderation.act|support.cases|disputes.manage')->name('property.leases');
        Route::post('/property/{listingId}/{action}', [AdminPropertyController::class, 'moderate'])->whereUuid('listingId')->whereIn('action', ['approve', 'changes', 'reject', 'pause', 'unpause'])->middleware(['staff.can:moderation.act', 'staff.step-up'])->name('property.moderate');
        // Report queue (IW-095).
        Route::get('/reports', [AdminSafetyController::class, 'index'])->middleware('staff.can:moderation.act|support.cases')->name('safety.index');
        Route::post('/reports/{reportId}/take', [AdminSafetyController::class, 'take'])->whereUuid('reportId')->middleware('staff.can:moderation.act')->name('safety.take');
        Route::post('/reports/{reportId}/resolve', [AdminSafetyController::class, 'resolve'])->whereUuid('reportId')->middleware(['staff.can:moderation.act', 'staff.step-up'])->name('safety.resolve');
        // Employment vacancies oversight (IW-094).
        Route::get('/employment', [AdminEmploymentController::class, 'index'])->middleware('staff.can:moderation.act|support.cases')->name('employment.index');
        Route::post('/employment/{vacancyId}/moderate', [AdminEmploymentController::class, 'moderate'])->whereUuid('vacancyId')->middleware(['staff.can:moderation.act', 'staff.step-up'])->name('employment.moderate');
        // Labour supply (IW-092).
        Route::get('/labour', [AdminLabourController::class, 'index'])->middleware('staff.can:moderation.act|support.cases')->name('labour.index');
        Route::post('/labour/requests/{requestId}/hide', [AdminLabourController::class, 'hide'])->whereUuid('requestId')->middleware(['staff.can:moderation.act', 'staff.step-up'])->name('labour.hide');
        // Equipment rental (IW-091).
        Route::get('/rentals', [AdminRentalController::class, 'index'])->middleware('staff.can:moderation.act|support.cases')->name('rentals.index');
        Route::post('/rentals/items/{itemId}/hide', [AdminRentalController::class, 'hide'])->whereUuid('itemId')->middleware(['staff.can:moderation.act', 'staff.step-up'])->name('rentals.hide');
        // Service requests (IW-032).
        Route::get('/requests', [AdminRequestController::class, 'index'])->middleware('staff.can:moderation.act|support.cases')->name('requests.index');
        Route::post('/requests/{requestId}/hide', [AdminRequestController::class, 'hide'])->whereUuid('requestId')->middleware(['staff.can:moderation.act', 'staff.step-up'])->name('requests.hide');
        // Reviews (IW-041).
        Route::get('/reviews', [AdminReviewController::class, 'index'])->middleware('staff.can:moderation.act|support.cases')->name('reviews.index');
        Route::post('/reviews/{reviewId}/hide', [AdminReviewController::class, 'hide'])->whereUuid('reviewId')->middleware(['staff.can:moderation.act', 'staff.step-up'])->name('reviews.hide');
        // Legal documents (maker-checker) and help articles (IW-028/047).
        Route::get('/legal', [AdminContentController::class, 'legal'])->middleware('staff.can:content.draft|content.publish')->name('content.legal');
        Route::get('/legal/{kind}', [AdminContentController::class, 'editLegal'])->where('kind', '[a-z_]+')->middleware('staff.can:content.draft|content.publish')->name('content.legal.edit');
        Route::post('/legal/{kind}', [AdminContentController::class, 'saveLegal'])->where('kind', '[a-z_]+')->middleware(['staff.can:content.draft|content.publish', 'staff.step-up'])->name('content.legal.save');
        Route::post('/legal/documents/{documentId}/publish', [AdminContentController::class, 'publishLegal'])->whereUuid('documentId')->middleware(['staff.can:content.publish', 'staff.step-up'])->name('content.legal.publish');
        Route::get('/help', [AdminContentController::class, 'help'])->middleware('staff.can:content.publish')->name('content.help');
        Route::post('/help', [AdminContentController::class, 'saveHelp'])->middleware(['staff.can:content.publish', 'staff.step-up'])->name('content.help.store');
        Route::post('/help/{articleId}', [AdminContentController::class, 'saveHelp'])->whereUuid('articleId')->middleware(['staff.can:content.publish', 'staff.step-up'])->name('content.help.update');
        // Adverts (IW-071).
        Route::get('/ads', [AdController::class, 'index'])->middleware('staff.can:content.publish|finance.approve|moderation.act')->name('ads.index');
        Route::post('/ads/placements', [AdController::class, 'createPlacement'])->middleware(['staff.can:finance.approve', 'staff.step-up'])->name('ads.placement.create');
        Route::post('/ads/placements/{placementId}', [AdController::class, 'placement'])->whereUuid('placementId')->middleware(['staff.can:finance.approve', 'staff.step-up'])->name('ads.placement');
        Route::get('/ads/{campaignId}', [AdController::class, 'show'])->whereUuid('campaignId')->middleware('staff.can:content.publish|finance.approve|moderation.act')->name('ads.show');
        Route::get('/ads/{campaignId}/creative', [AdController::class, 'creative'])->whereUuid('campaignId')->middleware('staff.can:content.publish|finance.approve|moderation.act')->name('ads.creative');
        Route::post('/ads/{campaignId}/decide', [AdController::class, 'decide'])->whereUuid('campaignId')->middleware(['staff.can:content.publish', 'staff.step-up'])->name('ads.decide');
        Route::post('/ads/{campaignId}/approve-free', [AdController::class, 'approveFree'])->whereUuid('campaignId')->middleware(['staff.can:finance.approve', 'staff.step-up'])->name('ads.approve-free');
        Route::post('/ads/{campaignId}/pause', [AdController::class, 'pause'])->whereUuid('campaignId')->middleware(['staff.can:content.publish|moderation.act', 'staff.step-up'])->name('ads.pause');
        Route::get('/verification', [VerificationController::class, 'index'])->middleware('staff.can:verification.review')->name('verification.index');
        Route::get('/verification/{caseId}', [VerificationController::class, 'show'])->whereUuid('caseId')->middleware('staff.can:verification.review')->name('verification.show');
        Route::post('/verification/{caseId}/take', [VerificationController::class, 'take'])->whereUuid('caseId')->middleware('staff.can:verification.review')->name('verification.take');
        Route::post('/verification/{caseId}/decide', [VerificationController::class, 'decide'])->whereUuid('caseId')->middleware(['staff.can:verification.review', 'staff.step-up'])->name('verification.decide');
        Route::post('/verification/{caseId}/suspend', [VerificationController::class, 'suspend'])->whereUuid('caseId')->middleware(['staff.can:verification.review', 'staff.step-up'])->name('verification.suspend');
        Route::get('/verification/{caseId}/documents/{documentId}', [VerificationController::class, 'document'])->whereUuid('caseId')->whereUuid('documentId')->middleware('staff.can:verification.review')->name('verification.document');
        // Privacy request desk (IW-018b, PRIV-03).
        Route::get('/privacy/requests', [PrivacyRequestController::class, 'index'])->middleware('staff.can:privacy.manage')->name('privacy.requests');
        Route::get('/privacy/requests/{requestId}', [PrivacyRequestController::class, 'show'])->whereUuid('requestId')->middleware('staff.can:privacy.manage')->name('privacy.requests.show');
        Route::post('/privacy/requests/{requestId}/take', [PrivacyRequestController::class, 'take'])->whereUuid('requestId')->middleware('staff.can:privacy.manage')->name('privacy.requests.take');
        Route::post('/privacy/requests/{requestId}/close', [PrivacyRequestController::class, 'close'])->whereUuid('requestId')->middleware(['staff.can:privacy.manage', 'staff.step-up'])->name('privacy.requests.close');

        // Settings (IW-021): typed registry, drafts, approval by a different publisher, history and rollback.
        // SMS/email notifications overview and test send (IW-106).
        Route::get('/notifications', [NotificationChannelController::class, 'index'])->middleware('staff.can:config.view')->name('notifications.index');
        Route::post('/notifications/test', [NotificationChannelController::class, 'test'])->middleware(['staff.can:config.approve', 'staff.step-up', 'throttle:5,60'])->name('notifications.test');
        Route::get('/settings', [SettingsController::class, 'index'])->middleware('staff.can:config.view')->name('settings.index');
        Route::post('/settings/drafts', [SettingsController::class, 'createDraft'])->middleware('staff.can:config.draft')->name('settings.drafts.create');
        Route::get('/settings/drafts/{draftId}', [SettingsController::class, 'showDraft'])->whereUuid('draftId')->middleware('staff.can:config.view')->name('settings.draft');
        Route::post('/settings/drafts/{draftId}', [SettingsController::class, 'updateDraft'])->whereUuid('draftId')->middleware('staff.can:config.draft')->name('settings.draft.update');
        Route::post('/settings/drafts/{draftId}/submit', [SettingsController::class, 'submit'])->whereUuid('draftId')->middleware(['staff.can:config.draft', 'staff.step-up'])->name('settings.draft.submit');
        Route::post('/settings/drafts/{draftId}/discard', [SettingsController::class, 'discard'])->whereUuid('draftId')->middleware('staff.can:config.draft')->name('settings.draft.discard');
    });
});

// Public website (IW-050, SUR-01): every host except the admin host. Sign-in with an SMS code for people without the app.
Route::middleware('site')->name('site.')->group(function () {
    Route::get('/', [SiteController::class, 'home'])->name('home');
    // Search engines (IW-103): closed outside production.
    Route::get('/robots.txt', [SiteSeoController::class, 'robots'])->middleware('throttle:60,1')->name('robots');
    Route::get('/sitemap.xml', [SiteSeoController::class, 'sitemap'])->middleware('throttle:30,1')->name('sitemap');
    Route::get('/services', [SiteController::class, 'services'])->name('services');
    Route::get('/providers', [SiteController::class, 'providers'])->middleware(['throttle:60,1', 'site.guest-page'])->name('providers');
    Route::get('/providers/{providerId}', [SiteController::class, 'provider'])->whereUuid('providerId')->name('provider');
    Route::get('/go/{campaignId}', [SiteController::class, 'adClick'])->whereUuid('campaignId')->middleware('throttle:60,1')->name('ad');
    Route::get('/materials', [SiteMaterialController::class, 'index'])->middleware(['throttle:60,1', 'site.guest-page'])->name('materials.index');
    Route::get('/materials/compare', [SiteMaterialController::class, 'compare'])->middleware('throttle:60,1')->name('materials.compare');
    Route::get('/materials/{productId}', [SiteMaterialController::class, 'show'])->whereUuid('productId')->middleware('throttle:60,1')->name('materials.show');
    // Industrial property, public pages (IW-081w): approximate location only.
    Route::get('/properties', [SitePropertyController::class, 'index'])->middleware(['throttle:60,1', 'site.guest-page'])->name('property.index');
    Route::get('/properties/compare', [SitePropertyController::class, 'compare'])->middleware('throttle:60,1')->name('property.compare');
    Route::get('/properties/{listingId}', [SitePropertyController::class, 'show'])->whereUuid('listingId')->middleware('throttle:60,1')->name('property.show');
    // Employment, public board (IW-094w): district/town only; applying is free.
    Route::get('/jobs', [SiteJobController::class, 'index'])->middleware(['throttle:60,1', 'site.guest-page'])->name('jobs.index');
    Route::get('/jobs/{vacancyId}', [SiteJobController::class, 'show'])->whereUuid('vacancyId')->middleware('throttle:60,1')->name('jobs.show');
    Route::get('/rentals', [SiteRentalController::class, 'index'])->middleware(['throttle:60,1', 'site.guest-page'])->name('rentals.index');
    Route::get('/rentals/{itemId}', [SiteRentalController::class, 'show'])->whereUuid('itemId')->middleware('throttle:60,1')->name('rentals.show');
    Route::get('/legal/{kind}', [SiteContentController::class, 'legal'])->where('kind', '[a-z]+')->name('legal');
    Route::get('/help', [SiteContentController::class, 'help'])->name('help');
    // Email for notifications (IW-106): the check link and the one-click stop link.
    Route::get('/email/verify', [SiteController::class, 'verifyEmail'])->middleware('throttle:20,1')->name('email.verify');
    Route::get('/email/stop/{userId}', [SiteController::class, 'stopEmail'])->whereUuid('userId')->middleware(['signed', 'throttle:20,1'])->name('email.stop');
    Route::get('/sign-in', [SiteController::class, 'signIn'])->name('sign-in');
    Route::post('/sign-in', [SiteController::class, 'requestCode'])->middleware('throttle:10,1')->name('sign-in.request');
    Route::get('/sign-in/code', [SiteController::class, 'codeForm'])->name('sign-in.code');
    Route::post('/sign-in/code', [SiteController::class, 'verify'])->middleware('throttle:20,1')->name('sign-in.verify');
    Route::post('/sign-out', [SiteController::class, 'signOut'])->name('sign-out');
    Route::middleware('site.auth')->group(function () {
        Route::get('/account', [SiteController::class, 'account'])->name('account');
        // My business — seller pages on the website (IW-051a, SUR-04, ADD-92/93). One selling profile opens directly. Never indexed, never cached.
        Route::get('/my-business/choose', [PortalController::class, 'choose'])->name('portal.choose');
        Route::post('/my-business/choose', [PortalController::class, 'select'])->middleware('throttle:30,1')->name('portal.select');
        // Start selling (IW-051j): add a selling role from the website.
        Route::get('/my-business/start', [StartSellingController::class, 'show'])->name('portal.start');
        Route::post('/my-business/start', [StartSellingController::class, 'add'])->middleware('throttle:20,60')->name('portal.start.add');
        Route::middleware('portal')->group(function () {
            Route::get('/my-business', [PortalController::class, 'home'])->name('portal.home');
            // Services (IW-051b): matching requests, quotes, messages, provider profile.
            Route::get('/my-business/requests', [BusinessServicesController::class, 'feed'])->name('biz.requests');
            Route::get('/my-business/requests/{requestId}', [BusinessServicesController::class, 'request'])->whereUuid('requestId')->name('biz.request');
            Route::post('/my-business/requests/{requestId}/quote', [BusinessServicesController::class, 'quote'])->whereUuid('requestId')->middleware('throttle:30,60')->name('biz.quote');
            Route::get('/my-business/quotes', [BusinessServicesController::class, 'quotes'])->name('biz.quotes');
            Route::post('/my-business/quotes/{quoteId}/withdraw', [BusinessServicesController::class, 'withdraw'])->whereUuid('quoteId')->middleware('throttle:30,1')->name('biz.quotes.withdraw');
            Route::get('/my-business/quotes/{quoteId}/messages', [BusinessServicesController::class, 'thread'])->whereUuid('quoteId')->name('biz.quotes.thread');
            Route::post('/my-business/quotes/{quoteId}/messages', [BusinessServicesController::class, 'send'])->whereUuid('quoteId')->middleware('throttle:60,1')->name('biz.quotes.send');
            Route::get('/my-business/profile', [BusinessServicesController::class, 'profile'])->name('biz.profile');
            Route::post('/my-business/profile', [BusinessServicesController::class, 'saveProfile'])->middleware('throttle:30,1')->name('biz.profile.save');
            Route::post('/my-business/profile/services', [BusinessServicesController::class, 'saveServices'])->middleware('throttle:30,1')->name('biz.profile.services');
            Route::post('/my-business/profile/areas', [BusinessServicesController::class, 'saveAreas'])->middleware('throttle:30,1')->name('biz.profile.areas');
            // Hardware supplier (IW-051c): products and stock, orders, BOQ quote requests.
            Route::get('/my-business/products', [BusinessHardwareController::class, 'products'])->name('biz.hw.products');
            Route::get('/my-business/products/new', [BusinessHardwareController::class, 'newProduct'])->name('biz.hw.product.new');
            Route::post('/my-business/products', [BusinessHardwareController::class, 'saveProduct'])->middleware('throttle:60,60')->name('biz.hw.product.store');
            Route::get('/my-business/products/{productId}', [BusinessHardwareController::class, 'product'])->whereUuid('productId')->name('biz.hw.product');
            Route::post('/my-business/products/{productId}', [BusinessHardwareController::class, 'saveProduct'])->whereUuid('productId')->middleware('throttle:60,1')->name('biz.hw.product.update');
            Route::post('/my-business/products/{productId}/publish', [BusinessHardwareController::class, 'publish'])->whereUuid('productId')->middleware('throttle:60,1')->name('biz.hw.product.publish');
            Route::post('/my-business/products/{productId}/stock', [BusinessHardwareController::class, 'stock'])->whereUuid('productId')->middleware('throttle:60,1')->name('biz.hw.product.stock');
            Route::get('/my-business/orders', [BusinessHardwareController::class, 'orders'])->name('biz.hw.orders');
            Route::get('/my-business/orders/{orderId}', [BusinessHardwareController::class, 'order'])->whereUuid('orderId')->name('biz.hw.order');
            Route::post('/my-business/orders/{orderId}/message', [BusinessHardwareController::class, 'orderMessage'])->whereUuid('orderId')->middleware('throttle:60,1')->name('biz.hw.order.message');
            Route::post('/my-business/orders/{orderId}/{action}', [BusinessHardwareController::class, 'act'])->whereUuid('orderId')->whereIn('action', ['confirm', 'decline', 'preparing', 'ready', 'dispatched', 'deliveries'])->middleware('throttle:60,1')->name('biz.hw.order.act');
            Route::post('/my-business/material-issues/{issueId}/{answer}', [BusinessHardwareController::class, 'answerIssue'])->whereUuid('issueId')->whereIn('answer', ['agree', 'reject'])->middleware('throttle:30,1')->name('biz.hw.issue');
            Route::get('/my-business/boq', [BusinessHardwareController::class, 'boq'])->name('biz.hw.boq');
            Route::get('/my-business/boq/{rfqId}', [BusinessHardwareController::class, 'boqRequest'])->whereUuid('rfqId')->name('biz.hw.boq.request');
            Route::post('/my-business/boq/{rfqId}/quote', [BusinessHardwareController::class, 'boqQuote'])->whereUuid('rfqId')->middleware('throttle:60,60')->name('biz.hw.boq.quote');
            Route::get('/my-business/boq-quotes', [BusinessHardwareController::class, 'boqQuotes'])->name('biz.hw.boq.quotes');
            Route::get('/my-business/boq-quotes/{quoteId}', [BusinessHardwareController::class, 'boqThread'])->whereUuid('quoteId')->name('biz.hw.boq.thread');
            Route::post('/my-business/boq-quotes/{quoteId}/withdraw', [BusinessHardwareController::class, 'boqWithdraw'])->whereUuid('quoteId')->middleware('throttle:30,1')->name('biz.hw.boq.withdraw');
            Route::post('/my-business/boq-quotes/{quoteId}/message', [BusinessHardwareController::class, 'boqMessage'])->whereUuid('quoteId')->middleware('throttle:60,1')->name('biz.hw.boq.message');
            // Machine hire (IW-051d): items and units, blocked dates, bookings, handover/return, charges, messages.
            Route::get('/my-business/machines', [BusinessRentalsController::class, 'items'])->name('biz.rt.items');
            Route::get('/my-business/machines/new', [BusinessRentalsController::class, 'newItem'])->name('biz.rt.item.new');
            Route::post('/my-business/machines', [BusinessRentalsController::class, 'saveItem'])->middleware('throttle:30,60')->name('biz.rt.item.store');
            Route::get('/my-business/machines/{itemId}', [BusinessRentalsController::class, 'item'])->whereUuid('itemId')->name('biz.rt.item');
            Route::post('/my-business/machines/{itemId}', [BusinessRentalsController::class, 'saveItem'])->whereUuid('itemId')->middleware('throttle:60,1')->name('biz.rt.item.update');
            Route::post('/my-business/machines/{itemId}/publish', [BusinessRentalsController::class, 'publish'])->whereUuid('itemId')->middleware('throttle:60,1')->name('biz.rt.item.publish');
            Route::post('/my-business/machines/{itemId}/units', [BusinessRentalsController::class, 'addUnit'])->whereUuid('itemId')->middleware('throttle:60,1')->name('biz.rt.unit.store');
            Route::get('/my-business/machine-units/{unitId}', [BusinessRentalsController::class, 'unitLog'])->whereUuid('unitId')->name('biz.rt.unit');
            Route::post('/my-business/machine-units/{unitId}/status', [BusinessRentalsController::class, 'unitStatus'])->whereUuid('unitId')->middleware('throttle:60,1')->name('biz.rt.unit.status');
            Route::post('/my-business/machine-units/{unitId}/clear', [BusinessRentalsController::class, 'clearUnit'])->whereUuid('unitId')->middleware('throttle:60,1')->name('biz.rt.unit.clear');
            Route::post('/my-business/machine-units/{unitId}/log', [BusinessRentalsController::class, 'logUnit'])->whereUuid('unitId')->middleware('throttle:60,1')->name('biz.rt.unit.log');
            Route::post('/my-business/machine-units/{unitId}/blocks', [BusinessRentalsController::class, 'block'])->whereUuid('unitId')->middleware('throttle:60,1')->name('biz.rt.unit.block');
            Route::post('/my-business/machine-blocks/{blockId}/release', [BusinessRentalsController::class, 'releaseBlock'])->whereUuid('blockId')->middleware('throttle:60,1')->name('biz.rt.block.release');
            Route::get('/my-business/bookings', [BusinessRentalsController::class, 'bookings'])->name('biz.rt.bookings');
            Route::get('/my-business/bookings/{bookingId}', [BusinessRentalsController::class, 'booking'])->whereUuid('bookingId')->name('biz.rt.booking');
            Route::post('/my-business/bookings/{bookingId}/message', [BusinessRentalsController::class, 'message'])->whereUuid('bookingId')->middleware('throttle:60,1')->name('biz.rt.booking.message');
            Route::post('/my-business/bookings/{bookingId}/{action}', [BusinessRentalsController::class, 'act'])->whereUuid('bookingId')->whereIn('action', ['accept', 'decline', 'propose', 'handover', 'return', 'extension-approve', 'extension-decline', 'charges', 'complete'])->middleware('throttle:60,1')->name('biz.rt.booking.act');
            Route::post('/my-business/machine-charges/{chargeId}/withdraw', [BusinessRentalsController::class, 'withdrawCharge'])->whereUuid('chargeId')->middleware('throttle:30,1')->name('biz.rt.charge.withdraw');
            // Labour supply (IW-051e): workers, open requests and offers, the work page.
            Route::get('/my-business/workers', [BusinessLabourController::class, 'workers'])->name('biz.lb.workers');
            Route::get('/my-business/workers/new', [BusinessLabourController::class, 'newWorker'])->name('biz.lb.worker.new');
            Route::post('/my-business/workers', [BusinessLabourController::class, 'saveWorker'])->middleware('throttle:60,60')->name('biz.lb.worker.store');
            Route::get('/my-business/workers/{workerId}', [BusinessLabourController::class, 'worker'])->whereUuid('workerId')->name('biz.lb.worker');
            Route::post('/my-business/workers/{workerId}', [BusinessLabourController::class, 'saveWorker'])->whereUuid('workerId')->middleware('throttle:60,1')->name('biz.lb.worker.update');
            Route::get('/my-business/labour', [BusinessLabourController::class, 'feed'])->name('biz.lb.feed');
            Route::get('/my-business/labour/{requestId}', [BusinessLabourController::class, 'request'])->whereUuid('requestId')->name('biz.lb.request');
            Route::post('/my-business/labour/{requestId}/offer', [BusinessLabourController::class, 'offer'])->whereUuid('requestId')->middleware('throttle:30,60')->name('biz.lb.offer');
            Route::get('/my-business/labour/{requestId}/work', [BusinessLabourController::class, 'work'])->whereUuid('requestId')->name('biz.lb.work');
            Route::post('/my-business/labour/{requestId}/incidents', [BusinessLabourController::class, 'incident'])->whereUuid('requestId')->middleware('throttle:30,60')->name('biz.lb.incident');
            Route::get('/my-business/labour-offers', [BusinessLabourController::class, 'offers'])->name('biz.lb.offers');
            Route::post('/my-business/labour-offers/{offerId}/withdraw', [BusinessLabourController::class, 'withdraw'])->whereUuid('offerId')->middleware('throttle:30,1')->name('biz.lb.withdraw');
            Route::post('/my-business/labour-offers/{offerId}/message', [BusinessLabourController::class, 'message'])->whereUuid('offerId')->middleware('throttle:60,1')->name('biz.lb.message');
            Route::post('/my-business/labour-assignments/{assignmentId}/days', [BusinessLabourController::class, 'attendance'])->whereUuid('assignmentId')->middleware('throttle:120,60')->name('biz.lb.day');
            Route::post('/my-business/labour-assignments/{assignmentId}/changes', [BusinessLabourController::class, 'propose'])->whereUuid('assignmentId')->middleware('throttle:30,60')->name('biz.lb.change');
            Route::post('/my-business/labour-changes/{changeId}/{decision}', [BusinessLabourController::class, 'decide'])->whereUuid('changeId')->whereIn('decision', ['approve', 'decline', 'cancel'])->middleware('throttle:30,1')->name('biz.lb.decide');
            // Warehouse rent / lease (IW-051f): listings, inquiries and viewings, lease offers and records.
            Route::get('/my-business/places', [BusinessPropertyController::class, 'listings'])->name('biz.pr.listings');
            Route::get('/my-business/places/new', [BusinessPropertyController::class, 'newListing'])->name('biz.pr.listing.new');
            Route::post('/my-business/places', [BusinessPropertyController::class, 'saveListing'])->middleware('throttle:30,60')->name('biz.pr.listing.store');
            Route::get('/my-business/places/{listingId}', [BusinessPropertyController::class, 'listing'])->whereUuid('listingId')->name('biz.pr.listing');
            Route::post('/my-business/places/{listingId}', [BusinessPropertyController::class, 'saveListing'])->whereUuid('listingId')->middleware('throttle:60,1')->name('biz.pr.listing.update');
            Route::post('/my-business/places/{listingId}/occupancy', [BusinessPropertyController::class, 'occupancy'])->whereUuid('listingId')->middleware('throttle:60,1')->name('biz.pr.listing.occupancy');
            Route::post('/my-business/places/{listingId}/{action}', [BusinessPropertyController::class, 'listingAction'])->whereUuid('listingId')->whereIn('action', ['submit', 'withdraw', 'reconfirm'])->middleware('throttle:30,1')->name('biz.pr.listing.act');
            Route::get('/my-business/inquiries', [BusinessPropertyController::class, 'inquiries'])->name('biz.pr.inquiries');
            Route::get('/my-business/inquiries/{inquiryId}', [BusinessPropertyController::class, 'inquiry'])->whereUuid('inquiryId')->name('biz.pr.inquiry');
            Route::post('/my-business/inquiries/{inquiryId}/message', [BusinessPropertyController::class, 'message'])->whereUuid('inquiryId')->middleware('throttle:60,1')->name('biz.pr.inquiry.message');
            Route::post('/my-business/inquiries/{inquiryId}/viewings', [BusinessPropertyController::class, 'proposeViewing'])->whereUuid('inquiryId')->middleware('throttle:30,60')->name('biz.pr.viewing.propose');
            Route::post('/my-business/inquiries/{inquiryId}/lease-offers', [BusinessPropertyController::class, 'sendOffer'])->whereUuid('inquiryId')->middleware('throttle:30,60')->name('biz.pr.offer');
            Route::post('/my-business/inquiries/{inquiryId}/{action}', [BusinessPropertyController::class, 'inquiryAction'])->whereUuid('inquiryId')->whereIn('action', ['answer', 'request_details', 'decline', 'share_address'])->middleware('throttle:30,1')->name('biz.pr.inquiry.act');
            Route::post('/my-business/viewings/{viewingId}/{action}', [BusinessPropertyController::class, 'viewingAction'])->whereUuid('viewingId')->whereIn('action', ['confirm', 'alternative', 'decline', 'cancel', 'completed', 'no_show'])->middleware('throttle:30,1')->name('biz.pr.viewing.act');
            Route::post('/my-business/lease-offers/{offerId}/withdraw', [BusinessPropertyController::class, 'withdrawOffer'])->whereUuid('offerId')->middleware('throttle:30,1')->name('biz.pr.offer.withdraw');
            Route::get('/my-business/leases', [BusinessPropertyController::class, 'leasesList'])->name('biz.pr.leases');
            Route::get('/my-business/leases/{leaseId}', [BusinessPropertyController::class, 'lease'])->whereUuid('leaseId')->name('biz.pr.lease');
            Route::post('/my-business/leases/{leaseId}/records', [BusinessPropertyController::class, 'leaseRecord'])->whereUuid('leaseId')->middleware('throttle:60,60')->name('biz.pr.lease.record');
            Route::post('/my-business/leases/{leaseId}/{action}', [BusinessPropertyController::class, 'leaseTransition'])->whereUuid('leaseId')->whereIn('action', ['confirm', 'decline', 'cancel'])->middleware('throttle:30,1')->name('biz.pr.lease.act');
            // Employer (IW-051g): vacancies and applications.
            Route::get('/my-business/vacancies', [BusinessEmployerController::class, 'vacancies'])->name('biz.em.vacancies');
            Route::get('/my-business/vacancies/new', [BusinessEmployerController::class, 'newVacancy'])->name('biz.em.vacancy.new');
            Route::post('/my-business/vacancies', [BusinessEmployerController::class, 'saveVacancy'])->middleware('throttle:30,60')->name('biz.em.vacancy.store');
            Route::get('/my-business/vacancies/{vacancyId}', [BusinessEmployerController::class, 'vacancy'])->whereUuid('vacancyId')->name('biz.em.vacancy');
            Route::post('/my-business/vacancies/{vacancyId}', [BusinessEmployerController::class, 'saveVacancy'])->whereUuid('vacancyId')->middleware('throttle:60,1')->name('biz.em.vacancy.update');
            Route::post('/my-business/vacancies/{vacancyId}/{action}', [BusinessEmployerController::class, 'vacancyAction'])->whereUuid('vacancyId')->whereIn('action', ['publish', 'pause', 'resume', 'close'])->middleware('throttle:30,1')->name('biz.em.vacancy.act');
            Route::get('/my-business/applications/{applicationId}', [BusinessEmployerController::class, 'application'])->whereUuid('applicationId')->name('biz.em.application');
            Route::post('/my-business/applications/{applicationId}/message', [BusinessEmployerController::class, 'message'])->whereUuid('applicationId')->middleware('throttle:60,1')->name('biz.em.application.message');
            Route::post('/my-business/applications/{applicationId}/{action}', [BusinessEmployerController::class, 'move'])->whereUuid('applicationId')->whereIn('action', ['shortlist', 'interview', 'offer', 'reject'])->middleware('throttle:30,1')->name('biz.em.application.move');
            // Adverts and invoices (IW-051h): any selling profile, people who may manage billing.
            Route::get('/my-business/ads', [BusinessAdsBillingController::class, 'ads'])->name('biz.ads');
            Route::get('/my-business/ads/new', [BusinessAdsBillingController::class, 'newAd'])->name('biz.ad.new');
            Route::post('/my-business/ads', [BusinessAdsBillingController::class, 'saveAd'])->middleware('throttle:20,60')->name('biz.ad.store');
            Route::get('/my-business/ads/{campaignId}', [BusinessAdsBillingController::class, 'ad'])->whereUuid('campaignId')->name('biz.ad');
            Route::post('/my-business/ads/{campaignId}', [BusinessAdsBillingController::class, 'saveAd'])->whereUuid('campaignId')->middleware('throttle:60,1')->name('biz.ad.update');
            Route::post('/my-business/ads/{campaignId}/{action}', [BusinessAdsBillingController::class, 'adAction'])->whereUuid('campaignId')->whereIn('action', ['submit', 'cancel', 'pause', 'resume'])->middleware('throttle:30,1')->name('biz.ad.act');
            Route::get('/my-business/billing', [BusinessAdsBillingController::class, 'billing'])->name('biz.billing');
            Route::post('/my-business/billing/profile', [BusinessAdsBillingController::class, 'saveProfile'])->middleware('throttle:30,1')->name('biz.billing.profile');
            Route::get('/my-business/billing/lankaqr.png', [BusinessAdsBillingController::class, 'lankaQr'])->middleware('throttle:60,1')->name('biz.billing.qr');
            Route::get('/my-business/invoices/{invoiceId}', [BusinessAdsBillingController::class, 'invoice'])->whereUuid('invoiceId')->name('biz.invoice');
            Route::get('/my-business/invoices/{invoiceId}/print', [BusinessAdsBillingController::class, 'print'])->whereUuid('invoiceId')->name('biz.invoice.print');
            Route::post('/my-business/invoices/{invoiceId}/payments', [BusinessAdsBillingController::class, 'pay'])->whereUuid('invoiceId')->middleware('throttle:10,60')->name('biz.invoice.pay');
            // Report or block a customer from a seller conversation (IW-051i).
            Route::post('/my-business/report', [SiteSafetyController::class, 'bizReport'])->middleware('throttle:30,60')->name('biz.safety.report');
            Route::post('/my-business/blocks', [SiteSafetyController::class, 'bizBlock'])->middleware('throttle:60,60')->name('biz.safety.block');
            Route::get('/my-business/blocks', [SiteSafetyController::class, 'bizBlocks'])->name('biz.safety.blocks');
            Route::post('/my-business/blocks/{actorId}/remove', [SiteSafetyController::class, 'bizUnblock'])->whereUuid('actorId')->middleware('throttle:60,60')->name('biz.safety.unblock');
        });
        Route::get('/policies', [SiteContentController::class, 'pending'])->name('policies');
        Route::post('/policies', [SiteContentController::class, 'accept'])->middleware('throttle:30,1')->name('policies.accept');
        Route::post('/account', [SiteController::class, 'updateAccount'])->name('account.update');
        Route::post('/account/email', [SiteController::class, 'accountEmail'])->middleware('throttle:5,60')->name('account.email');
        Route::post('/account/notifications', [SiteController::class, 'accountChannels'])->middleware('throttle:30,60')->name('account.channels');
        // Customer requests on the website (IW-052).
        Route::post('/materials/{productId}/order', [SiteMaterialController::class, 'order'])->whereUuid('productId')->middleware(['module:materials,customer', 'throttle:20,60'])->name('materials.place');
        // Material requests for quotation, customer side (IW-098w).
        Route::get('/my-quote-requests', [SiteRfqController::class, 'index'])->name('rfqs.index');
        Route::get('/my-quote-requests/new', [SiteRfqController::class, 'create'])->name('rfqs.create');
        Route::post('/my-quote-requests', [SiteRfqController::class, 'store'])->middleware(['module:materials,customer', 'throttle:20,60'])->name('rfqs.store');
        Route::get('/my-quote-requests/{rfqId}', [SiteRfqController::class, 'show'])->whereUuid('rfqId')->name('rfqs.show');
        Route::post('/my-quote-requests/{rfqId}/{action}', [SiteRfqController::class, 'act'])->whereUuid('rfqId')->whereIn('action', ['close', 'cancel', 'accept'])->middleware('throttle:30,1')->name('rfqs.act');
        Route::get('/material-quotes/{quoteId}', [SiteRfqController::class, 'quote'])->whereUuid('quoteId')->name('rfqs.quote');
        Route::post('/material-quotes/{quoteId}/message', [SiteRfqController::class, 'message'])->whereUuid('quoteId')->middleware('throttle:30,1')->name('rfqs.message');
        Route::get('/my-orders', [SiteMaterialController::class, 'mine'])->name('materials.mine');
        Route::get('/my-orders/{orderId}', [SiteMaterialController::class, 'showOrder'])->whereUuid('orderId')->name('materials.order');
        Route::post('/my-orders/{orderId}/{action}', [SiteMaterialController::class, 'act'])->whereUuid('orderId')->whereIn('action', ['cancel', 'received', 'issue', 'message'])->middleware('throttle:30,1')->name('materials.act');
        // Industrial property, seeker side (IW-081w).
        Route::post('/properties/{listingId}/inquire', [SitePropertyController::class, 'inquire'])->whereUuid('listingId')->middleware(['module:property,customer', 'throttle:20,60'])->name('property.inquire');
        Route::get('/my-saved-searches', [SitePropertyController::class, 'savedSearches'])->name('property.saved');
        Route::post('/my-saved-searches', [SitePropertyController::class, 'saveSearch'])->middleware('throttle:30,60')->name('property.save-search');
        Route::post('/my-saved-searches/{searchId}/{action}', [SitePropertyController::class, 'searchAct'])->whereUuid('searchId')->whereIn('action', ['alerts-on', 'alerts-off', 'delete'])->middleware('throttle:30,1')->name('property.search-act');
        Route::get('/my-property-inquiries', [SitePropertyController::class, 'mine'])->name('property.mine');
        Route::get('/my-property-inquiries/{inquiryId}', [SitePropertyController::class, 'inquiry'])->whereUuid('inquiryId')->name('property.inquiry');
        Route::post('/my-property-inquiries/{inquiryId}/{action}', [SitePropertyController::class, 'act'])->whereUuid('inquiryId')->whereIn('action', ['close', 'message', 'viewing'])->middleware('throttle:30,1')->name('property.act');
        Route::post('/lease-offers/{offerId}/{action}', [SitePropertyController::class, 'offer'])->whereUuid('offerId')->whereIn('action', ['accept', 'decline'])->middleware('throttle:20,60')->name('property.offer');
        Route::get('/my-leases', [SitePropertyController::class, 'leases'])->name('property.leases');
        Route::get('/my-leases/{leaseId}', [SitePropertyController::class, 'lease'])->whereUuid('leaseId')->name('property.lease');
        Route::post('/my-leases/{leaseId}/{action}', [SitePropertyController::class, 'leaseAct'])->whereUuid('leaseId')->whereIn('action', ['cancel', 'record'])->middleware('throttle:30,1')->name('property.lease-act');
        Route::post('/property-viewings/{viewingId}/{action}', [SitePropertyController::class, 'viewing'])->whereUuid('viewingId')->whereIn('action', ['confirm', 'decline', 'cancel'])->middleware('throttle:30,1')->name('property.viewing');
        // Report and block (IW-095w).
        Route::post('/report', [SiteSafetyController::class, 'report'])->middleware('throttle:30,60')->name('safety.report');
        Route::get('/my-blocks', [SiteSafetyController::class, 'blocks'])->name('safety.blocks');
        Route::post('/blocks', [SiteSafetyController::class, 'blockTarget'])->middleware('throttle:60,60')->name('safety.block-target');
        Route::post('/blocks/{actorId}', [SiteSafetyController::class, 'block'])->whereUuid('actorId')->middleware('throttle:60,60')->name('safety.block');
        Route::post('/blocks/{actorId}/remove', [SiteSafetyController::class, 'unblock'])->whereUuid('actorId')->middleware('throttle:60,60')->name('safety.unblock');
        // Employment, worker side (IW-094w).
        Route::post('/jobs/{vacancyId}/apply', [SiteJobController::class, 'apply'])->whereUuid('vacancyId')->middleware(['module:employment,customer', 'throttle:30,60'])->name('jobs.apply');
        Route::get('/my-worker-profile', [SiteJobController::class, 'profile'])->name('jobs.profile');
        Route::post('/my-worker-profile', [SiteJobController::class, 'saveProfile'])->middleware('throttle:20,1')->name('jobs.profile.save');
        Route::get('/my-job-applications', [SiteJobController::class, 'mine'])->name('jobs.mine');
        Route::get('/my-job-applications/{applicationId}', [SiteJobController::class, 'application'])->whereUuid('applicationId')->name('jobs.application');
        Route::post('/my-job-applications/{applicationId}/{action}', [SiteJobController::class, 'act'])->whereUuid('applicationId')->whereIn('action', ['withdraw', 'accept', 'decline', 'message'])->middleware('throttle:30,1')->name('jobs.act');
        // Labour supply, customer side (IW-092w).
        Route::get('/labour', [SiteLabourController::class, 'mine'])->name('labour.mine');
        Route::get('/labour/new', [SiteLabourController::class, 'create'])->name('labour.create');
        Route::post('/labour', [SiteLabourController::class, 'store'])->middleware(['module:labour,customer', 'throttle:10,60'])->name('labour.store');
        Route::get('/labour/{requestId}', [SiteLabourController::class, 'show'])->whereUuid('requestId')->name('labour.show');
        Route::post('/labour/{requestId}/cancel', [SiteLabourController::class, 'cancel'])->whereUuid('requestId')->middleware('throttle:30,1')->name('labour.cancel');
        Route::get('/labour/{requestId}/work', [SiteLabourController::class, 'work'])->whereUuid('requestId')->name('labour.work');
        Route::post('/labour-offers/{offerId}/{action}', [SiteLabourController::class, 'offer'])->whereUuid('offerId')->whereIn('action', ['accept', 'message'])->middleware('throttle:30,1')->name('labour.offer');
        Route::post('/labour-days/{attendanceId}/{action}', [SiteLabourController::class, 'review'])->whereUuid('attendanceId')->whereIn('action', ['confirm', 'dispute'])->middleware('throttle:60,1')->name('labour.review');
        Route::post('/labour/{requestId}/finish', [SiteLabourController::class, 'finish'])->whereUuid('requestId')->middleware('throttle:30,1')->name('labour.finish');
        Route::post('/labour/{requestId}/site-code', [SiteLabourController::class, 'siteCode'])->whereUuid('requestId')->middleware('throttle:20,60')->name('labour.site-code');
        Route::post('/labour/{requestId}/incidents', [SiteLabourController::class, 'incident'])->whereUuid('requestId')->middleware('throttle:30,60')->name('labour.incident');
        Route::post('/labour-workers/{assignmentId}/{action}', [SiteLabourController::class, 'assignment'])->whereUuid('assignmentId')->whereIn('action', ['extend', 'remove'])->middleware('throttle:30,60')->name('labour.assignment');
        Route::post('/labour-changes/{changeId}/{decision}', [SiteLabourController::class, 'change'])->whereUuid('changeId')->whereIn('decision', ['approve', 'decline', 'cancel'])->middleware('throttle:30,1')->name('labour.change');
        Route::post('/rentals/{itemId}/book', [SiteRentalController::class, 'book'])->whereUuid('itemId')->middleware(['module:rentals,customer', 'throttle:10,60'])->name('rentals.book');
        Route::get('/my-rentals', [SiteRentalController::class, 'mine'])->name('rentals.mine');
        Route::get('/my-rentals/{bookingId}', [SiteRentalController::class, 'booking'])->whereUuid('bookingId')->name('rentals.booking');
        Route::post('/my-rentals/{bookingId}/{action}', [SiteRentalController::class, 'act'])->whereUuid('bookingId')->whereIn('action', ['cancel', 'accept-proposal', 'acknowledge', 'extension', 'message'])->middleware('throttle:30,1')->name('rentals.act');
        Route::post('/rental-charges/{chargeId}/{action}', [SiteRentalController::class, 'charge'])->whereUuid('chargeId')->whereIn('action', ['accept', 'dispute'])->middleware('throttle:30,1')->name('rentals.charge');
        Route::get('/my-requests', [SiteRequestController::class, 'index'])->name('requests.index');
        Route::get('/my-requests/new', [SiteRequestController::class, 'create'])->name('requests.create');
        Route::post('/my-requests', [SiteRequestController::class, 'store'])->middleware(['module:jobs', 'throttle:10,60'])->name('requests.store');
        Route::get('/my-requests/{requestId}', [SiteRequestController::class, 'show'])->whereUuid('requestId')->name('requests.show');
        Route::post('/my-requests/{requestId}/cancel', [SiteRequestController::class, 'cancel'])->whereUuid('requestId')->name('requests.cancel');
        Route::post('/quotes/{quoteId}/accept', [SiteRequestController::class, 'accept'])->whereUuid('quoteId')->name('quotes.accept');
        Route::get('/quotes/{quoteId}/messages', [SiteRequestController::class, 'thread'])->whereUuid('quoteId')->name('quotes.thread');
        Route::post('/my-requests/{requestId}/complete', [SiteRequestController::class, 'complete'])->whereUuid('requestId')->name('requests.complete');
        Route::post('/my-requests/{requestId}/review', [SiteRequestController::class, 'review'])->whereUuid('requestId')->middleware('module:reviews')->name('requests.review');
        Route::post('/quotes/{quoteId}/messages', [SiteRequestController::class, 'send'])->whereUuid('quoteId')->middleware(['module:messaging', 'throttle:60,1'])->name('quotes.send');
    });
});
