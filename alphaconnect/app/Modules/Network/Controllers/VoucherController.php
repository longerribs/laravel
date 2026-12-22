<?php

namespace App\Modules\Network\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\ProvisionHotspotVoucher;
use App\Models\HotspotVoucher;
use App\Models\Plan;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Modules\Outreach\Services\SmsSendService;
use App\Services\RouterOs\HotspotVoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VoucherController extends Controller
{
    public function __construct(private readonly HotspotVoucherService $voucherRouter)
    {
    }

    public function index(Request $request): Response
    {
        $tenantId = $this->tenantId($request);
        $status = $request->query('status', 'all');
        $packageId = $request->query('package_id');
        $search = $request->query('search');

        $query = HotspotVoucher::with(['plan', 'router'])
            ->where('tenant_id', $tenantId)
            ->latest();

        if ($status !== 'all') {
            if ($status === 'available') {
                $query->whereIn('status', ['available', 'unused']);
            } else {
                $query->where('status', $status);
            }
        }

        if ($packageId) {
            $query->where('plan_id', $packageId);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('used_by_phone', 'like', "%{$search}%");
            });
        }

        $vouchers = $query->paginate(20)->withQueryString();

        $tenantPackages = Plan::where('tenant_id', $tenantId)
            ->active()
            ->hotspot()
            ->when(! config('hotspot.cumulative_packages_enabled', false), function ($query) {
                $query->where(function ($policyQuery) {
                    $policyQuery->whereNull('time_policy')
                        ->orWhere('time_policy', '!=', 'cumulative');
                });
            })
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'price',
                'access_type',
                'speed_download_mbps',
                'speed_upload_mbps',
                'duration_hours',
                'billing_cycle',
                'data_limit_mb',
            ]);

        $tenantRouters = Router::where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get(['id', 'name', 'management_ip', 'status', 'last_seen_at']);

        $baseCountQuery = HotspotVoucher::where('tenant_id', $tenantId);

        return Inertia::render('Network/Vouchers', [
            'vouchers' => $vouchers,
            'packages' => $tenantPackages,
            'routers' => $tenantRouters,
            'filters' => [
                'status' => $status,
                'package_id' => $packageId ?? '',
                'search' => $search ?? '',
            ],
            'counts' => [
                'total' => (clone $baseCountQuery)->count(),
                'available' => (clone $baseCountQuery)->whereIn('status', ['available', 'unused'])->count(),
                'used' => (clone $baseCountQuery)->where('status', 'used')->count(),
                'expired' => (clone $baseCountQuery)->where('status', 'expired')->count(),
                'disabled' => (clone $baseCountQuery)->whereIn('status', ['disabled', 'errored'])->count(),
            ],
            'statuses' => [
                'available' => 'Available',
                'used' => 'Used',
                'expired' => 'Expired',
                'disabled' => 'Disabled',
            ],
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $tenantId = $this->tenantId($request);

        $data = $request->validate([
            'plan_id' => 'required|exists:plans,id',
            'agent_id' => 'nullable|exists:users,id',
            'router_id' => [
                'nullable',
                Rule::exists('routers', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'sms_phone' => ['nullable', 'string', 'max:30'],
            'send_sms' => ['nullable', 'boolean'],
        ]);

        $sendSms = (bool) ($data['send_sms'] ?? true);
        if ($sendSms && blank($data['sms_phone'] ?? null)) {
            return back()->withErrors(['sms_phone' => 'A phone number is required when voucher SMS is enabled.'])
                ->withInput();
        }

        $package = Plan::where('tenant_id', $tenantId)
            ->active()
            ->hotspot()
            ->findOrFail($data['plan_id']);

        if (! in_array($package->access_type, ['hotspot', 'both'], true)) {
            return back()->with('error', 'Only Hotspot or dual-access packages can generate vouchers.');
        }

        if ($package->isCumulative() && ! config('hotspot.cumulative_packages_enabled', false)) {
            return back()->with('error', 'Cumulative Hotspot packages are not available for voucher sales yet.');
        }

        do {
            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            $code = '';
            for ($position = 0; $position < 5; $position++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (HotspotVoucher::where('code', $code)->exists());

        $voucher = HotspotVoucher::create([
            'tenant_id' => $tenantId,
            'plan_id' => $package->id,
            'agent_id' => $data['agent_id'] ?? null,
            'router_id' => $data['router_id'] ?? null,
            'code' => $code,
            'send_sms' => $sendSms,
            'price' => $package->price,
            'status' => 'available',
            'duration_minutes' => $package->duration_minutes,
            'time_policy' => $package->time_policy ?? 'fixed',
            'cumulative_quota_seconds' => $package->cumulative_quota_seconds,
            'validity_seconds' => $package->validity_seconds,
            'data_limit_mb' => $package->data_limit_mb,
            'shared_users' => $package->shared_users ?? 1,
            'used_by_customer_id' => null,
            'used_by_phone' => $data['sms_phone'] ?? null,
            'issued_at' => now(),
            'expires_at' => now()->addMinutes($package->duration_minutes),
            'provisioning_status' => ($data['router_id'] ?? null) ? 'pending' : 'not_required',
        ]);

        if ($sendSms && ! empty($data['sms_phone'])) {
            $this->dispatchVoucherSms($voucher, $package, $tenantId, $data['sms_phone']);
        }

        if ($voucher->router_id) {
            ProvisionHotspotVoucher::dispatch($voucher->id);
        }

        return back()->with('success', 'Voucher generated successfully.');
    }

    public function redeem(Request $request): RedirectResponse
    {
        $tenantId = $this->tenantId($request);

        $data = $request->validate([
            'code' => 'required|string|max:32',
            'customer_id' => 'nullable|exists:customers,id',
            'phone' => 'nullable|string|max:30',
        ]);

        $voucher = HotspotVoucher::where('tenant_id', $tenantId)
            ->where('code', strtoupper(trim($data['code'])))
            ->first();

        if (! $voucher) {
            return back()->with('error', 'Voucher code not found.');
        }

        if (! in_array($voucher->status, ['available', 'unused'])) {
            return back()->with('error', 'This voucher is no longer available for redemption.');
        }

        if ($voucher->expires_at && now()->greaterThan($voucher->expires_at)) {
            $voucher->update(['status' => 'expired']);
            return back()->with('error', 'This voucher has expired.');
        }

        $voucher->update([
            'status' => 'used',
            'used_by_customer_id' => $data['customer_id'] ?? null,
            'used_by_phone' => $data['phone'] ?? $voucher->used_by_phone,
            'used_at' => now(),
        ]);

        return back()->with('success', 'Voucher redeemed successfully.');
    }

    public function updateStatus(Request $request, HotspotVoucher $voucher): RedirectResponse
    {
        $this->authorizeVoucher($request, $voucher);

        $status = $request->validate([
            'status' => 'required|in:available,unused,used,expired,disabled,errored',
        ]);

        $voucher->update(['status' => $status['status']]);

        return back()->with('success', 'Voucher status updated.');
    }

    public function extend(Request $request, HotspotVoucher $voucher): RedirectResponse
    {
        $this->authorizeVoucher($request, $voucher);
        $data = $request->validate(['hours' => 'required|integer|min:1|max:720']);
        $base = $voucher->expires_at && $voucher->expires_at->isFuture()
            ? $voucher->expires_at
            : now();

        try {
            $this->voucherRouter->extend($voucher, (int) $data['hours']);
            $voucher->update(['expires_at' => $base->copy()->addHours((int) $data['hours'])]);
        } catch (\Throwable $exception) {
            report($exception);
            return back()->with('error', 'Voucher hours were not extended because MikroTik could not be reached.');
        }

        return back()->with('success', "Voucher extended by {$data['hours']} hours.");
    }

    public function destroy(Request $request, HotspotVoucher $voucher): RedirectResponse
    {
        $this->authorizeVoucher($request, $voucher);

        try {
            $this->voucherRouter->remove($voucher);
            $voucher->delete();
        } catch (\Throwable $exception) {
            report($exception);
            return back()->with('error', 'Voucher was not deleted because MikroTik could not be reached.');
        }

        return back()->with('success', 'Voucher deleted from the system and MikroTik.');
    }

    private function authorizeVoucher(Request $request, HotspotVoucher $voucher): void
    {
        abort_unless($voucher->tenant_id === $this->tenantId($request), 404);
    }

    private function tenantId(Request $request): int
    {
        $user = $request->user();
        $tenantId = $user?->current_tenant_id ?? $user?->tenant_id;

        if (!$tenantId && $user) {
            $tenantId = TenantUser::where('user_id', $user->id)
                ->where('status', 'active')
                ->value('tenant_id');
        }

        if (!$tenantId) {
            $tenantId = Tenant::query()->value('id');
        }

        if (!$tenantId) {
            abort(500, 'No tenant found for the authenticated user.');
        }

        return (int) $tenantId;
    }

    private function dispatchVoucherSms(HotspotVoucher $voucher, Plan $package, int $tenantId, string $phone): void
    {
        $expiresAt = $voucher->expires_at ? $voucher->expires_at->format('d M Y H:i') : now()->addMinutes((int) $package->duration_minutes)->format('d M Y H:i');
        $message = sprintf(
            'Your %s voucher code is %s. Expires %s. Use it on the hotspot portal to get online.',
            trim((string) $package->name),
            $voucher->code,
            $expiresAt
        );

        try {
            $result = app(SmsSendService::class)->sendSingle($tenantId, $phone, $message, null, null);

            if (! empty($result['success'])) {
                Log::info("Voucher SMS dispatched for voucher #{$voucher->id}: {$voucher->code} to {$phone}");
                return;
            }

            Log::warning('Voucher SMS send skipped for voucher #' . $voucher->id . ': ' . ($result['message'] ?? 'unknown provider failure'));
        } catch (\Throwable $exception) {
            Log::error('Voucher SMS dispatch failed for voucher #' . $voucher->id . ': ' . $exception->getMessage(), [
                'voucher_code' => $voucher->code,
                'phone' => $phone,
            ]);
        }
    }
}
