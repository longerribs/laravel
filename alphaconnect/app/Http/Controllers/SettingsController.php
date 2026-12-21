<?php

namespace App\Http\Controllers;

use App\Models\Technician;
use App\Models\Tenant;
use App\Models\TenantApiKey;
use App\Modules\Outreach\Services\SmsPricingService;
use App\Modules\Outreach\Services\SmsWalletService;
use App\Services\AI\AiMeteredBillingService;
use App\Services\Settings\SettingsAuditService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(Request $request, ?string $section = null): Response|\Illuminate\Http\RedirectResponse
    {
        $tenantId = (int) $request->attributes->get('tenant_id');
        $tenant = Tenant::findOrFail($tenantId);

        $aliases = [
            'organization' => 'workspace',
            'people' => 'technicians',
            'ai' => 'elara-ai',
        ];

        $contextualRoutes = [
            'communications' => 'outreach.settings',
            'billing' => 'billing.index',
        ];

        if ($section === 'account-security') {
            return redirect()->route('settings.section', ['section' => 'account']);
        }

        if ($section === 'organization') {
            return redirect()->route('settings.section', ['section' => 'workspace']);
        }

        if ($section === 'people') {
            return redirect()->route('settings.section', ['section' => 'technicians']);
        }

        if ($section === 'ai') {
            return redirect()->route('settings.section', ['section' => 'workspace'])
                ->with('settings_notice', 'ELARA AI has no central settings editor yet.');
        }

        $section = $aliases[$section] ?? $section;

        if ($section === null) {
            $legacyTab = $request->query('tab');
            $section = match ($legacyTab) {
                'general' => 'workspace',
                'account' => 'account',
                default => 'technicians',
            };
        }

        if (isset($contextualRoutes[$section])) {
            return redirect()->route($contextualRoutes[$section]);
        }

        if ($section === 'elara-ai') {
            return redirect()->route('settings.section', ['section' => 'workspace'])
                ->with('settings_notice', 'ELARA AI has no central settings editor yet.');
        }

        if (! in_array($section, ['workspace', 'technicians', 'communications', 'ai', 'account', 'billing', 'appearance'], true)) {
            abort(404, 'Settings section not found.');
        }

        $search = $request->query('search');
        $status = $request->query('status', 'all');

        $query = Technician::query()
            ->where('tenant_id', $tenantId)
            ->withCount(['tickets', 'openTickets'])
            ->latest();

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $technicians = $query->paginate(15)->withQueryString();

        $stats = [
            'total' => Technician::where('tenant_id', $tenantId)->count(),
            'active' => Technician::where('tenant_id', $tenantId)->where('status', 'active')->count(),
            'inactive' => Technician::where('tenant_id', $tenantId)->where('status', 'inactive')->count(),
        ];

        $canAdministrate = in_array($request->attributes->get('tenant_role'), ['owner', 'admin'], true);

        $smsSettings = null;
        $smsWallet = null;
        $smsApiKey = null;
        $aiBillingStatus = null;
        $billingSummary = null;

        if ($canAdministrate) {
            $smsSettings = app(SmsPricingService::class)->getSettings($tenantId);
            $smsWallet = app(SmsWalletService::class)->getBalance($tenantId);
            $activeKey = TenantApiKey::where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->latest('id')
                ->first();

            $smsApiKey = $activeKey ? [
                'key_name' => $activeKey->key_name,
                'has_key' => true,
                'masked_key' => '••••••••' . substr((string) $activeKey->api_key, -4),
            ] : [
                'key_name' => 'AlphaConnect Tenant Key',
                'has_key' => false,
                'masked_key' => null,
            ];

            $aiBillingStatus = app(AiMeteredBillingService::class)->getBillingStatus($tenant);
            $billingSummary = [
                'status' => $tenant->status ?? 'active',
                'plan_name' => $tenant->plan_name ?? 'Standard',
                'billing_email' => $tenant->email ?? null,
                'billing_phone' => $tenant->phone ?? null,
            ];
        }

        return Inertia::render('Settings/Index', [
            'tenant' => $tenant,
            'technicians' => $technicians,
            'stats' => $stats,
            'smsSettings' => $smsSettings,
            'smsWallet' => $smsWallet,
            'smsApiKey' => $smsApiKey,
            'aiBillingStatus' => $aiBillingStatus,
            'billingSummary' => $billingSummary,
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
            'filters' => [
                'search' => $search ?? '',
                'status' => $status,
                'tab' => $request->query('tab', 'technicians'),
                'section' => $section,
            ],
            'settingsCapabilities' => [
                'role' => $request->attributes->get('tenant_role'),
                'canAdministrate' => $canAdministrate,
            ],
        ]);
    }

    public function updateOrganization(Request $request, SettingsAuditService $auditService): RedirectResponse
    {
        $tenantId = (int) $request->attributes->get('tenant_id');
        $tenant = Tenant::findOrFail($tenantId);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);

        $auditFields = ['name', 'email', 'phone'];
        $before = $tenant->only($auditFields);
        $tenant->update($validated);
        $auditService->record(
            $request,
            $tenant->id,
            'organization',
            'update',
            $before,
            $tenant->fresh()->only($auditFields),
        );

        return redirect()
            ->route('settings.index', ['tab' => 'general'])
            ->with('status', 'organization-updated');
    }
}
