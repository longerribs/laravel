<?php

namespace App\Modules\Network\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class PackageController extends Controller
{
    /**
     * Resolve the current authenticated user's tenant_id.
     * Users don't have a direct tenant_id column; membership is via tenant_users.
     */
    protected function resolveTenantId(): int
    {
        $user = Auth::user();
        abort_unless($user, 401);

        $tenantId = (int) ($user->tenant_id ?? 0);
        abort_if($tenantId < 1, 403, 'No active tenant membership is available for this account.');

        return $tenantId;
    }

    protected function scopePackageToTenant(Plan $package): Plan
    {
        return Plan::query()
            ->where('tenant_id', $this->resolveTenantId())
            ->whereKey($package->getKey())
            ->firstOrFail();
    }

    protected function validateCumulativePackage(array $attributes): void
    {
        Validator::make($attributes, [
            'access_type' => 'required|in:hotspot',
            'shared_users' => 'required|integer|in:1',
            'cumulative_quota_seconds' => 'required|integer|min:60',
            'validity_seconds' => 'required|integer|min:60|max:86400',
        ])->validate();
    }

    public function index(Request $request): Response
    {
        $tenantId = $this->resolveTenantId();
        $accessType = $request->query('access_type', 'all');
        $status = $request->query('status', 'all');
        $search = $request->query('search');

        $query = Plan::query()->where('tenant_id', $tenantId)->latest();

        if ($accessType !== 'all') {
            if ($accessType === 'hotspot') {
                $query->whereIn('access_type', ['hotspot', 'both']);
            } elseif ($accessType === 'tv') {
                $query->where('access_type', 'tv');
            } else {
                $query->where('access_type', $accessType);
            }
        }

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('mikrotik_rate_limit', 'like', "%{$search}%");
            });
        }

        $packages = $query->paginate(20)->withQueryString();

        // Enrich packages with deterministic 30-day auto-tags and monthly sold metrics
        $metricService = app(\App\Services\Packages\PackageMetricService::class);
        $enrichedData = $metricService->enrichPackages($packages->items(), $tenantId);
        $packages->setCollection($enrichedData);

        return Inertia::render('Network/Packages', [
            'packages' => $packages,
            'filters' => [
                'access_type' => $accessType,
                'status' => $status,
                'search' => $search ?? '',
            ],
            'counts' => [
                'total' => Plan::where('tenant_id', $tenantId)->count(),
                'hotspot' => Plan::where('tenant_id', $tenantId)->whereIn('access_type', ['hotspot', 'both'])->count(),
                'tv' => Plan::where('tenant_id', $tenantId)->where('access_type', 'tv')->count(),
                'pppoe' => Plan::where('tenant_id', $tenantId)->where('access_type', 'pppoe')->count(),
                'active' => Plan::where('tenant_id', $tenantId)->where('status', 'active')->count(),
                'inactive' => Plan::where('tenant_id', $tenantId)->where('status', 'inactive')->count(),
            ],
            'accessTypes' => [
                'hotspot' => 'Hotspot',
                'tv' => 'TV',
                'pppoe' => 'PPPoE',
                'both' => 'Both (Legacy)',
            ],
            'billingCycles' => [
                'hourly' => 'Hourly',
                'daily' => 'Daily',
                'weekly' => 'Weekly',
                'monthly' => 'Monthly',
                'custom' => 'Custom',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Sanitize empty strings to null
        $input = $request->all();
        if (isset($input['data_limit_mb']) && $input['data_limit_mb'] === '') {
            $input['data_limit_mb'] = null;
        }
        if (isset($input['duration_hours']) && $input['duration_hours'] === '') {
            $input['duration_hours'] = null;
        }
        if (isset($input['mikrotik_rate_limit']) && trim($input['mikrotik_rate_limit']) === '') {
            $input['mikrotik_rate_limit'] = null;
        }
        $request->merge($input);

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'access_type' => 'required|in:pppoe,hotspot,both,tv',
            'shared_users' => 'nullable|integer|min:1|max:100',
            'speed_download_mbps' => 'required|integer|min:1',
            'speed_upload_mbps' => 'required|integer|min:1',
            'mikrotik_rate_limit' => 'nullable|string|max:50',
            'pppoe_password' => 'nullable|string|min:6|max:100',
            'data_limit_mb' => 'nullable|integer|min:0',
            'price' => 'required|numeric|min:0',
            'billing_cycle' => 'required|in:hourly,daily,weekly,monthly,custom',
            'time_policy' => 'sometimes|in:fixed,cumulative',
            'cumulative_quota_seconds' => 'nullable|integer|min:60|required_if:time_policy,cumulative',
            'validity_seconds' => 'nullable|integer|min:60|max:86400|required_if:time_policy,cumulative',
            'duration_hours' => 'nullable|integer|min:1',
            'status' => 'required|in:active,inactive',
            'is_public' => 'boolean',
            'is_featured' => 'boolean',
            'is_hotspot_visible' => 'boolean',
        ]);

        $data['shared_users'] = (int) ($data['shared_users'] ?? 1);
        $data['time_policy'] = $data['time_policy'] ?? 'fixed';

        if ($data['time_policy'] === 'cumulative') {
            $this->validateCumulativePackage($data);
        }

        $pppoePassword = $data['pppoe_password'] ?? null;
        unset($data['pppoe_password']);
        $data['tenant_id'] = $this->resolveTenantId();

        if ($pppoePassword !== null && $pppoePassword !== '') {
            $data['pppoe_password_encrypted'] = encrypt($pppoePassword);
        }

        // Auto-compute duration hours if empty
        if (empty($data['duration_hours'])) {
            $cycleDefaults = [
                'hourly' => 1,
                'daily' => 24,
                'weekly' => 168,
                'monthly' => 720,
            ];
            $data['duration_hours'] = $cycleDefaults[$data['billing_cycle']] ?? 720;
        }

        // Auto-compute rate limit if empty
        if (empty($data['mikrotik_rate_limit'])) {
            $data['mikrotik_rate_limit'] = "{$data['speed_upload_mbps']}M/{$data['speed_download_mbps']}M";
        }

        $plan = Plan::create($data);

        // Auto-attach to all active hotspot themes if hotspot package
        if (in_array($plan->access_type, ['hotspot', 'both'])) {
            $themes = \App\Models\HotspotTheme::all();
            if ($themes->isNotEmpty()) {
                $plan->hotspotThemes()->syncWithoutDetaching($themes->pluck('id')->toArray());
            }
        }

        return back()->with([
            'success' => "Package '{$plan->name}' created successfully.",
            'created_plan' => $plan,
        ]);
    }

    public function update(Request $request, Plan $package): RedirectResponse
    {
        $package = $this->scopePackageToTenant($package);

        $input = $request->all();
        if (isset($input['data_limit_mb']) && $input['data_limit_mb'] === '') {
            $input['data_limit_mb'] = null;
        }
        if (isset($input['duration_hours']) && $input['duration_hours'] === '') {
            $input['duration_hours'] = null;
        }
        if (isset($input['mikrotik_rate_limit']) && trim($input['mikrotik_rate_limit']) === '') {
            $input['mikrotik_rate_limit'] = null;
        }
        $request->merge($input);

        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'access_type' => 'sometimes|in:pppoe,hotspot,both,tv',
            'shared_users' => 'nullable|integer|min:1|max:100',
            'speed_download_mbps' => 'sometimes|integer|min:1',
            'speed_upload_mbps' => 'sometimes|integer|min:1',
            'mikrotik_rate_limit' => 'nullable|string|max:50',
            'pppoe_password' => 'nullable|string|min:6|max:100',
            'data_limit_mb' => 'nullable|integer|min:0',
            'price' => 'sometimes|numeric|min:0',
            'billing_cycle' => 'sometimes|in:hourly,daily,weekly,monthly,custom',
            'time_policy' => 'sometimes|in:fixed,cumulative',
            'cumulative_quota_seconds' => 'nullable|integer|min:60|required_if:time_policy,cumulative',
            'validity_seconds' => 'nullable|integer|min:60|max:86400|required_if:time_policy,cumulative',
            'duration_hours' => 'nullable|integer|min:1',
            'status' => 'sometimes|in:active,inactive',
            'is_public' => 'boolean',
            'is_featured' => 'boolean',
            'is_hotspot_visible' => 'boolean',
        ]);

        if (isset($data['shared_users'])) {
            $data['shared_users'] = (int) $data['shared_users'];
        }

        $effective = array_merge(
            $package->only(['access_type', 'time_policy', 'shared_users', 'cumulative_quota_seconds', 'validity_seconds']),
            $data
        );
        if (($effective['time_policy'] ?? 'fixed') === 'cumulative') {
            $this->validateCumulativePackage($effective);
        }

        $pppoePassword = $data['pppoe_password'] ?? null;
        unset($data['pppoe_password']);

        if (empty($data['mikrotik_rate_limit']) && isset($data['speed_upload_mbps']) && isset($data['speed_download_mbps'])) {
            $data['mikrotik_rate_limit'] = "{$data['speed_upload_mbps']}M/{$data['speed_download_mbps']}M";
        }

        if ($pppoePassword !== null && $pppoePassword !== '') {
            $data['pppoe_password_encrypted'] = encrypt($pppoePassword);
        }

        $package->update($data);
        app(\App\Services\Packages\PackageMetricService::class)->clearCache($package->tenant_id);

        return back()->with('success', "Package '{$package->name}' updated successfully.");
    }

    public function destroy(Plan $package): RedirectResponse
    {
        $package = $this->scopePackageToTenant($package);

        if ($package->subscriptions()->exists() || $package->vouchers()->exists() || $package->tvDevices()->exists()) {
            return back()->with('error', 'This package is in use and cannot be deleted. Hide or retire it instead.');
        }

        $tenantId = $package->tenant_id;
        $package->delete();
        app(\App\Services\Packages\PackageMetricService::class)->clearCache($tenantId);

        return back()->with('success', 'Package deleted successfully.');
    }

    public function duplicate(Plan $package): RedirectResponse
    {
        $package = $this->scopePackageToTenant($package);

        $clone = $package->replicate();
        $clone->name = $package->name . ' Copy';
        $clone->status = 'inactive';
        $clone->save();

        return back()->with('success', 'Package duplicated successfully.');
    }

    public function toggleVisibility(Plan $package): RedirectResponse
    {
        $package = $this->scopePackageToTenant($package);

        $package->update(['is_hotspot_visible' => ! $package->is_hotspot_visible]);
        app(\App\Services\Packages\PackageMetricService::class)->clearCache($package->tenant_id);

        return back()->with('success', 'Hotspot visibility updated.');
    }
}
