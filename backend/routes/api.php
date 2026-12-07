<?php

use App\Http\Controllers\Api\V1\ActorRoleController;
use App\Http\Controllers\Api\V1\AdController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\FileController;
use App\Http\Controllers\Api\V1\GeoController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MembershipController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\PrivacyController;
use App\Http\Controllers\Api\V1\ProviderController;
use App\Http\Controllers\Api\V1\PublicConfigController;
use App\Http\Controllers\Api\V1\ReviewNotificationController;
use App\Http\Controllers\Api\V1\ServiceRequestController;
use App\Http\Controllers\Api\V1\SupportController;
use App\Http\Controllers\Api\V1\VerificationController;
use Illuminate\Support\Facades\Route;

/*
| API v1 — prefix /api/v1 (set in bootstrap/app.php).
| Every route added here must exist in docs/api/openapi/ironworks-api-v1.yaml first (ADR-009)
| and must have an authorization check unless it is deliberately public (SEC-02).
| tests/Feature/Api/RouteContractTest.php enforces both.
*/

Route::get('/health', HealthController::class)->name('api.v1.health');

// Public sign-in endpoints. Extra coarse throttle on top of the per-number/per-address rules in OtpService.
// Public, cacheable settings for the app and website (no personal data).
Route::get('/config', PublicConfigController::class)->middleware('throttle:120,1')->name('api.v1.config');
Route::get('/geo/districts', [GeoController::class, 'districts'])->middleware('throttle:120,1')->name('api.v1.geo.districts');
Route::get('/categories', [CategoryController::class, 'index'])->middleware('throttle:120,1')->name('api.v1.categories');
// Legal documents and help (IW-028/047): published versions only.
Route::get('/legal', [ContentController::class, 'legalIndex'])->middleware('throttle:120,1')->name('api.v1.legal.index');
Route::get('/legal/{kind}', [ContentController::class, 'legalShow'])->where('kind', '[a-z]+')->middleware('throttle:120,1')->name('api.v1.legal.show');
Route::get('/help', [ContentController::class, 'help'])->middleware('throttle:120,1')->name('api.v1.help');
// Public provider directory (IW-031): listed profiles only, public fields only.
Route::get('/providers', [ProviderController::class, 'index'])->middleware('throttle:60,1')->name('api.v1.providers.index');
Route::get('/providers/{providerId}', [ProviderController::class, 'show'])->whereUuid('providerId')->middleware('throttle:120,1')->name('api.v1.providers.show');
// Public adverts (IW-071): live campaigns only, labelled sponsored, no personal data.
Route::get('/ads', [AdController::class, 'serve'])->middleware('throttle:120,1')->name('api.v1.ads.serve');
Route::get('/ads/{campaignId}/creative', [AdController::class, 'creative'])->whereUuid('campaignId')->middleware('throttle:240,1')->name('api.v1.ads.creative');
Route::post('/ads/{campaignId}/events', [AdController::class, 'event'])->whereUuid('campaignId')->middleware('throttle:120,1')->name('api.v1.ads.events');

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
    Route::post('/me/deletion', [MeController::class, 'requestDeletion'])->middleware('idempotent')->name('api.v1.me.deletion.request');
    Route::delete('/me/deletion', [MeController::class, 'cancelDeletion'])->name('api.v1.me.deletion.cancel');
    // Privacy centre (IW-018b): marketing consent per purpose, privacy requests.
    Route::get('/me/consents', [PrivacyController::class, 'consents'])->name('api.v1.me.consents');
    Route::put('/me/consents/{purpose}', [PrivacyController::class, 'setConsent'])->where('purpose', '[a-z_]{1,40}')->middleware('throttle:30,1')->name('api.v1.me.consents.set');
    Route::get('/privacy-requests', [PrivacyController::class, 'index'])->name('api.v1.privacy-requests.index');
    Route::post('/privacy-requests', [PrivacyController::class, 'store'])->middleware(['idempotent', 'throttle:10,1'])->name('api.v1.privacy-requests.store');
    Route::get('/privacy-requests/{requestId}', [PrivacyController::class, 'show'])->whereUuid('requestId')->name('api.v1.privacy-requests.show');
    Route::delete('/me/sessions/{sessionId}', [MeController::class, 'revokeSession'])->whereUuid('sessionId')->name('api.v1.me.sessions.revoke');

    // Businesses, members, roles (IW-013). Creates require an Idempotency-Key (API-07).
    Route::get('/me/invitations', [MembershipController::class, 'myInvitations'])->name('api.v1.me.invitations');
    Route::post('/organizations', [OrganizationController::class, 'store'])->middleware(['module:business_accounts', 'idempotent'])->name('api.v1.organizations.store');
    Route::get('/organizations/{organizationId}', [OrganizationController::class, 'show'])->whereUuid('organizationId')->name('api.v1.organizations.show');
    Route::get('/organizations/{organizationId}/members', [OrganizationController::class, 'members'])->whereUuid('organizationId')->name('api.v1.organizations.members');
    Route::post('/organizations/{organizationId}/members', [OrganizationController::class, 'invite'])->whereUuid('organizationId')->middleware('idempotent')->name('api.v1.organizations.invite');
    Route::post('/memberships/{membershipId}/accept', [MembershipController::class, 'accept'])->whereUuid('membershipId')->name('api.v1.memberships.accept');
    Route::patch('/memberships/{membershipId}', [MembershipController::class, 'update'])->whereUuid('membershipId')->name('api.v1.memberships.update');
    Route::delete('/memberships/{membershipId}', [MembershipController::class, 'destroy'])->whereUuid('membershipId')->name('api.v1.memberships.destroy');
    Route::post('/actors/{actorId}/roles', [ActorRoleController::class, 'store'])->whereUuid('actorId')->middleware('idempotent')->name('api.v1.actors.roles.store');

    // Private files (IW-016): signed, user-bound upload and download links; clean files only.
    // Support tickets (IW-043). Suspended or deletion-pending accounts may still ask for help (FR-ID-08).
    Route::get('/support/tickets', [SupportController::class, 'index'])->name('api.v1.support.index');
    Route::post('/support/tickets', [SupportController::class, 'store'])->middleware(['idempotent', 'throttle:10,60'])->name('api.v1.support.store');
    Route::get('/support/tickets/{ticketId}', [SupportController::class, 'show'])->whereUuid('ticketId')->name('api.v1.support.show');
    Route::post('/support/tickets/{ticketId}/messages', [SupportController::class, 'reply'])->whereUuid('ticketId')->middleware(['idempotent', 'throttle:30,1'])->name('api.v1.support.reply');
    Route::post('/support/tickets/{ticketId}/rating', [SupportController::class, 'rate'])->whereUuid('ticketId')->name('api.v1.support.rate');

    // Platform invoices and bank-transfer payments for the profile in X-Actor-Id (IW-074).
    Route::get('/billing/profile', [BillingController::class, 'profile'])->middleware('actor:allow-suspended')->name('api.v1.billing.profile');
    Route::put('/billing/profile', [BillingController::class, 'saveProfile'])->middleware('actor')->name('api.v1.billing.profile.save');
    Route::get('/billing/invoices', [BillingController::class, 'invoices'])->middleware('actor:allow-suspended')->name('api.v1.billing.invoices');
    Route::get('/billing/invoices/{invoiceId}', [BillingController::class, 'show'])->whereUuid('invoiceId')->middleware('actor:allow-suspended')->name('api.v1.billing.invoices.show');
    Route::get('/billing/invoices/{invoiceId}/print', [BillingController::class, 'print'])->whereUuid('invoiceId')->middleware('actor:allow-suspended')->name('api.v1.billing.invoices.print');
    Route::get('/billing/lankaqr.png', [BillingController::class, 'lankaQr'])->middleware('actor:allow-suspended')->name('api.v1.billing.lankaqr');
    Route::post('/billing/invoices/{invoiceId}/payments', [BillingController::class, 'pay'])->whereUuid('invoiceId')->middleware(['actor', 'idempotent', 'throttle:10,60'])->name('api.v1.billing.invoices.pay');

    // Service requests, quotes and the private conversation per quote (IW-032/037/040).
    Route::post('/requests', [ServiceRequestController::class, 'store'])->middleware(['module:jobs', 'actor', 'idempotent', 'throttle:10,60'])->name('api.v1.requests.store');
    Route::get('/requests/mine', [ServiceRequestController::class, 'mine'])->middleware('actor:allow-suspended')->name('api.v1.requests.mine');
    Route::get('/requests/feed', [ServiceRequestController::class, 'feed'])->middleware('actor')->name('api.v1.requests.feed');
    Route::get('/requests/{requestId}', [ServiceRequestController::class, 'show'])->whereUuid('requestId')->middleware('actor:allow-suspended')->name('api.v1.requests.show');
    Route::get('/requests/{requestId}/as-provider', [ServiceRequestController::class, 'providerView'])->whereUuid('requestId')->middleware('actor')->name('api.v1.requests.provider-view');
    Route::post('/requests/{requestId}/cancel', [ServiceRequestController::class, 'cancel'])->whereUuid('requestId')->middleware('actor')->name('api.v1.requests.cancel');
    Route::put('/requests/{requestId}/quote', [ServiceRequestController::class, 'submitQuote'])->whereUuid('requestId')->middleware(['module:quotes', 'actor', 'throttle:30,60'])->name('api.v1.requests.quote');
    Route::get('/quotes/mine', [ServiceRequestController::class, 'myQuotes'])->middleware('actor:allow-suspended')->name('api.v1.quotes.mine');
    Route::post('/quotes/{quoteId}/accept', [ServiceRequestController::class, 'accept'])->whereUuid('quoteId')->middleware(['actor', 'idempotent'])->name('api.v1.quotes.accept');
    Route::post('/quotes/{quoteId}/withdraw', [ServiceRequestController::class, 'withdraw'])->whereUuid('quoteId')->middleware('actor')->name('api.v1.quotes.withdraw');
    Route::get('/quotes/{quoteId}/messages', [ServiceRequestController::class, 'messages'])->whereUuid('quoteId')->middleware('actor:allow-suspended')->name('api.v1.quotes.messages');
    Route::post('/quotes/{quoteId}/messages', [ServiceRequestController::class, 'send'])->whereUuid('quoteId')->middleware(['module:messaging', 'actor', 'throttle:60,1'])->name('api.v1.quotes.messages.send');

    // Job completion and reviews (IW-041); in-app notification centre (IW-035).
    Route::post('/requests/{requestId}/complete', [ReviewNotificationController::class, 'complete'])->whereUuid('requestId')->middleware('actor')->name('api.v1.requests.complete');
    Route::post('/requests/{requestId}/review', [ReviewNotificationController::class, 'review'])->whereUuid('requestId')->middleware(['module:reviews', 'actor'])->name('api.v1.requests.review');
    Route::post('/reviews/{reviewId}/reply', [ReviewNotificationController::class, 'reply'])->whereUuid('reviewId')->middleware(['module:reviews', 'actor'])->name('api.v1.reviews.reply');
    Route::get('/me/reviews', [ReviewNotificationController::class, 'received'])->middleware('actor:allow-suspended')->name('api.v1.me.reviews');
    Route::get('/notifications', [ReviewNotificationController::class, 'notifications'])->middleware('actor:allow-suspended')->name('api.v1.notifications.index');
    Route::post('/notifications/read-all', [ReviewNotificationController::class, 'readAll'])->middleware('actor:allow-suspended')->name('api.v1.notifications.read-all');
    Route::post('/notifications/{notificationId}/read', [ReviewNotificationController::class, 'read'])->whereUuid('notificationId')->middleware('actor:allow-suspended')->name('api.v1.notifications.read');

    // Policy acceptance (IW-028): which current versions this person still has to accept, and accepting one.
    Route::get('/me/policies/pending', [ContentController::class, 'pending'])->name('api.v1.policies.pending');
    Route::post('/me/policies/accept', [ContentController::class, 'accept'])->middleware('throttle:30,1')->name('api.v1.policies.accept');

    // Own provider profile (IW-030): profile in X-Actor-Id, edit_profile + service-provider role.
    Route::get('/me/provider-profile', [ProviderController::class, 'mine'])->middleware('actor:allow-suspended')->name('api.v1.provider-profile.show');
    Route::put('/me/provider-profile', [ProviderController::class, 'saveProfile'])->middleware('actor')->name('api.v1.provider-profile.update');
    Route::put('/me/provider-profile/services', [ProviderController::class, 'saveServices'])->middleware('actor')->name('api.v1.provider-profile.services');
    Route::put('/me/provider-profile/areas', [ProviderController::class, 'saveAreas'])->middleware('actor')->name('api.v1.provider-profile.areas');

    // Advertiser campaigns (IW-071): profile in X-Actor-Id, manage_billing.
    Route::get('/ad-placements', [AdController::class, 'placements'])->middleware('actor:allow-suspended')->name('api.v1.ad-placements');
    Route::get('/ad-campaigns', [AdController::class, 'index'])->middleware('actor:allow-suspended')->name('api.v1.ad-campaigns.index');
    Route::post('/ad-campaigns', [AdController::class, 'store'])->middleware(['module:advertising', 'actor', 'idempotent', 'throttle:20,60'])->name('api.v1.ad-campaigns.store');
    Route::get('/ad-campaigns/{campaignId}', [AdController::class, 'show'])->whereUuid('campaignId')->middleware('actor:allow-suspended')->name('api.v1.ad-campaigns.show');
    Route::put('/ad-campaigns/{campaignId}', [AdController::class, 'update'])->whereUuid('campaignId')->middleware('actor')->name('api.v1.ad-campaigns.update');
    Route::put('/ad-campaigns/{campaignId}/creative', [AdController::class, 'setCreative'])->whereUuid('campaignId')->middleware('actor')->name('api.v1.ad-campaigns.creative');
    Route::post('/ad-campaigns/{campaignId}/submit', [AdController::class, 'submit'])->whereUuid('campaignId')->middleware(['module:advertising', 'actor', 'idempotent'])->name('api.v1.ad-campaigns.submit');
    Route::post('/ad-campaigns/{campaignId}/cancel', [AdController::class, 'cancel'])->whereUuid('campaignId')->middleware('actor')->name('api.v1.ad-campaigns.cancel');
    Route::put('/ad-campaigns/{campaignId}/paused', [AdController::class, 'pause'])->whereUuid('campaignId')->middleware('actor')->name('api.v1.ad-campaigns.pause');

    // Verification of public-facing roles (IW-017). Documents are uploaded through /files first.
    Route::get('/verification-cases', [VerificationController::class, 'index'])->middleware('actor:allow-suspended')->name('api.v1.verification.index');
    Route::post('/verification-cases', [VerificationController::class, 'store'])->middleware(['actor', 'idempotent'])->name('api.v1.verification.store');
    Route::get('/verification-cases/{caseId}', [VerificationController::class, 'show'])->whereUuid('caseId')->middleware('actor:allow-suspended')->name('api.v1.verification.show');
    Route::post('/verification-cases/{caseId}/documents', [VerificationController::class, 'addDocument'])->whereUuid('caseId')->middleware(['actor', 'idempotent'])->name('api.v1.verification.documents.add');
    Route::delete('/verification-cases/{caseId}/documents/{documentId}', [VerificationController::class, 'removeDocument'])->whereUuid('caseId')->whereUuid('documentId')->middleware('actor')->name('api.v1.verification.documents.remove');
    Route::post('/verification-cases/{caseId}/submit', [VerificationController::class, 'submit'])->whereUuid('caseId')->middleware(['actor', 'idempotent'])->name('api.v1.verification.submit');
    Route::post('/files/upload-intents', [FileController::class, 'createIntent'])->middleware(['module:file_uploads', 'actor', 'idempotent'])->name('api.v1.files.intents');
    Route::put('/files/{fileId}/content', [FileController::class, 'upload'])->whereUuid('fileId')->middleware('signed:relative')->name('api.v1.files.content');
    Route::get('/files/{fileId}', [FileController::class, 'show'])->whereUuid('fileId')->middleware('actor:allow-suspended')->name('api.v1.files.show');
    Route::get('/files/{fileId}/download-url', [FileController::class, 'downloadUrl'])->whereUuid('fileId')->middleware('actor:allow-suspended')->name('api.v1.files.download-url');
    Route::get('/files/{fileId}/download', [FileController::class, 'download'])->whereUuid('fileId')->middleware('signed:relative')->name('api.v1.files.download');
});
