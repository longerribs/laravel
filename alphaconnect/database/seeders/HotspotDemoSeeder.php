<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\TransActionKe;
use App\Models\HotspotAccess;
use Carbon\Carbon;

class HotspotDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tenantId = \DB::table('tenants')->value('id') ?? 1;

        // Ensure there are several demo plans suitable for hotspot
        $existing = Plan::where('tenant_id', $tenantId)->whereIn('access_type', ['hotspot','both'])->count();
        if ($existing === 0) {
            $demoPlans = [
                ['name' => 'Demo Hotspot 30min', 'price' => 5.00, 'duration_hours' => 0.5, 'mikrotik_rate_limit' => '512k/256k'],
                ['name' => 'Demo Hotspot 1hr', 'price' => 10.00, 'duration_hours' => 1, 'mikrotik_rate_limit' => '1M/512k'],
                ['name' => 'Demo Hotspot 3hr', 'price' => 20.00, 'duration_hours' => 3, 'mikrotik_rate_limit' => '2M/1M'],
            ];

            foreach ($demoPlans as $p) {
                Plan::create([
                    'tenant_id' => $tenantId,
                    'name' => $p['name'],
                    'access_type' => 'hotspot',
                    'price' => $p['price'],
                    'duration_hours' => $p['duration_hours'],
                    'mikrotik_rate_limit' => $p['mikrotik_rate_limit'],
                    'is_public' => true,
                    'is_hotspot_visible' => true,
                    'status' => 'active',
                ]);
            }
        }

        // pick a plan to associate with the demo access
        $plan = Plan::where('tenant_id', $tenantId)->whereIn('access_type', ['hotspot','both'])->first();

        // Create demo customer
        $customer = Customer::create([
            'tenant_id' => $tenantId,
            'account_number' => 'DEMO' . strtoupper(Str::random(6)),
            'name' => 'Demo Customer',
            'email' => 'demo@example.test',
            'phone' => '254700000000',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        // Create completed transaction
        $tx = TransActionKe::create([
            'tenant_id' => $tenantId,
            'customer_id' => $customer->id,
            'transaction_type' => 'mpesa_stk',
            'trans_id' => 'TX-' . strtoupper(Str::random(10)),
            'mpesa_receipt_number' => 'RCPT-' . strtoupper(Str::random(8)),
            'trans_time' => Carbon::now(),
            'trans_amount' => $plan->price,
            'business_short_code' => '123456',
            'bill_ref_number' => 'HOTSPOT',
            'msisdn' => $customer->phone,
            'first_name' => 'Demo',
            'last_name' => 'Customer',
            'status' => 'completed',
        ]);

        // Create hotspot access entitlement
        $starts = Carbon::now();
        $expires = (clone $starts)->addHours($plan->duration_hours ?? 1);

        $access = HotspotAccess::create([
            'tenant_id' => $tenantId,
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'transaction_id' => $tx->id,
            'username' => 'demouser' . $customer->id,
            'msisdn' => $customer->phone,
            'access_type' => 'mpesa',
            'status' => 'active',
            'starts_at' => $starts,
            'expires_at' => $expires,
        ]);

        // Ensure radius identity exists (application-level mapping)
        \DB::table('radius_identities')->updateOrInsert([
            'tenant_id' => $tenantId,
            'username' => $access->username,
        ], [
            'customer_id' => $customer->id,
            'network_service_id' => \DB::table('network_services')->value('id') ?? 1,
            'radius_group' => 'plan_' . $plan->id,
            'status' => 'active',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        // Sync to FreeRADIUS tables using model helper if FreeRADIUS tables exist
        if (\Schema::connection('radius')->hasTable('radcheck')) {
            $result = $access->syncToFreeRadius();
            $this->command->info('Hotspot demo created: customer_id=' . $customer->id . ' username=' . $result['username']);
        } else {
            $this->command->warn('FreeRADIUS SQL tables not present in radius connection; skipped radcheck/radreply sync.');
            $this->command->info('Hotspot demo created: customer_id=' . $customer->id . ' username=' . $access->username);
        }
    }
}
