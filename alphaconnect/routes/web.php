<?php

use App\Http\Controllers\ActiveSessionsController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\Hotspot\ConnectController;
use App\Http\Controllers\Hotspot\PaymentController;
use App\Http\Controllers\Hotspot\PaymentSimulationController;
use App\Http\Controllers\Hotspot\PortalController;
use App\Http\Controllers\Hotspot\QuickConnectController;
use App\Http\Controllers\Hotspot\RealPaymentTestController;
use App\Http\Controllers\Hotspot\VoucherController;
use App\Http\Controllers\HotspotPortalController;
use App\Http\Controllers\HotspotPreviewController;
use App\Http\Controllers\HotspotSessionController;
use App\Http\Controllers\HotspotSiteController;
use App\Http\Controllers\HotspotThemeController;
use App\Http\Controllers\InsightsController;
use App\Http\Controllers\Payment\CallbackController;
use App\Http\Controllers\PaymentSettlementController;
use App\Http\Controllers\PlatformBillingController;
use App\Http\Controllers\PlatformInvoiceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TechnicianController;
use App\Http\Controllers\TenantOnboardingController;
use App\Models\HotspotSite;
use App\Models\HotspotTheme;
use App\Modules\Billing\Controllers\BillingController;
use App\Modules\Customers\Controllers\CustomerController;
use App\Modules\DocsScraper\Controllers\DocScraperController;
use App\Modules\Finance\Controllers\ExpenseController;
use App\Modules\Leads\Controllers\LeadController;
use App\Modules\Network\Controllers\EquipmentController;
use App\Modules\Network\Controllers\PackageController;
use App\Modules\Network\Controllers\RouterController;
use App\Modules\Network\Controllers\RouterProvisioningController;
use App\Modules\Outreach\Controllers\OutreachController;
use App\Modules\Support\Controllers\SupportTicketController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

// ─── Tenant Subdomain Routes (ISP portals) ────────────────────────────
Route::domain('{subdomain}.'.config('app.tenant_base_domain', 'alphaconnect.co.ke'))
    ->middleware(['web', 'tenant.resolve'])
    ->group(function () {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])
            ->name('tenant.login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])
            ->name('tenant.login.store');
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
            ->name('tenant.logout');

        Route::middleware(['auth', 'tenant.user', 'verified'])
            ->group(function () {
                Route::get('/onboarding/status', [TenantOnboardingController::class, 'status'])
                    ->name('tenant.subdomain.onboarding.status');
                Route::post('/onboarding/provisioning/retry', [TenantOnboardingController::class, 'retry'])
                    ->middleware('throttle:3,1')
                    ->name('tenant.subdomain.onboarding.retry');
            });

        Route::middleware(['auth', 'tenant.user', 'verified', 'license.active'])
            ->group(function () {
                Route::get('/dashboard', [BillingController::class, 'dashboard'])
                    ->name('tenant.dashboard');
            });
    });

// Public RouterOS .rsc provisioning script download
Route::get('/routers/provision/{token}/{filename}', [RouterProvisioningController::class, 'download'])->name('routers.provision.download');

// ─── Public HotSpot Captive Portal & Payment Routes (Phase 2 & Phase 3) ───
Route::get('/portal/login', [PortalController::class, 'login'])->name('portal.login');
Route::post('/hotspot/payment/initiate', [PaymentController::class, 'initiate'])->name('hotspot.payment.initiate');
Route::post('/hotspot/tv/initiate', [PaymentController::class, 'initiate'])->name('hotspot.tv.initiate');
Route::post('/hotspot/quick-connect', [QuickConnectController::class, 'connect'])->name('hotspot.quick_connect');
Route::get('/hotspot/autoconnect/check', [QuickConnectController::class, 'checkAutoConnect'])->name('hotspot.autoconnect.check');
Route::get('/hotspot/payment/status', [PaymentController::class, 'checkStatus'])->name('hotspot.payment.status');
// Manual force-activation: session-guarded endpoint for completed payments where fast-path was deferred
Route::post('/hotspot/payment/force-activate', [PaymentController::class, 'forceActivate'])->name('hotspot.payment.force_activate');
Route::post('/hotspot/voucher/redeem', [VoucherController::class, 'redeem'])->name('hotspot.voucher.redeem');
Route::match(['get', 'post'], '/hotspot/connect', [ConnectController::class, 'connect'])->name('hotspot.connect');

// ─── Payment Provider Webhooks ───
Route::post('/payment/callback/mpesa', [CallbackController::class, 'darajaCallback'])
    ->middleware(\App\Http\Middleware\VerifyMpesaCallback::class . ':default')
    ->name('payment.callback.mpesa');

