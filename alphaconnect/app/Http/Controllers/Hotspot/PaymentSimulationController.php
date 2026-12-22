<?php

namespace App\Http\Controllers\Hotspot;

use App\Http\Controllers\Controller;
use App\Models\HotspotSite;
use App\Models\Plan;
use App\Services\Hotspot\PaymentSimulationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PaymentSimulationController extends Controller
{
    public function __construct(private readonly PaymentSimulationService $simulation)
    {
    }

    public function index(Request $request)
    {
        $sites = HotspotSite::where('status', 'active')->orderBy('name')->get();
        $siteIds = $sites->pluck('tenant_id');
        $plans = Plan::whereIn('tenant_id', $siteIds)
            ->where('status', 'active')
            ->where(function ($query) {
                $query->where('is_hotspot_visible', true)->orWhereIn('access_type', ['hotspot', 'both']);
            })
            ->orderBy('price')
            ->get([
                'id', 'tenant_id', 'name', 'price', 'duration_hours', 'data_limit_mb',
                'billing_cycle', 'access_type', 'time_policy', 'cumulative_quota_seconds',
                'validity_seconds', 'shared_users',
            ]);

        return Inertia::render('Hotspot/PaymentSimulation', [
            'sites' => $sites->map(fn (HotspotSite $site) => [
                'id' => $site->id,
                'site_code' => $site->site_code,
                'name' => $site->name,
                'tenant_id' => $site->tenant_id,
                'hotspot_server_name' => $site->hotspot_server_name,
            ])->values(),
            'plans' => $plans->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'tenant_id' => $plan->tenant_id,
                'name' => $plan->name,
                'price' => (float) $plan->price,
                'duration_hours' => (int) ($plan->duration_hours ?? 0),
                'data_limit_mb' => $plan->data_limit_mb ? (int) $plan->data_limit_mb : null,
                'billing_cycle' => $plan->billing_cycle,
                'access_type' => $plan->access_type,
                'time_policy' => $plan->time_policy ?? 'fixed',
                'cumulative_quota_seconds' => $plan->cumulative_quota_seconds,
                'validity_seconds' => $plan->validity_seconds,
                'shared_users' => (int) ($plan->shared_users ?: 1),
            ])->values(),
            'state' => $this->simulation->state($request),
        ]);
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'site_code' => ['required', 'string'],
            'plan_id' => ['required', 'integer'],
            'msisdn' => ['required', 'string', 'min:9', 'max:15'],
            'outcome' => ['required', 'in:success,fastpath_deferred,provider_failure,amount_mismatch,queue_failure,radius_failure'],
        ]);
        $site = HotspotSite::where('site_code', $data['site_code'])->where('status', 'active')->firstOrFail();
        $plan = Plan::where('id', $data['plan_id'])->where('tenant_id', $site->tenant_id)->where('status', 'active')->firstOrFail();

        return response()->json($this->simulation->start($request, $site, $plan, $data['msisdn'], $data['outcome']));
    }

    public function advance(Request $request): JsonResponse
    {
        return response()->json($this->simulation->advance($request));
    }

    public function forceActivate(Request $request): JsonResponse
    {
        return response()->json($this->simulation->forceActivate($request));
    }

    public function state(Request $request): JsonResponse
    {
        return response()->json(['state' => $this->simulation->state($request)]);
    }

    public function reset(Request $request): JsonResponse
    {
        $this->simulation->reset($request);

        return response()->json(['ok' => true]);
    }
}