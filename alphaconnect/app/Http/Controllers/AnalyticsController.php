<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\Analytics\CustomerActivityService;
use App\Services\Analytics\CustomerChurnService;
use App\Services\Analytics\CustomerGrowthService;
use App\Services\Analytics\CustomerRetentionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function __construct(
        protected CustomerRetentionService $retentionService,
        protected CustomerGrowthService $growthService,
        protected CustomerChurnService $churnService,
        protected CustomerActivityService $activityService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $tenant = $this->resolveTenant($request);

        if (!$tenant) {
            abort(404, 'No active tenant account configured for analytics.');
        }

        $service = in_array(strtolower($request->query('service')), ['pppoe', 'hotspot']) 
            ? strtolower($request->query('service')) 
            : 'hotspot';

        $period = in_array(strtolower($request->query('period')), ['daily', 'weekly', 'monthly', 'year'])
            ? strtolower($request->query('period'))
            : 'monthly';

        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $retentionData = $this->retentionService->getRetentionData(
            $tenant,
            $service,
            $period,
            $startDate,
            $endDate
        );

        $growthData = $this->growthService->getGrowthData(
            $tenant,
            $service,
            $period,
            $startDate,
            $endDate
        );

        $churnData = $this->churnService->getChurnData(
            $tenant,
            $service,
            $period,
            $startDate,
            $endDate
        );

        $activityData = $this->activityService->getActivityData(
            $tenant,
            $service,
            $period,
            $startDate,
            $endDate
        );

        $smsSetting = \App\Models\SmsSetting::firstOrCreate(['tenant_id' => $tenant->id]);
        $settingsData = (array) ($smsSetting->settings ?? []);
        $lifecycleConfig = [
            'pppoe_grace_days' => (int) ($settingsData['pppoe_grace_days'] ?? 7),
            'pppoe_churn_days' => (int) ($settingsData['pppoe_churn_days'] ?? 90),
        ];

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success'         => true,
                'retentionData'   => $retentionData,
                'growthData'      => $growthData,
                'churnData'       => $churnData,
                'activityData'    => $activityData,
                'lifecycleConfig' => $lifecycleConfig,
                'filters'         => [
                    'service'    => $service,
                    'period'     => $period,
                    'start_date' => $startDate,
                    'end_date'   => $endDate,
                ],
                'tenant'          => [
                    'id'       => $tenant->id,
                    'name'     => $tenant->name,
                    'timezone' => $tenant->timezone,
                    'currency' => $tenant->currency,
                ],
            ]);
        }

        return Inertia::render('Analytics/Index', [
            'retentionData'   => $retentionData,
            'growthData'      => $growthData,
            'churnData'       => $churnData,
            'activityData'    => $activityData,
            'lifecycleConfig' => $lifecycleConfig,
            'filters'         => [
                'service'    => $service,
                'period'     => $period,
                'start_date' => $startDate,
                'end_date'   => $endDate,
            ],
            'tenantInfo'      => [
                'id'       => $tenant->id,
                'name'     => $tenant->name,
                'timezone' => $tenant->timezone,
                'currency' => $tenant->currency,
            ],
        ]);
    }

    /**
     * Resolve the active tenant context for the authenticated user.
     */
    protected function resolveTenant(Request $request): ?Tenant
    {
        $user = $request->user();
        $tenantId = $user?->current_tenant_id ?? $user?->tenant_id;

        if ($tenantId) {
            $tenant = Tenant::find($tenantId);
            if ($tenant) {
                return $tenant;
            }
        }

        if ($user) {
            $tenantUser = \App\Models\TenantUser::where('user_id', $user->id)->first();
            if ($tenantUser?->tenant_id) {
                $tenant = Tenant::find($tenantUser->tenant_id);
                if ($tenant) {
                    return $tenant;
                }
            }
        }

        return Tenant::first();
    }
}