// Legacy / Preview endpoints
Route::post('/hotspot/purchase/{plan}', [HotspotPreviewController::class, 'purchase'])->name('hotspot.purchase');
Route::get('/api/portal-config', [HotspotPortalController::class, 'config'])->name('portal.config');
Route::get('/api/portal/stream', [HotspotPortalController::class, 'stream'])->name('portal.stream');
Route::post('/hotspot/portal/initiate', [PaymentController::class, 'initiate'])->name('hotspot.portal.initiate');
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/hotspot/real-payment-test', [RealPaymentTestController::class, 'index'])->name('hotspot.real.payment.test');
    Route::get('/hotspot/payment-simulation', [PaymentSimulationController::class, 'index'])->name('hotspot.payment.simulation');
    Route::post('/hotspot/payment-simulation/start', [PaymentSimulationController::class, 'start'])->name('hotspot.payment.simulation.start');
    Route::post('/hotspot/payment-simulation/advance', [PaymentSimulationController::class, 'advance'])->name('hotspot.payment.simulation.advance');
    Route::post('/hotspot/payment-simulation/force-activate', [PaymentSimulationController::class, 'forceActivate'])->name('hotspot.payment.simulation.force_activate');
    Route::get('/hotspot/payment-simulation/state', [PaymentSimulationController::class, 'state'])->name('hotspot.payment.simulation.state');
    Route::post('/hotspot/payment-simulation/reset', [PaymentSimulationController::class, 'reset'])->name('hotspot.payment.simulation.reset');
    Route::get('/onboarding/status', [TenantOnboardingController::class, 'status'])
        ->name('tenant.onboarding.status');
    Route::post('/onboarding/provisioning/retry', [TenantOnboardingController::class, 'retry'])
        ->middleware('throttle:3,1')
        ->name('tenant.onboarding.retry');
});

