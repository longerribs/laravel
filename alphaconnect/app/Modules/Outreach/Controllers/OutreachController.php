<?php

namespace App\Modules\Outreach\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Router;
use App\Models\SmsRequest;
use App\Models\SmsTopupTransaction;
use App\Models\TenantApiKey;
use App\Modules\Outreach\Services\SmsPricingService;
use App\Modules\Outreach\Services\SmsWalletService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * OutreachController
 *
 * Handles Inertia view rendering for SMS Outbox Overview,
 * Compose SMS, and SMS Configuration/Settings.
 */
class OutreachController extends Controller
{
    public function __construct(
        protected SmsWalletService $walletService,
        protected SmsPricingService $pricingService
    ) {}

    /**
     * Resolve tenant ID for the current authenticated user.
     */
    protected function getTenantId(Request $request): int
    {
        if ($tenantId = $request->attributes->get('tenant_id')) {
            return (int) $tenantId;
        }

        $user = $request->user();
        if ($user && ! empty($user->tenant_id)) {
            return (int) $user->tenant_id;
        }

        abort(409, 'An active tenant and active membership are required.');
    }

    /**
     * SMS Outbox Overview (Dashboard).
     * Corresponds to smsoverview.png mockup.
     */
    public function index(Request $request): Response
    {
        $tenantId = $this->getTenantId($request);
        $tab = $request->query('tab', 'all');
        $search = $request->query('search', '');

        // 1. Calculate Summary Telemetry Cards
        $total24h = SmsRequest::where('tenant_id', $tenantId)
            ->where('created_at', '>=', now()->subHours(24))
            ->count();

        $totalAll = SmsRequest::where('tenant_id', $tenantId)->count();
        $deliveredCount = SmsRequest::where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->where('delivery_status', 'delivered')
                    ->orWhere('status', 'completed');
            })->count();

        $failedCount = SmsRequest::where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->where('delivery_status', 'failed')
                    ->orWhere('status', 'failed');
            })->count();

        $pendingCount = SmsRequest::where('tenant_id', $tenantId)
            ->whereIn('status', ['pending', 'accepted'])
            ->whereNotIn('delivery_status', ['delivered', 'failed'])
            ->count();

        $deliveryRate = $totalAll > 0 ? round(($deliveredCount / $totalAll) * 100, 1) : 100.0;

        // 30-day unit spend
        $unitsSpent30d = (float) SmsRequest::where('tenant_id', $tenantId)
            ->where('created_at', '>=', now()->subDays(30))
            ->whereIn('status', ['accepted', 'completed'])
            ->sum('final_cost');

        $wallet = $this->walletService->getBalance($tenantId);
        $settings = $this->pricingService->getSettings($tenantId);

        // 2. Query Paginated SMS Messages
        $query = SmsRequest::with('customer')
            ->where('tenant_id', $tenantId);

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('recipient', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhere('request_reference', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                            ->orWhere('account_number', 'like', "%{$search}%");
                    });
            });
        }

        if ($tab === 'delivered') {
            $query->where(function ($q) {
                $q->where('delivery_status', 'delivered')
                    ->orWhere('status', 'completed');
            });
        } elseif ($tab === 'failed') {
            $query->where(function ($q) {
                $q->where('delivery_status', 'failed')
                    ->orWhere('status', 'failed');
            });
        } elseif ($tab === 'pending') {
            $query->whereIn('status', ['pending', 'accepted'])
                ->whereNotIn('delivery_status', ['delivered', 'failed']);
        }

        $messages = $query->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('Outreach/Index', [
            'messages' => $messages,
            'filters' => [
                'tab' => $tab,
                'search' => $search,
            ],
            'stats' => [
                'total_24h' => $total24h,
                'total_all' => $totalAll,
                'delivered' => $deliveredCount,
                'failed' => $failedCount,
                'pending' => $pendingCount,
                'delivery_rate' => $deliveryRate,
                'units_spent_30d' => $unitsSpent30d,
                'spend_kes_30d' => round($unitsSpent30d / max(0.1, $settings->units_per_kes), 2),
            ],
            'wallet' => $wallet,
            'settings' => $settings,
        ]);
    }

    /**
     * Compose SMS Page.
     * Corresponds to sms create.png mockup.
     */
    public function create(Request $request): Response
    {
        $tenantId = $this->getTenantId($request);

        // Fetch subscribers for the recipient picker
        $subscribers = Customer::where('tenant_id', $tenantId)
            ->select('id', 'name', 'phone', 'account_number', 'connection_type', 'status')
            ->orderBy('name')
            ->get();

        // Fetch routers and plans for segmentation filters
        $routers = Router::where('tenant_id', $tenantId)
            ->select('id', 'name', 'management_ip')
            ->get();

        $plans = Plan::where('tenant_id', $tenantId)
            ->select('id', 'name', 'price', 'access_type')
            ->get();

        $wallet = $this->walletService->getBalance($tenantId);
        $settings = $this->pricingService->getSettings($tenantId);

        return Inertia::render('Outreach/Create', [
            'subscribers' => $subscribers,
            'routers' => $routers,
            'plans' => $plans,
            'wallet' => $wallet,
            'settings' => $settings,
        ]);
    }

    /**
     * SMS settings and API key configuration page.
     */
    public function settings(Request $request)
    {
        $tenantId = $this->getTenantId($request);

        $settings = $this->pricingService->getSettings($tenantId);
        $wallet = $this->walletService->getBalance($tenantId);
        $apiKey = \App\Models\TenantApiKey::where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        if (! $apiKey) {
            $apiKey = \App\Models\TenantApiKey::createOrRotateActive($tenantId, 'AlphaConnect Tenant Key');
        }

        $ledger = $this->walletService->getLedger($tenantId, 15);
        $topups = SmsTopupTransaction::where('tenant_id', $tenantId)->latest('id')->paginate(10);

        return Inertia::render('Outreach/Settings', [
            'settings' => $settings,
            'wallet' => $wallet,
            'apiKey' => $apiKey,
            'hasProviderKey' => ! empty(config('services.talksasa.api_key', env('TALKSASA_API_KEY'))),
            'ledger' => $ledger,
            'topups' => $topups,
        ]);
    }
}
