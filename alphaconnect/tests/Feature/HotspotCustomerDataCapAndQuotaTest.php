<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\Hotspot\CumulativeAccountingReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HotspotCustomerDataCapAndQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_connected_time_quota_and_50mb_data_cap_exhaustion(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Data Cap Tenant',
            'slug' => 'data-cap-' . uniqid(),
            'status' => 'active',
        ]);

        $plan = Plan::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test Cumulative 1Hr 50MB',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 5,
            'speed_upload_mbps' => 5,
            'data_limit_mb' => 50,
            'price' => 50,
            'billing_cycle' => 'custom',
            'time_policy' => 'cumulative',
            'duration_hours' => 1,
            'cumulative_quota_seconds' => 3600,
            'validity_seconds' => 86400,
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test Cumulative Subscriber',
            'phone' => '254700000001',
            'username' => 'test_cum_sub_' . uniqid(),
            'account_number' => 'ACC-CUM-' . uniqid(),
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'username' => 'temp_cum_cap',
            'msisdn' => $customer->phone,
            'access_type' => 'mpesa',
            'time_policy' => 'cumulative',
            'quota_seconds' => 3600,
            'used_seconds' => 0,
            'validity_seconds' => 86400,
            'valid_until' => now()->addHours(24),
            'expires_at' => now()->addHours(24),
            'data_limit_mb' => 50,
            'shared_users' => 1,
            'status' => 'active',
        ]);
        $access->username = 'hotspot_access_' . $access->id;
        $access->save();

        $reconciler = app(CumulativeAccountingReconciler::class);

        // 0. Initial session (600s)
        $reconciler->reconcile($access, [
            'nas_identity' => 'nas-demo-1',
            'acctuniqueid' => 'sess-demo-cap-1',
            'username' => $access->username,
            'session_seconds' => 600,
            'input_octets' => 1048576,
            'output_octets' => 2097152,
        ]);

        // 1. Connected-time quota (+300s from 600s -> 900s)
        $rTime = $reconciler->reconcile($access, [
            'nas_identity' => 'nas-demo-1',
            'acctuniqueid' => 'sess-demo-cap-1',
            'username' => $access->username,
            'session_seconds' => 900,
            'input_octets' => 1048576,
            'output_octets' => 2097152,
        ]);

        $this->assertTrue($rTime['reconciled']);
        $this->assertSame(300, $rTime['delta_seconds']);
        $this->assertSame(2700, $rTime['remaining_seconds']);
        $this->assertFalse($rTime['expired']);
        $this->assertNull($rTime['terminal_reason']);

        // 2. Data cap (50 MB = 52,428,800 bytes -> 53,000,000 bytes)
        $rCap = $reconciler->reconcile($access, [
            'nas_identity' => 'nas-demo-1',
            'acctuniqueid' => 'sess-demo-cap-1',
            'username' => $access->username,
            'session_seconds' => 960,
            'input_octets' => 26500000,
            'output_octets' => 26500000,
            'is_stopped' => true,
        ]);

        $this->assertTrue($rCap['reconciled']);
        $this->assertSame(60, $rCap['delta_seconds']);
        $this->assertSame(2640, $rCap['remaining_seconds']);
        $this->assertTrue($rCap['expired']);
        $this->assertSame('data_cap_exhausted', $rCap['terminal_reason']);

        $access->refresh();
        $this->assertSame('expired', $access->status);
        $this->assertSame('data_cap_exhausted', $access->terminal_reason);
    }
}
