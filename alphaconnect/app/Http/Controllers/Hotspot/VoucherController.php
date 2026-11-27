<?php

namespace App\Http\Controllers\Hotspot;

use App\Http\Controllers\Controller;
use App\Models\HotspotSite;
use App\Services\Hotspot\VoucherRedemptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    protected VoucherRedemptionService $voucherService;

    public function __construct(VoucherRedemptionService $voucherService)
    {
        $this->voucherService = $voucherService;
    }

    /**
     * Public endpoint to redeem a voucher code from captive portal.
     */
    public function redeem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'voucher_code' => 'required|string|max:50',
            'phone' => 'nullable|string|max:20',
            'site_code' => 'nullable|string',
        ]);

        $siteCode = $validated['site_code'] ?? session('hotspot_context.site_code');
        $site = $siteCode ? HotspotSite::where('site_code', $siteCode)->first() : null;

        $result = $this->voucherService->redeem($validated['voucher_code'], $validated['phone'] ?? null, $site);

        if ($result['success']) {
            if (! empty($result['access_id'])) {
                $request->session()->put('hotspot_access_id', $result['access_id']);
            }

            return response()->json($result, 200);
        }

        return response()->json($result, 422);
    }
}