Route::middleware(['auth', 'verified', 'license.active'])->group(function () {

    Route::get('/search', GlobalSearchController::class)->name('global.search');

    // ─── Dashboard ─────────────────────────────────────────────
    Route::get('/dashboard', [BillingController::class, 'dashboard'])->name('dashboard');

    // ─── Analytics (Retention & Growth) ─────────────────────────
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/retention', [AnalyticsController::class, 'index'])->name('analytics.retention');
    Route::get('/growth', [AnalyticsController::class, 'index'])->name('analytics.growth');

    // ─── Insights (Network, Revenue & Router Intelligence) ───────
    Route::get('/insights', [InsightsController::class, 'index'])->name('insights.index');
    Route::post('/insights/targets', [InsightsController::class, 'saveTargets'])->name('insights.targets.store');
    Route::get('/insights/export', [InsightsController::class, 'export'])->name('insights.export');
    Route::get('/insights/top-packages', [InsightsController::class, 'topPackages'])->name('insights.top-packages');
    Route::get('/insights/top-customers', [InsightsController::class, 'topCustomers'])->name('insights.top-customers');

    // ─── Subscribers (Customers) ────────────────────────────────
    Route::get('/subscribers', [CustomerController::class, 'index'])->name('subscribers.index');
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/users', [CustomerController::class, 'index'])->name('users.index');
    Route::get('/subscribers/{customer}', [CustomerController::class, 'show'])->name('subscribers.show');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::post('/customers/{customer}/extend', [CustomerController::class, 'extendValidity'])->name('customers.extend');
    Route::post('/customers/{customer}/change-package', [CustomerController::class, 'changePackage'])->name('customers.change_package');
    Route::post('/customers/compensate', [CustomerController::class, 'compensate'])->name('customers.compensate');
    Route::post('/customers/{customer}/notes', [CustomerController::class, 'storeNote'])->name('customers.notes.store');
    Route::post('/customers/{customer}/sms', [CustomerController::class, 'sendSms'])->name('customers.sms.send');
    Route::patch('/customers/{customer}/status', [CustomerController::class, 'toggleStatus'])->name('customers.status');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

    // ─── Packages (Plans) ───────────────────────────────────────
    Route::get('/packages', [PackageController::class, 'index'])->name('packages.index');
    Route::post('/packages', [PackageController::class, 'store'])->name('packages.store');
    Route::put('/packages/{package}', [PackageController::class, 'update'])->name('packages.update');
    Route::delete('/packages/{package}', [PackageController::class, 'destroy'])->name('packages.destroy');
    Route::post('/packages/{package}/duplicate', [PackageController::class, 'duplicate'])->name('packages.duplicate');
    Route::patch('/packages/{package}/visibility', [PackageController::class, 'toggleVisibility'])->name('packages.visibility');

    // ─── Vouchers ────────────────────────────────────────────────
    Route::get('/vouchers', [App\Modules\Network\Controllers\VoucherController::class, 'index'])->name('vouchers.index');
    Route::post('/vouchers/generate', [App\Modules\Network\Controllers\VoucherController::class, 'generate'])->name('vouchers.generate');
    Route::post('/vouchers/redeem', [App\Modules\Network\Controllers\VoucherController::class, 'redeem'])->name('vouchers.redeem');
    Route::post('/vouchers/{voucher}/extend', [App\Modules\Network\Controllers\VoucherController::class, 'extend'])->name('vouchers.extend');
    Route::delete('/vouchers/{voucher}', [App\Modules\Network\Controllers\VoucherController::class, 'destroy'])->name('vouchers.destroy');
    Route::patch('/vouchers/{voucher}/status', [App\Modules\Network\Controllers\VoucherController::class, 'updateStatus'])->name('vouchers.status');

    // ─── Leads (Sales Pipeline) ─────────────────────────────────
    Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
    Route::post('/leads', [LeadController::class, 'store'])->name('leads.store');
    Route::put('/leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
    Route::post('/leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');
    Route::delete('/leads/{lead}', [LeadController::class, 'destroy'])->name('leads.destroy');

    // ─── Support Tickets ────────────────────────────────────────
    Route::get('/support', [SupportTicketController::class, 'index'])->name('support.index');
    Route::post('/support', [SupportTicketController::class, 'store'])->name('support.store');
    Route::patch('/support/{ticket}/status', [SupportTicketController::class, 'updateStatus'])->name('support.status');
    Route::patch('/support/{ticket}/assign', [SupportTicketController::class, 'assign'])->name('support.assign');
    Route::post('/support/{ticket}/reply', [SupportTicketController::class, 'reply'])->name('support.reply');
    Route::delete('/support/{ticket}', [SupportTicketController::class, 'destroy'])->name('support.destroy');

    // ─── Settings & Technician Management ────────────────────────
    Route::middleware('settings.access:owner,admin')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::patch('/settings/organization', [SettingsController::class, 'updateOrganization'])
        ->middleware('settings.access:owner,admin')
        ->name('settings.organization.update');
        Route::get('/settings/{section}', [SettingsController::class, 'index'])->name('settings.section');
        Route::post('/settings/technicians', [TechnicianController::class, 'store'])->name('technicians.store');
        Route::put('/settings/technicians/{technician}', [TechnicianController::class, 'update'])->name('technicians.update');
        Route::patch('/settings/technicians/{technician}/toggle-status', [TechnicianController::class, 'toggleStatus'])->name('technicians.toggleStatus');
        Route::delete('/settings/technicians/{technician}', [TechnicianController::class, 'destroy'])->name('technicians.destroy');
    });

    // ─── PPPoE Subscriber Management ────────────────────────────
    Route::get('/pppoe', function () {
        return Inertia\Inertia::render('PPPoE/Index');
    })->name('pppoe.index');
    Route::get('/pppoe/create', function () {
        return Inertia\Inertia::render('PPPoE/Create');
    })->name('pppoe.create');
    Route::get('/pppoe/{id}', function ($id) {
        return Inertia\Inertia::render('PPPoE/Edit', ['id' => $id]);
    })->name('pppoe.edit');

    // ─── Platform Licensing & SaaS Billing ─────────────────────
    Route::get('/billing', [PlatformBillingController::class, 'index'])->name('billing.index');
    Route::get('/invoices', [PlatformInvoiceController::class, 'index'])->name('platform.invoices.index');
    Route::get('/invoices/{invoice}/download-pdf', [PlatformInvoiceController::class, 'downloadPdf'])->name('platform.invoices.pdf');
    Route::post('/invoices/{invoice}/ai-quote', [PlatformBillingController::class, 'aiQuote'])->name('platform.invoices.ai_quote');
    Route::post('/invoices/{invoice}/pay', [PlatformBillingController::class, 'pay'])->name('platform.invoices.pay');
    Route::get('/invoices/{invoice}/payment-status', [PlatformBillingController::class, 'paymentStatus'])->name('platform.invoices.payment_status');

    // ─── Subscriber Payments & Settlements ──────────────────────
    Route::get('/payments', [PaymentSettlementController::class, 'index'])->name('payments.index');
    Route::post('/payments/{invoice}/pay', [PaymentSettlementController::class, 'payDemo'])->name('payments.pay');

    // Legacy fallback aliases for subscriber invoice links
    Route::get('/subscriber-invoices', [PaymentSettlementController::class, 'index'])->name('invoices.index');
    Route::post('/subscriber-invoices/{invoice}/pay', [PaymentSettlementController::class, 'payDemo'])->name('invoices.pay');

    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

    // ─── Network / Equipment Inventory ──────────────────────────
    Route::get('/routers', [RouterController::class, 'index'])->name('routers.index');
    Route::get('/routers/create', [RouterController::class, 'create'])->name('routers.create');
    Route::post('/routers', [RouterController::class, 'store'])->name('routers.store');
    Route::get('/routers/{router}', [RouterController::class, 'show'])->name('routers.show');
    Route::put('/routers/{router}', [RouterController::class, 'update'])->name('routers.update');
    Route::delete('/routers/{router}', [RouterController::class, 'destroy'])->name('routers.destroy');
    Route::post('/routers/{router}/simulate', [RouterController::class, 'simulate'])->name('routers.simulate');
    Route::get('/equipment', [EquipmentController::class, 'index'])->name('equipment.index');
    Route::post('/equipment', [EquipmentController::class, 'store'])->name('equipment.store');
    Route::put('/equipment/{equipment}', [EquipmentController::class, 'update'])->name('equipment.update');
    Route::delete('/equipment/{equipment}', [EquipmentController::class, 'destroy'])->name('equipment.destroy');

    // ─── Outreach (SMS & Campaigns) ───────────────────────────
    Route::get('/outreach', [OutreachController::class, 'index'])->name('outreach.index');
    Route::get('/outreach/create', [OutreachController::class, 'create'])->name('outreach.create');
    Route::get('/outreach/settings', [OutreachController::class, 'settings'])
        ->middleware('settings.access:owner,admin')
        ->name('outreach.settings');

    // ─── Centipid Docs Explorer for guide reference for rapid prototyping ─────────────────────────────────
    Route::get('/docs-center', [DocScraperController::class, 'index'])->name('docs.index');
    Route::post('/docs-center/sync', [DocScraperController::class, 'sync'])->name('docs.sync');

    // ─── Profile ────────────────────────────────────────────────
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // ─── Hotspot Themes & Sites ───────────────────────────────
    Route::get('/hotspot/themes', [HotspotThemeController::class, 'index'])->name('hotspot.themes.index');
    Route::put('/hotspot/themes/{theme}', [HotspotThemeController::class, 'update'])->name('hotspot.themes.update');
    Route::post('/hotspot/themes/{theme}/upload-logo', [HotspotThemeController::class, 'uploadLogo'])->name('hotspot.themes.uploadLogo');
    Route::post('/hotspot/themes/{theme}/packages', [HotspotThemeController::class, 'syncPackages'])->name('hotspot.themes.packages');
    Route::get('/hotspot/sites', [HotspotSiteController::class, 'index'])->name('hotspot.sites.index');
    Route::post('/hotspot/sites', [HotspotSiteController::class, 'store'])->name('hotspot.sites.store');
    Route::put('/hotspot/sites/{site}', [HotspotSiteController::class, 'update'])->name('hotspot.sites.update');
    Route::delete('/hotspot/sites/{site}', [HotspotSiteController::class, 'destroy'])->name('hotspot.sites.destroy');
    Route::get('/hotspot/sites/{site}/bundle', [HotspotSiteController::class, 'downloadBundle'])->name('hotspot.sites.bundle');
    Route::get('/hotspot/preview', [HotspotPreviewController::class, 'index'])->name('hotspot.preview');
    Route::get('/hotspot/admin-portal', function () {
        $sites = HotspotSite::with('tenant', 'theme')->get();
        $themes = HotspotTheme::with('settings')->get();

        return Inertia\Inertia::render('Hotspot/AdminPortal', [
            'sites' => $sites,
            'themes' => $themes,
        ]);
    })->name('hotspot.admin.portal');
    Route::get('/hotspot/preview/embed', [HotspotPreviewController::class, 'embed'])->name('hotspot.preview.embed');
    Route::get('/hotspot/preview/theme/{id}', [HotspotPreviewController::class, 'themePreview'])->name('hotspot.preview.theme');
    Route::get('/hotspot/preview/render/{id}/{template?}', [HotspotPreviewController::class, 'renderTemplate'])->name('hotspot.preview.render');
    Route::get('/hotspot/preview/servlets/{name}', [HotspotPreviewController::class, 'previewServlet'])->name('hotspot.preview.servlet');
    Route::post('/hotspot/preview/apply', [HotspotPreviewController::class, 'applyThemeToSite'])->name('hotspot.preview.apply');

    // ─── Hotspot Active Sessions ──────────────────────────────
    Route::get('/hotspot/sessions', [HotspotSessionController::class, 'index'])->name('hotspot.sessions.index');
    Route::delete('/hotspot/sites/{site}/sessions/{sessionId}', [HotspotSessionController::class, 'destroy'])->name('hotspot.sessions.destroy');
    Route::get('/sessions', [ActiveSessionsController::class, 'index'])->name('sessions.index');

    // ─── Outreach SMS Module (Web Inertia Views) ───────────────
    Route::prefix('outreach')->group(function () {
        Route::get('/', [OutreachController::class, 'index'])->name('outreach.index');
        Route::get('/create', [OutreachController::class, 'create'])->name('outreach.create');
    });

});

require __DIR__.'/auth.php';
