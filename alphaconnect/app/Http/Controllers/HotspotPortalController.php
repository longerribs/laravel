<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\TransActionKe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class HotspotPortalController extends Controller
{
    protected function resolveSiteFromRequest(Request $request): HotspotSite
    {
        $siteId = $request->query('site_id');

        if (! $siteId) {
            abort(400, 'site_id query parameter is required.');
        }

        $site = HotspotSite::query()->where('site_code', $siteId)->first();

        if (! $site && is_numeric($siteId)) {
            $site = HotspotSite::query()->find($siteId);
        }

        if (! $site) {
            abort(404, 'Portal site not found.');
        }

        return $site;
    }

    public function config(Request $request)
    {
        $site = $this->resolveSiteFromRequest($request);
        $key = 'portal-config:'.$site->site_code.':'.($site->updated_at?->timestamp ?? 0);
        $payload = Cache::remember($key, 60, fn () => $site->resolvePortalConfig());

        return response()->json($payload);
    }

    public function stream(Request $request)
    {
        $site = $this->resolveSiteFromRequest($request);

        return response()->stream(function () use ($site) {
            $last = null;

            while (true) {
                $payload = $site->fresh()->resolvePortalConfig();

                if ($payload !== $last) {
                    echo "event: config\n";
                    echo 'data: '.json_encode($payload)."\n\n";
                    flush();
                    $last = $payload;
                }

                usleep(15000000);

                if (connection_aborted()) {
                    break;
                }
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function login(Request $request)
    {
        $site = $this->resolveSiteFromRequest($request);

        if (($site->portal_mode ?? 'live') === 'static') {
            $path = '/hotspot/'.($site->site_code ?: 'site_'.$site->id).'/login.html';

            return redirect($path);
        }

        $config = $site->resolvePortalConfig();

        return response()->view('hotspot.portal.dynamic', [
            'config' => $config,
            'site' => $site,
            'query' => $request->query(),
        ]);
    }

    public function initiate(Request $request)
    {
        $request->validate([
            'msisdn' => 'required|string|max:20',
            'site_code' => 'nullable|string',
            'plan_id' => 'nullable|integer|exists:plans,id',
        ]);

        $site = $this->resolveSiteFromRequest($request);

        $msisdn = $request->input('msisdn');

        $tenantId = $site->tenant_id ?? 1;

        // find or create customer by phone
        $customer = Customer::firstOrCreate([
            'tenant_id' => $tenantId,
            'phone' => $msisdn,
        ], [
            'account_number' => 'HST-'.strtoupper(substr(md5($msisdn), 0, 6)),
            'username' => Customer::generateSimpleUsername(null, $msisdn, $tenantId),
            'name' => 'Portal User '.substr($msisdn, -4),
            'email' => null,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        if (! $customer->username) {
            $customer->username = Customer::generateSimpleUsername($customer->name, $msisdn, $tenantId);
            $customer->save();
        }

        // create pending transaction
        $trans = TransActionKe::create([
            'tenant_id' => $tenantId,
            'customer_id' => $customer->id,
            'transaction_type' => 'portal_init',
            'trans_id' => uniqid('tx_', true),
            'mpesa_receipt_number' => null,
            'trans_time' => now(),
            'trans_amount' => 0.00,
            'msisdn' => $msisdn,
            'status' => 'pending',
        ]);

        // create hotspot access pending record
        $access = HotspotAccess::create([
            'tenant_id' => $tenantId,
            'customer_id' => $customer->id,
            'site_id' => $site->id,
            'plan_id' => $request->input('plan_id'),
            'transaction_id' => $trans->id,
            'username' => $customer->username ?: $customer->account_number,
            'msisdn' => $msisdn,
            'access_type' => 'mpesa',
            'status' => 'pending',
        ]);

        return redirect()->back()->with('success', 'Transaction created; proceed to payment.');
    }
}
