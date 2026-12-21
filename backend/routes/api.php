<?php

use App\Http\Controllers\Api\V1\ActorRoleController;
use App\Http\Controllers\Api\V1\AdController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\EmploymentController;
use App\Http\Controllers\Api\V1\FileController;
use App\Http\Controllers\Api\V1\GeoController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LabourController;
use App\Http\Controllers\Api\V1\LeaseController;
use App\Http\Controllers\Api\V1\MaterialController;
use App\Http\Controllers\Api\V1\MaterialRfqController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MembershipController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\PrivacyController;
use App\Http\Controllers\Api\V1\PropertyController;
use App\Http\Controllers\Api\V1\ProviderController;
use App\Http\Controllers\Api\V1\PublicConfigController;
use App\Http\Controllers\Api\V1\RentalController;
use App\Http\Controllers\Api\V1\ReviewNotificationController;
use App\Http\Controllers\Api\V1\SafetyController;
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
Route::get('/legal/{kind}', [ContentController::class, 'legalShow'])->where('kind', '[a-z_]+')->middleware('throttle:120,1')->name('api.v1.legal.show');
Route::get('/help', [ContentController::class, 'help'])->middleware('throttle:120,1')->name('api.v1.help');
// Public provider directory (IW-031): listed profiles only, public fields only.
Route::get('/providers', [ProviderController::class, 'index'])->middleware('throttle:60,1')->name('api.v1.providers.index');
Route::get('/providers/{providerId}', [ProviderController::class, 'show'])->whereUuid('providerId')->middleware('throttle:120,1')->name('api.v1.providers.show');
// Public adverts (IW-071): live campaigns only, labelled sponsored, no personal data.
// Building materials (IW-093): public browsing.
Route::get('/materials', [MaterialController::class, 'index'])->middleware('throttle:60,1')->name('api.v1.materials.index');
Route::get('/materials/compare', [MaterialController::class, 'compare'])->middleware(['module:materials,customer', 'throttle:60,1'])->name('api.v1.materials.compare');
Route::get('/materials/{productId}', [MaterialController::class, 'show'])->whereUuid('productId')->middleware('throttle:120,1')->name('api.v1.materials.show');
// Equipment rental (IW-091): public browsing and price check.
// Employment vacancies (IW-094): public board, approximate workplace only.
Route::get('/vacancies', [EmploymentController::class, 'search'])->middleware(['module:employment,customer', 'throttle:60,1'])->name('api.v1.vacancies.index');
Route::get('/vacancies/{vacancyId}', [EmploymentController::class, 'show'])->whereUuid('vacancyId')->middleware(['module:employment,customer', 'throttle:120,1'])->name('api.v1.vacancies.show');
// Industrial property (IW-081): public search and listing pages; never the exact address or point.
Route::get('/properties', [PropertyController::class, 'search'])->middleware(['module:property,customer', 'throttle:60,1'])->name('api.v1.properties.index');
Route::get('/properties/compare', [PropertyController::class, 'compare'])->middleware(['module:property,customer', 'throttle:60,1'])->name('api.v1.properties.compare');
Route::get('/properties/{listingId}', [PropertyController::class, 'show'])->whereUuid('listingId')->middleware(['module:property,customer', 'throttle:120,1'])->name('api.v1.properties.show');
Route::get('/rentals', [RentalController::class, 'index'])->middleware('throttle:60,1')->name('api.v1.rentals.index');
Route::get('/rentals/{itemId}', [RentalController::class, 'show'])->whereUuid('itemId')->middleware('throttle:120,1')->name('api.v1.rentals.show');
Route::get('/rentals/{itemId}/price', [RentalController::class, 'price'])->whereUuid('itemId')->middleware('throttle:60,1')->name('api.v1.rentals.price');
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
    Route::get('/me/summary', [MeController::class, 'summary'])->middleware('actor:allow-suspended')->name('api.v1.me.summary');
    Route::get('/me/sessions', [MeController::class, 'sessions'])->name('api.v1.me.sessions');
    Route::put('/me/email', [MeController::class, 'email'])->middleware('throttle:5,60')->name('api.v1.me.email');
    Route::patch('/me/notification-channels', [MeController::class, 'channels'])->middleware('throttle:30,60')->name('api.v1.me.channels');
    Route::put('/me/push-token', [MeController::class, 'pushToken'])->middleware('throttle:30,60')->name('api.v1.me.push-token');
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
    // Building materials (IW-093): supplier products and stock; orders for both sides.
    Route::get('/me/material-products', [MaterialController::class, 'myProducts'])->middleware('actor:allow-suspended')->name('api.v1.material-products.mine');
    Route::post('/me/material-products', [MaterialController::class, 'storeProduct'])->middleware(['module:materials,provider', 'actor', 'throttle:60,60'])->name('api.v1.material-products.store');
    Route::get('/me/material-products/{productId}', [MaterialController::class, 'myProduct'])->whereUuid('productId')->middleware('actor:allow-suspended')->name('api.v1.material-products.show');
    Route::put('/me/material-products/{productId}', [MaterialController::class, 'updateProduct'])->whereUuid('productId')->middleware('actor')->name('api.v1.material-products.update');
    Route::post('/me/material-products/{productId}/publish', [MaterialController::class, 'publish'])->whereUuid('productId')->middleware(['module:materials,provider', 'actor'])->name('api.v1.material-products.publish');
    Route::get('/me/material-products/{productId}/stock', [MaterialController::class, 'stock'])->whereUuid('productId')->middleware('actor:allow-suspended')->name('api.v1.material-products.stock');
    Route::post('/me/material-products/{productId}/stock', [MaterialController::class, 'stock'])->whereUuid('productId')->middleware('actor')->name('api.v1.material-products.stock.adjust');
    Route::post('/materials/{productId}/orders', [MaterialController::class, 'placeOrder'])->whereUuid('productId')->middleware(['module:materials,customer', 'actor', 'idempotent', 'throttle:20,60'])->name('api.v1.material-orders.store');
    Route::get('/material-orders', [MaterialController::class, 'orders'])->middleware('actor:allow-suspended')->name('api.v1.material-orders.index');
    Route::get('/material-orders/{orderId}', [MaterialController::class, 'showOrder'])->whereUuid('orderId')->middleware('actor:allow-suspended')->name('api.v1.material-orders.show');
    Route::post('/material-orders/{orderId}/confirm', [MaterialController::class, 'act'])->whereUuid('orderId')->defaults('action', 'confirm')->middleware(['actor', 'idempotent'])->name('api.v1.material-orders.confirm');
    Route::post('/material-orders/{orderId}/decline', [MaterialController::class, 'act'])->whereUuid('orderId')->defaults('action', 'decline')->middleware('actor')->name('api.v1.material-orders.decline');
    Route::post('/material-orders/{orderId}/cancel', [MaterialController::class, 'act'])->whereUuid('orderId')->defaults('action', 'cancel')->middleware('actor')->name('api.v1.material-orders.cancel');
    Route::post('/material-orders/{orderId}/preparing', [MaterialController::class, 'act'])->whereUuid('orderId')->defaults('action', 'preparing')->middleware('actor')->name('api.v1.material-orders.preparing');
    Route::post('/material-orders/{orderId}/ready', [MaterialController::class, 'act'])->whereUuid('orderId')->defaults('action', 'ready')->middleware('actor')->name('api.v1.material-orders.ready');
    Route::post('/material-orders/{orderId}/dispatched', [MaterialController::class, 'act'])->whereUuid('orderId')->defaults('action', 'dispatched')->middleware('actor')->name('api.v1.material-orders.dispatched');
    Route::post('/material-orders/{orderId}/deliveries', [MaterialController::class, 'act'])->whereUuid('orderId')->defaults('action', 'deliveries')->middleware(['actor', 'idempotent'])->name('api.v1.material-orders.deliveries');
    Route::post('/material-orders/{orderId}/received', [MaterialController::class, 'act'])->whereUuid('orderId')->defaults('action', 'received')->middleware('actor')->name('api.v1.material-orders.received');
    Route::post('/material-orders/{orderId}/issues', [MaterialController::class, 'act'])->whereUuid('orderId')->defaults('action', 'issues')->middleware('actor')->name('api.v1.material-orders.issues');
    Route::post('/material-issues/{issueId}/agree', [MaterialController::class, 'answerIssue'])->whereUuid('issueId')->defaults('action', 'agree')->middleware('actor')->name('api.v1.material-issues.agree');
    Route::post('/material-issues/{issueId}/reject', [MaterialController::class, 'answerIssue'])->whereUuid('issueId')->defaults('action', 'reject')->middleware('actor')->name('api.v1.material-issues.reject');
    // Material requests for quotation (IW-098).
    Route::post('/material-rfqs', [MaterialRfqController::class, 'store'])->middleware(['module:materials,customer', 'actor', 'idempotent', 'throttle:20,60'])->name('api.v1.material-rfqs.store');
    Route::get('/me/material-rfqs', [MaterialRfqController::class, 'mine'])->middleware('actor:allow-suspended')->name('api.v1.material-rfqs.mine');
    Route::get('/me/material-rfqs/{rfqId}', [MaterialRfqController::class, 'show'])->whereUuid('rfqId')->middleware('actor:allow-suspended')->name('api.v1.material-rfqs.show');
    Route::post('/me/material-rfqs/{rfqId}/{action}', [MaterialRfqController::class, 'action'])->whereUuid('rfqId')->whereIn('action', ['close', 'cancel'])->middleware('actor')->name('api.v1.material-rfqs.action');
    Route::post('/me/material-rfqs/{rfqId}/accept', [MaterialRfqController::class, 'accept'])->whereUuid('rfqId')->middleware(['actor', 'idempotent'])->name('api.v1.material-rfqs.accept');
    Route::get('/material-rfqs', [MaterialRfqController::class, 'feed'])->middleware(['module:materials,provider', 'actor:allow-suspended'])->name('api.v1.material-rfqs.feed');
    Route::get('/material-rfqs/{rfqId}', [MaterialRfqController::class, 'forSupplier'])->whereUuid('rfqId')->middleware('actor:allow-suspended')->name('api.v1.material-rfqs.supplier');
    Route::post('/material-rfqs/{rfqId}/quotes', [MaterialRfqController::class, 'submit'])->whereUuid('rfqId')->middleware(['module:materials,provider', 'actor', 'throttle:60,60'])->name('api.v1.material-quotes.submit');
    Route::get('/me/material-quotes', [MaterialRfqController::class, 'myQuotes'])->middleware('actor:allow-suspended')->name('api.v1.material-quotes.mine');
    Route::get('/material-quotes/{quoteId}', [MaterialRfqController::class, 'quote'])->whereUuid('quoteId')->middleware('actor:allow-suspended')->name('api.v1.material-quotes.show');
    Route::post('/material-quotes/{quoteId}/withdraw', [MaterialRfqController::class, 'withdraw'])->whereUuid('quoteId')->middleware('actor')->name('api.v1.material-quotes.withdraw');
    Route::get('/material-quotes/{quoteId}/messages', [MaterialRfqController::class, 'messages'])->whereUuid('quoteId')->middleware('actor:allow-suspended')->name('api.v1.material-quotes.messages');
    Route::post('/material-quotes/{quoteId}/messages', [MaterialRfqController::class, 'send'])->whereUuid('quoteId')->middleware(['module:messaging', 'actor', 'throttle:60,1'])->name('api.v1.material-quotes.messages.send');
    Route::get('/material-orders/{orderId}/messages', [MaterialController::class, 'messages'])->whereUuid('orderId')->middleware('actor:allow-suspended')->name('api.v1.material-orders.messages');
    Route::post('/material-orders/{orderId}/messages', [MaterialController::class, 'send'])->whereUuid('orderId')->middleware(['module:messaging', 'actor', 'throttle:60,1'])->name('api.v1.material-orders.messages.send');
    // Equipment rental (IW-091): provider items, units and calendar; bookings for both sides.
    Route::get('/me/rental-items', [RentalController::class, 'myItems'])->middleware('actor:allow-suspended')->name('api.v1.rental-items.mine');
    Route::post('/me/rental-items', [RentalController::class, 'storeItem'])->middleware(['module:rentals,provider', 'actor', 'throttle:30,60'])->name('api.v1.rental-items.store');
    Route::get('/me/rental-items/{itemId}', [RentalController::class, 'myItem'])->whereUuid('itemId')->middleware('actor:allow-suspended')->name('api.v1.rental-items.show');
    Route::put('/me/rental-items/{itemId}', [RentalController::class, 'updateItem'])->whereUuid('itemId')->middleware('actor')->name('api.v1.rental-items.update');
    Route::post('/me/rental-items/{itemId}/publish', [RentalController::class, 'publish'])->whereUuid('itemId')->middleware(['module:rentals,provider', 'actor'])->name('api.v1.rental-items.publish');
    Route::post('/me/rental-items/{itemId}/units', [RentalController::class, 'addUnit'])->whereUuid('itemId')->middleware('actor')->name('api.v1.rental-units.store');
    Route::patch('/rental-units/{unitId}', [RentalController::class, 'updateUnit'])->whereUuid('unitId')->middleware('actor')->name('api.v1.rental-units.update');
    Route::post('/rental-units/{unitId}/clear', [RentalController::class, 'clearUnit'])->whereUuid('unitId')->middleware('actor')->name('api.v1.rental-units.clear');
    Route::get('/rental-units/{unitId}/log', [RentalController::class, 'unitLog'])->whereUuid('unitId')->middleware('actor:allow-suspended')->name('api.v1.rental-units.log');
    Route::post('/rental-units/{unitId}/log', [RentalController::class, 'unitLog'])->whereUuid('unitId')->middleware('actor')->name('api.v1.rental-units.log.store');
    Route::post('/rental-units/{unitId}/blocks', [RentalController::class, 'block'])->whereUuid('unitId')->middleware('actor')->name('api.v1.rental-units.block');
    Route::delete('/rental-blocks/{blockId}', [RentalController::class, 'releaseBlock'])->whereUuid('blockId')->middleware('actor')->name('api.v1.rental-blocks.release');
    Route::post('/rentals/{itemId}/bookings', [RentalController::class, 'requestBooking'])->whereUuid('itemId')->middleware(['module:rentals,customer', 'actor', 'idempotent', 'throttle:10,60'])->name('api.v1.rental-bookings.store');
    Route::get('/rental-bookings', [RentalController::class, 'bookings'])->middleware('actor:allow-suspended')->name('api.v1.rental-bookings.index');
    Route::get('/rental-bookings/{bookingId}', [RentalController::class, 'showBooking'])->whereUuid('bookingId')->middleware('actor:allow-suspended')->name('api.v1.rental-bookings.show');
    Route::post('/rental-bookings/{bookingId}/accept', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'accept')->middleware(['actor', 'idempotent'])->name('api.v1.rental-bookings.accept');
    Route::post('/rental-bookings/{bookingId}/decline', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'decline')->middleware('actor')->name('api.v1.rental-bookings.decline');
    Route::post('/rental-bookings/{bookingId}/propose', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'propose')->middleware('actor')->name('api.v1.rental-bookings.propose');
    Route::post('/rental-bookings/{bookingId}/accept-proposal', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'accept-proposal')->middleware(['actor', 'idempotent'])->name('api.v1.rental-bookings.accept-proposal');
    Route::post('/rental-bookings/{bookingId}/cancel', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'cancel')->middleware('actor')->name('api.v1.rental-bookings.cancel');
    Route::post('/rental-bookings/{bookingId}/handover', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'handover')->middleware('actor')->name('api.v1.rental-bookings.handover');
    Route::post('/rental-bookings/{bookingId}/acknowledge', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'acknowledge')->middleware('actor')->name('api.v1.rental-bookings.acknowledge');
    Route::post('/rental-bookings/{bookingId}/extension', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'extension')->middleware('actor')->name('api.v1.rental-bookings.extension');
    Route::post('/rental-bookings/{bookingId}/extension-approve', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'extension-approve')->middleware('actor')->name('api.v1.rental-bookings.extension-approve');
    Route::post('/rental-bookings/{bookingId}/extension-decline', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'extension-decline')->middleware('actor')->name('api.v1.rental-bookings.extension-decline');
    Route::post('/rental-bookings/{bookingId}/return', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'return')->middleware('actor')->name('api.v1.rental-bookings.return');
    Route::post('/rental-bookings/{bookingId}/charges', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'charges')->middleware('actor')->name('api.v1.rental-bookings.charges');
    Route::post('/rental-bookings/{bookingId}/complete', [RentalController::class, 'act'])->whereUuid('bookingId')->defaults('action', 'complete')->middleware('actor')->name('api.v1.rental-bookings.complete');
    Route::post('/rental-charges/{chargeId}/accept', [RentalController::class, 'charge'])->whereUuid('chargeId')->defaults('action', 'accept')->middleware('actor')->name('api.v1.rental-charges.accept');
    Route::post('/rental-charges/{chargeId}/dispute', [RentalController::class, 'charge'])->whereUuid('chargeId')->defaults('action', 'dispute')->middleware('actor')->name('api.v1.rental-charges.dispute');

    // Industrial property (IW-081).
    Route::get('/me/property-listings', [PropertyController::class, 'mine'])->middleware('actor:allow-suspended')->name('api.v1.property-listings.mine');
    Route::post('/me/property-listings', [PropertyController::class, 'save'])->middleware(['module:property,provider', 'actor', 'throttle:30,60'])->name('api.v1.property-listings.store');
    Route::get('/me/property-listings/{listingId}', [PropertyController::class, 'ownShow'])->whereUuid('listingId')->middleware('actor:allow-suspended')->name('api.v1.property-listings.show');
    Route::put('/me/property-listings/{listingId}', [PropertyController::class, 'save'])->whereUuid('listingId')->middleware(['module:property,provider', 'actor'])->name('api.v1.property-listings.update');
    Route::post('/me/property-listings/{listingId}/{action}', [PropertyController::class, 'ownerAction'])->whereUuid('listingId')->whereIn('action', ['submit', 'withdraw', 'reconfirm'])->middleware(['module:property,provider', 'actor'])->name('api.v1.property-listings.action');
    Route::put('/me/property-listings/{listingId}/occupancy', [PropertyController::class, 'occupancy'])->whereUuid('listingId')->middleware('actor')->name('api.v1.property-listings.occupancy');
    Route::get('/me/property-inquiries/received', [PropertyController::class, 'received'])->middleware('actor:allow-suspended')->name('api.v1.property-inquiries.received');
    Route::get('/me/property-favorites', [PropertyController::class, 'favorites'])->middleware('actor:allow-suspended')->name('api.v1.property-favorites.index');
    Route::put('/properties/{listingId}/favorite', [PropertyController::class, 'favorite'])->whereUuid('listingId')->middleware(['module:property,customer', 'actor'])->name('api.v1.property-favorites.add');
    Route::delete('/properties/{listingId}/favorite', [PropertyController::class, 'favorite'])->whereUuid('listingId')->middleware('actor')->name('api.v1.property-favorites.remove');
    Route::post('/properties/{listingId}/inquiries', [PropertyController::class, 'inquire'])->whereUuid('listingId')->middleware(['module:property,customer', 'actor', 'idempotent', 'throttle:20,60'])->name('api.v1.property-inquiries.store');
    Route::get('/me/property-inquiries', [PropertyController::class, 'myInquiries'])->middleware('actor:allow-suspended')->name('api.v1.property-inquiries.mine');
    Route::get('/property-inquiries/{inquiryId}', [PropertyController::class, 'inquiry'])->whereUuid('inquiryId')->middleware('actor:allow-suspended')->name('api.v1.property-inquiries.show');
    Route::post('/property-inquiries/{inquiryId}/{action}', [PropertyController::class, 'inquiryAction'])->whereUuid('inquiryId')->whereIn('action', ['answer', 'request_details', 'decline', 'share_address', 'close'])->middleware(['actor', 'throttle:60,1'])->name('api.v1.property-inquiries.action');
    Route::post('/property-inquiries/{inquiryId}/viewings', [PropertyController::class, 'proposeViewing'])->whereUuid('inquiryId')->middleware(['module:property,customer', 'actor', 'throttle:30,60'])->name('api.v1.property-viewings.store');
    Route::post('/property-viewings/{viewingId}/{action}', [PropertyController::class, 'viewingAction'])->whereUuid('viewingId')->whereIn('action', ['confirm', 'alternative', 'decline', 'cancel', 'completed', 'no_show'])->middleware(['actor', 'throttle:60,1'])->name('api.v1.property-viewings.action');
    Route::get('/property-inquiries/{inquiryId}/messages', [PropertyController::class, 'messages'])->whereUuid('inquiryId')->middleware('actor:allow-suspended')->name('api.v1.property-inquiries.messages');
    Route::post('/property-inquiries/{inquiryId}/messages', [PropertyController::class, 'send'])->whereUuid('inquiryId')->middleware(['module:messaging', 'actor', 'throttle:60,1'])->name('api.v1.property-inquiries.messages.send');

    // Report and block (IW-095) — behind the `safety` module. Reporting stays open to suspended accounts.
    Route::post('/reports', [SafetyController::class, 'report'])->middleware(['module:safety', 'actor:allow-suspended', 'idempotent', 'throttle:30,60'])->name('api.v1.reports.store');
    Route::get('/me/reports', [SafetyController::class, 'myReports'])->middleware('actor:allow-suspended')->name('api.v1.reports.mine');
    Route::get('/me/blocks', [SafetyController::class, 'blocks'])->middleware('actor:allow-suspended')->name('api.v1.blocks.index');
    Route::post('/me/blocks', [SafetyController::class, 'blockTarget'])->middleware(['module:safety', 'actor:allow-suspended', 'throttle:60,60'])->name('api.v1.blocks.target');
    Route::put('/me/blocks/{actorId}', [SafetyController::class, 'block'])->whereUuid('actorId')->middleware(['module:safety', 'actor:allow-suspended', 'throttle:60,60'])->name('api.v1.blocks.store');
    Route::delete('/me/blocks/{actorId}', [SafetyController::class, 'unblock'])->whereUuid('actorId')->middleware('actor:allow-suspended')->name('api.v1.blocks.destroy');

    // Employment (IW-094) — behind the `employment` module.
    Route::get('/me/worker-profile', [EmploymentController::class, 'profile'])->middleware('actor:allow-suspended')->name('api.v1.worker-profile.show');
    Route::put('/me/worker-profile', [EmploymentController::class, 'saveProfile'])->middleware(['module:employment,customer', 'actor'])->name('api.v1.worker-profile.save');
    Route::post('/vacancies/{vacancyId}/apply', [EmploymentController::class, 'apply'])->whereUuid('vacancyId')->middleware(['module:employment,customer', 'actor', 'idempotent', 'throttle:30,60'])->name('api.v1.vacancies.apply');
    Route::get('/me/job-applications', [EmploymentController::class, 'myApplications'])->middleware('actor:allow-suspended')->name('api.v1.job-applications.mine');
    Route::get('/me/vacancies', [EmploymentController::class, 'myVacancies'])->middleware('actor:allow-suspended')->name('api.v1.vacancies.mine');
    Route::post('/me/vacancies', [EmploymentController::class, 'saveVacancy'])->middleware(['module:employment,provider', 'actor', 'throttle:30,60'])->name('api.v1.vacancies.store');
    Route::put('/me/vacancies/{vacancyId}', [EmploymentController::class, 'saveVacancy'])->whereUuid('vacancyId')->middleware(['module:employment,provider', 'actor'])->name('api.v1.vacancies.update');
    Route::post('/me/vacancies/{vacancyId}/{action}', [EmploymentController::class, 'vacancyAction'])->whereUuid('vacancyId')->whereIn('action', ['publish', 'pause', 'resume', 'close'])->middleware(['module:employment,provider', 'actor'])->name('api.v1.vacancies.action');
    Route::get('/me/vacancies/{vacancyId}/applications', [EmploymentController::class, 'applicationsFor'])->whereUuid('vacancyId')->middleware('actor:allow-suspended')->name('api.v1.vacancies.applications');
    Route::get('/job-applications/{applicationId}', [EmploymentController::class, 'application'])->whereUuid('applicationId')->middleware('actor:allow-suspended')->name('api.v1.job-applications.show');
    Route::post('/job-applications/{applicationId}/{action}', [EmploymentController::class, 'move'])->whereUuid('applicationId')->whereIn('action', ['shortlist', 'interview', 'offer', 'reject', 'withdraw', 'accept', 'decline'])->middleware(['actor', 'throttle:60,1'])->name('api.v1.job-applications.move');
    Route::get('/job-applications/{applicationId}/messages', [EmploymentController::class, 'messages'])->whereUuid('applicationId')->middleware('actor:allow-suspended')->name('api.v1.job-applications.messages');
    Route::post('/job-applications/{applicationId}/messages', [EmploymentController::class, 'send'])->whereUuid('applicationId')->middleware(['module:messaging', 'actor', 'throttle:60,1'])->name('api.v1.job-applications.messages.send');

    // Saved property searches with alerts (IW-097).
    Route::get('/me/saved-searches', [PropertyController::class, 'savedSearches'])->middleware('actor:allow-suspended')->name('api.v1.saved-searches.index');
    Route::post('/me/saved-searches', [PropertyController::class, 'saveSearch'])->middleware(['module:property,customer', 'actor', 'throttle:30,60'])->name('api.v1.saved-searches.store');
    Route::patch('/me/saved-searches/{searchId}', [PropertyController::class, 'updateSearch'])->whereUuid('searchId')->middleware('actor:allow-suspended')->name('api.v1.saved-searches.update');
    Route::delete('/me/saved-searches/{searchId}', [PropertyController::class, 'deleteSearch'])->whereUuid('searchId')->middleware('actor:allow-suspended')->name('api.v1.saved-searches.destroy');

    // Lease offers and records (IW-090) — behind the `lease` module.
    Route::get('/lease-terms', [LeaseController::class, 'terms'])->middleware('module:lease')->name('api.v1.lease-terms');
    Route::post('/property-inquiries/{inquiryId}/lease-offers', [LeaseController::class, 'sendOffer'])->whereUuid('inquiryId')->middleware(['module:lease,provider', 'actor', 'throttle:30,60'])->name('api.v1.lease-offers.store');
    Route::get('/property-inquiries/{inquiryId}/lease-offers', [LeaseController::class, 'offers'])->whereUuid('inquiryId')->middleware('actor:allow-suspended')->name('api.v1.lease-offers.index');
    Route::post('/lease-offers/{offerId}/{action}', [LeaseController::class, 'closeOffer'])->whereUuid('offerId')->whereIn('action', ['withdraw', 'decline'])->middleware('actor')->name('api.v1.lease-offers.close');
    Route::post('/lease-offers/{offerId}/accept', [LeaseController::class, 'accept'])->whereUuid('offerId')->middleware(['module:lease,customer', 'actor', 'idempotent', 'throttle:20,60'])->name('api.v1.lease-offers.accept');
    Route::get('/me/leases', [LeaseController::class, 'mine'])->middleware('actor:allow-suspended')->name('api.v1.leases.mine');
    Route::get('/leases/{leaseId}', [LeaseController::class, 'show'])->whereUuid('leaseId')->middleware('actor:allow-suspended')->name('api.v1.leases.show');
    Route::post('/leases/{leaseId}/records', [LeaseController::class, 'record'])->whereUuid('leaseId')->middleware(['actor', 'throttle:60,60'])->name('api.v1.leases.records');
    Route::post('/leases/{leaseId}/{action}', [LeaseController::class, 'transition'])->whereUuid('leaseId')->whereIn('action', ['confirm', 'decline', 'cancel'])->middleware('actor')->name('api.v1.leases.transition');

    // Labour supply (IW-092) — never public.
    Route::get('/me/labour-workers', [LabourController::class, 'workers'])->middleware('actor:allow-suspended')->name('api.v1.labour-workers.index');
    Route::post('/me/labour-workers', [LabourController::class, 'saveWorker'])->middleware(['module:labour,provider', 'actor', 'throttle:60,60'])->name('api.v1.labour-workers.store');
    Route::put('/me/labour-workers/{workerId}', [LabourController::class, 'saveWorker'])->whereUuid('workerId')->middleware('actor')->name('api.v1.labour-workers.update');
    Route::get('/labour-feed', [LabourController::class, 'feed'])->middleware(['module:labour,provider', 'actor:allow-suspended'])->name('api.v1.labour-feed');
    Route::get('/labour-requests/{requestId}/as-provider', [LabourController::class, 'asProvider'])->whereUuid('requestId')->middleware(['module:labour,provider', 'actor:allow-suspended'])->name('api.v1.labour-requests.as-provider');
    Route::put('/labour-requests/{requestId}/offer', [LabourController::class, 'submitOffer'])->whereUuid('requestId')->middleware(['module:labour,provider', 'actor', 'throttle:30,60'])->name('api.v1.labour-offers.submit');
    Route::post('/labour-offers/{offerId}/withdraw', [LabourController::class, 'withdraw'])->whereUuid('offerId')->middleware('actor')->name('api.v1.labour-offers.withdraw');
    Route::get('/me/labour-offers', [LabourController::class, 'myOffers'])->middleware('actor:allow-suspended')->name('api.v1.labour-offers.mine');
    Route::post('/labour-assignments/{assignmentId}/attendance', [LabourController::class, 'recordAttendance'])->whereUuid('assignmentId')->middleware(['actor', 'throttle:120,60'])->name('api.v1.labour-attendance.store');
    Route::post('/labour-requests', [LabourController::class, 'store'])->middleware(['module:labour,customer', 'actor', 'idempotent', 'throttle:10,60'])->name('api.v1.labour-requests.store');
    Route::get('/labour-requests', [LabourController::class, 'mine'])->middleware('actor:allow-suspended')->name('api.v1.labour-requests.index');
    Route::get('/labour-requests/{requestId}', [LabourController::class, 'show'])->whereUuid('requestId')->middleware('actor:allow-suspended')->name('api.v1.labour-requests.show');
    Route::post('/labour-requests/{requestId}/cancel', [LabourController::class, 'cancel'])->whereUuid('requestId')->middleware('actor')->name('api.v1.labour-requests.cancel');
    Route::post('/labour-offers/{offerId}/accept', [LabourController::class, 'accept'])->whereUuid('offerId')->middleware(['module:labour,customer', 'actor', 'idempotent'])->name('api.v1.labour-offers.accept');
    Route::post('/labour-attendance/{attendanceId}/confirm', [LabourController::class, 'review'])->whereUuid('attendanceId')->defaults('action', 'confirm')->middleware('actor')->name('api.v1.labour-attendance.confirm');
    Route::post('/labour-attendance/{attendanceId}/dispute', [LabourController::class, 'review'])->whereUuid('attendanceId')->defaults('action', 'dispute')->middleware('actor')->name('api.v1.labour-attendance.dispute');
    Route::get('/labour-requests/{requestId}/work', [LabourController::class, 'work'])->whereUuid('requestId')->middleware('actor:allow-suspended')->name('api.v1.labour-requests.work');
    // Labour part 2 (IW-099): partial fulfilment, site code, changes, incidents.
    Route::post('/labour-requests/{requestId}/finish', [LabourController::class, 'finish'])->whereUuid('requestId')->middleware('actor')->name('api.v1.labour-requests.finish');
    Route::post('/labour-requests/{requestId}/site-code', [LabourController::class, 'siteCode'])->whereUuid('requestId')->middleware(['actor', 'throttle:20,60'])->name('api.v1.labour-requests.site-code');
    Route::post('/labour-assignments/{assignmentId}/changes', [LabourController::class, 'proposeChange'])->whereUuid('assignmentId')->middleware(['actor', 'throttle:30,60'])->name('api.v1.labour-changes.store');
    Route::post('/labour-changes/{changeId}/{decision}', [LabourController::class, 'decideChange'])->whereUuid('changeId')->whereIn('decision', ['approve', 'decline', 'cancel'])->middleware('actor')->name('api.v1.labour-changes.decide');
    Route::post('/labour-assignments/{assignmentId}/remove', [LabourController::class, 'removeWorker'])->whereUuid('assignmentId')->middleware('actor')->name('api.v1.labour-assignments.remove');
    Route::get('/labour-requests/{requestId}/incidents', [LabourController::class, 'incidents'])->whereUuid('requestId')->middleware('actor:allow-suspended')->name('api.v1.labour-incidents.index');
    Route::post('/labour-requests/{requestId}/incidents', [LabourController::class, 'reportIncident'])->whereUuid('requestId')->middleware(['actor:allow-suspended', 'throttle:30,60'])->name('api.v1.labour-incidents.store');
    Route::get('/labour-offers/{offerId}/messages', [LabourController::class, 'messages'])->whereUuid('offerId')->middleware('actor:allow-suspended')->name('api.v1.labour-offers.messages');
    Route::post('/labour-offers/{offerId}/messages', [LabourController::class, 'send'])->whereUuid('offerId')->middleware(['module:messaging', 'actor', 'throttle:60,1'])->name('api.v1.labour-offers.messages.send');
    Route::post('/rental-charges/{chargeId}/withdraw', [RentalController::class, 'charge'])->whereUuid('chargeId')->defaults('action', 'withdraw')->middleware('actor')->name('api.v1.rental-charges.withdraw');
    Route::get('/rental-bookings/{bookingId}/messages', [RentalController::class, 'messages'])->whereUuid('bookingId')->middleware('actor:allow-suspended')->name('api.v1.rental-bookings.messages');
    Route::post('/rental-bookings/{bookingId}/messages', [RentalController::class, 'send'])->whereUuid('bookingId')->middleware(['module:messaging', 'actor', 'throttle:60,1'])->name('api.v1.rental-bookings.messages.send');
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
