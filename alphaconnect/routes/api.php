<?php

use App\Http\Controllers\ActiveSessionsController;
use App\Http\Controllers\AIActionController;
use App\Http\Controllers\AIController;
use App\Http\Controllers\AIConversationController;
use App\Http\Controllers\PPPoEController;
use App\Http\Middleware\AuthenticateOutreachRequest;
use App\Http\Middleware\EnsurePlatformOperator;
use App\Http\Middleware\VerifyMpesaCallback;
use App\Modules\Outreach\Controllers\SmsApiController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

/**
 * API Routes
 *
 * All routes are prefixed with '/api' and require authentication.
 * These endpoints are for programmatic access (Vue.js, mobile apps, integrations).
 */
Route::middleware(['auth:sanctum'])->group(function () {

    // ─── PPPoE Subscriber Management ────────────────────────────
    Route::apiResource('pppoe', PPPoEController::class);

    // PPPoE Subscriber Actions
    Route::patch('pppoe/{id}/suspend', [PPPoEController::class, 'suspend'])->name('pppoe.suspend');
    Route::patch('pppoe/{id}/reactivate', [PPPoEController::class, 'reactivate'])->name('pppoe.reactivate');
    Route::get('pppoe/{id}/sync-logs', [PPPoEController::class, 'getSyncLogs'])->name('pppoe.syncLogs');

    // PPPoE Utilities
    Route::post('pppoe/check-username', [PPPoEController::class, 'checkUsername'])->name('pppoe.checkUsername');

    // ─── PPPoE Live Session Monitoring ──────────────────────────
    Route::get('pppoe/sessions', [PPPoEController::class, 'listSessions'])->name('pppoe.sessions.index');
    Route::get('pppoe/sessions/metrics/summary', [PPPoEController::class, 'getSessionMetrics'])->name('pppoe.sessions.metrics');

    // Get all active sessions for a specific username (returns array, not single session)
    Route::get('pppoe/sessions/{username}', [PPPoEController::class, 'showSession'])->name('pppoe.sessions.show');

    // Terminate a specific session by acctuniqueid (not bulk-kill by username)
    Route::post('pppoe/sessions/terminate-by-id', [PPPoEController::class, 'terminateSession'])->name('pppoe.sessions.terminate');

    // Per-subscriber historical usage analytics
    Route::get('pppoe/{id}/usage', [PPPoEController::class, 'getSubscriberUsage'])->name('pppoe.usage');

    // ─── Unified Active Sessions Dashboard ──────────────────────
    // Combined PPPoE (RADIUS) + Hotspot (RouterOS) live sessions
    Route::get('sessions/active', [ActiveSessionsController::class, 'apiIndex'])->name('sessions.active');
    Route::post('sessions/pppoe/terminate', [ActiveSessionsController::class, 'terminatePPPoE'])->name('sessions.pppoe.terminate');
    Route::post('sessions/hotspot/terminate', [ActiveSessionsController::class, 'terminateHotspot'])->name('sessions.hotspot.terminate');
});

// ─── ELARA AI Assistant ──────────────────────────────────────────
// Supports both Web session cookies (from Vue dashboard) and Sanctum Bearer tokens (from API/CLI)
Route::middleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    'auth:sanctum,web',
    'license.active',
])->group(function () {
    Route::get('ai/conversations', [AIConversationController::class, 'index'])->name('ai.conversations.index');
    Route::get('ai/billing-status', [AIController::class, 'billingStatus'])->name('ai.billing.status');
    Route::patch('ai/tenant-settings', [AIController::class, 'updateTenantSettings'])
        ->middleware('settings.access:owner,admin')
        ->name('ai.tenant.settings');
    Route::get('ai/suggestions', [AIController::class, 'suggestions'])->middleware('throttle:ai-suggestions')->name('ai.suggestions');
    Route::middleware('throttle:ai-chat')->group(function () {
        Route::post('ai/chat/stream', [AIController::class, 'stream'])->name('ai.chat.stream');
        Route::post('ai/chat', [AIController::class, 'chat'])->name('ai.chat');
    });
    Route::post('ai/actions/{action}/confirm', [AIActionController::class, 'confirm'])->name('ai.actions.confirm');
    Route::post('ai/actions/{action}/cancel', [AIActionController::class, 'cancel'])->name('ai.actions.cancel');
    Route::post('ai/conversations', [AIConversationController::class, 'store'])->name('ai.conversations.store');
    Route::get('ai/conversations/{conversation}', [AIConversationController::class, 'show'])->name('ai.conversations.show');
    Route::delete('ai/conversations/{conversation}', [AIConversationController::class, 'destroy'])->name('ai.conversations.destroy');
});

// ─── Outreach SMS Module (Authenticated via Web Session or Tenant API Key) ──
Route::prefix('outreach')->middleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    AuthenticateOutreachRequest::class,
])->group(function () {
    Route::post('/send', [SmsApiController::class, 'send'])->name('api.outreach.send');
    Route::get('/balance', [SmsApiController::class, 'balance'])->name('api.outreach.balance');
    Route::get('/history', [SmsApiController::class, 'history'])->name('api.outreach.history');
    Route::post('/topup', [SmsApiController::class, 'topup'])->middleware('throttle:10,1')->name('api.outreach.topup');
    Route::get('/topup/status', [SmsApiController::class, 'topupStatus'])->name('api.outreach.topup.status');
    Route::middleware('settings.access:owner,admin')->group(function () {
        Route::post('/settings', [SmsApiController::class, 'updateSettings'])->name('api.outreach.settings.update');
        Route::post('/api-key', [SmsApiController::class, 'saveApiKey'])
            ->middleware('password.confirm')
            ->name('api.outreach.apikey.save');
        Route::post('/api-key/regenerate', [SmsApiController::class, 'regenerateApiKey'])
            ->middleware('password.confirm')
            ->name('api.outreach.apikey.regenerate');
        Route::post('/provider-key', [SmsApiController::class, 'saveProviderKey'])->name('api.outreach.providerkey.save');
    });
});

// ─── Outreach Platform Operator Actions (Super-Admin Only) ──────
Route::prefix('outreach')->middleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    'auth:sanctum,web',
    EnsurePlatformOperator::class,
])->group(function () {
    Route::post('/award', [SmsApiController::class, 'awardUnits'])->name('api.outreach.award');
});

// ─── Outreach Public Webhooks (No auth required) ───────────────
Route::prefix('outreach')->group(function () {
    Route::match(['get', 'post'], '/dlr', [SmsApiController::class, 'dlrCallback'])->name('api.outreach.dlr');
    Route::post('/topup/callback', [SmsApiController::class, 'topupCallback'])
        ->middleware(VerifyMpesaCallback::class . ':sms_topup')
        ->name('api.outreach.topup.callback');
});

// ─── RouterOS Provisioning & Telemetry Callbacks ───────────────
Route::prefix('routers')->group(function () {
    Route::post('/provision/callback', [\App\Modules\Network\Controllers\RouterProvisioningController::class, 'callback'])->name('api.routers.provision.callback');
    Route::post('/heartbeat', [\App\Modules\Network\Controllers\RouterProvisioningController::class, 'heartbeat'])->name('api.routers.heartbeat');
});

// ─── Internal Go Poller Discovery ──────────────────────────────
Route::prefix('internal/routers')
    ->middleware([\App\Http\Middleware\VerifyPollerToken::class])
    ->group(function () {
        Route::get('/poll-targets', [\App\Modules\Network\Controllers\RouterProvisioningController::class, 'pollTargets'])
            ->name('api.internal.routers.poll-targets');
    });

// Internal fail-closed authorization and correlated reservation release.
Route::prefix('internal/radius')
    ->middleware([\App\Http\Middleware\VerifyHotspotRadiusAuthorizationToken::class])
    ->group(function () {
        Route::post('/authorize', [\App\Http\Controllers\Internal\HotspotRadiusAuthorizationController::class, 'authorize'])
            ->name('api.internal.radius.authorize');
        Route::post('/reservations/release', [\App\Http\Controllers\Internal\HotspotRadiusAuthorizationController::class, 'release'])
            ->name('api.internal.radius.reservations.release');
    });
