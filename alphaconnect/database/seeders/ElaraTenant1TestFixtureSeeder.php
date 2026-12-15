<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\InsightsTarget;
use App\Models\Invoice;
use App\Models\NetworkService;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PPPoEService;
use App\Models\RadiusIdentity;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ElaraTenant1TestFixtureSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::find(1);
        if (! $tenant) {
            $this->command?->error('Tenant 1 not found. Run DatabaseSeeder first.');

            return;
        }

        // 1. Routers (keep existing router 1 healthy, add router 2 if < 2)
        $router1 = Router::where('tenant_id', 1)->orderBy('id')->first();
        if ($router1) {
            $router1->update([
                'status' => 'online',
                'last_seen_at' => now(),
                'sstp_status' => 'connected',
                'api_status' => 'authenticated',
                'radius_status' => 'active',
                'is_simulated' => false,
            ]);
        } else {
            $router1 = Router::create([
                'tenant_id' => 1,
                'name' => 'Nairobi Core CCR2004',
                'management_ip' => '192.168.88.1',
                'api_port' => 8728,
                'status' => 'online',
                'last_seen_at' => now(),
                'sstp_status' => 'connected',
                'api_status' => 'authenticated',
                'radius_status' => 'active',
                'is_simulated' => false,
            ]);
        }

        if (Router::where('tenant_id', 1)->count() < 2) {
            Router::create([
                'tenant_id' => 1,
                'name' => 'Westlands Edge RB4011',
                'management_ip' => '192.168.88.2',
                'hostname' => 'westlands-edge.alphaconnect.co.ke',
                'api_port' => 8728,
                'status' => 'online',
                'last_seen_at' => now()->subMinutes(2),
                'sstp_status' => 'connected',
                'api_status' => 'authenticated',
                'radius_status' => 'active',
                'is_simulated' => false,
            ]);
        }

        // 2. Plans (use existing tenant 1 plans)
        $pppoePlan = Package::where('tenant_id', 1)->where('access_type', 'pppoe')->first()
            ?? Package::where('tenant_id', 1)->first();
        $hotspotPlan = Package::where('tenant_id', 1)->where('access_type', 'hotspot')->first()
            ?? Package::where('tenant_id', 1)->first();

        // 3. PPPoE Customers + Subscriptions + NetworkServices + PPPoEServices + RadiusIdentities
        $pppoeSpecs = [
            ['username' => 'john_doe', 'name' => 'John Doe', 'phone' => '+254712345001', 'ip' => '10.10.20.11', 'mac' => 'AA:BB:CC:11:22:01', 'expires_days' => 2],
            ['username' => 'alice01', 'name' => 'Alice Wanjiku', 'phone' => '+254712345002', 'ip' => '10.10.20.12', 'mac' => 'AA:BB:CC:11:22:02', 'expires_days' => 22],
            ['username' => 'grace_w', 'name' => 'Grace Wambui', 'phone' => '+254712345003', 'ip' => '10.10.20.13', 'mac' => 'AA:BB:CC:11:22:03', 'expires_days' => 28],
        ];

        $pppoeCustomers = [];
        foreach ($pppoeSpecs as $idx => $spec) {
            $customer = Customer::where('tenant_id', 1)->where('username', $spec['username'])->first();
            if (! $customer) {
                $customer = Customer::forceCreate([
                    'tenant_id' => 1,
                    'account_number' => 'ALP-100'.($idx + 1),
                    'name' => $spec['name'],
                    'phone' => $spec['phone'],
                    'username' => $spec['username'],
                    'connection_type' => 'pppoe',
                    'status' => 'active',
                    'created_at' => now()->subMonths(3 - $idx),
                    'updated_at' => now(),
                ]);
            }
            $pppoeCustomers[] = $customer;

            $sub = Subscription::where('tenant_id', 1)->where('customer_id', $customer->id)->first();
            if (! $sub && $pppoePlan) {
                $sub = Subscription::forceCreate([
                    'tenant_id' => 1,
                    'customer_id' => $customer->id,
                    'plan_id' => $pppoePlan->id,
                    'status' => 'active',
                    'starts_at' => now()->subDays(30),
                    'expires_at' => now()->addDays($spec['expires_days']),
                ]);
            }

            $netService = NetworkService::where('tenant_id', 1)->where('customer_id', $customer->id)->first();
            if (! $netService) {
                $netService = NetworkService::forceCreate([
                    'tenant_id' => 1,
                    'customer_id' => $customer->id,
                    'subscription_id' => $sub?->id,
                    'router_id' => $router1->id,
                    'access_type' => 'pppoe',
                    'status' => 'active',
                    'provision_status' => 'provisioned',
                ]);
            }

            if (! PPPoEService::where('tenant_id', 1)->where('username', $spec['username'])->exists()) {
                PPPoEService::forceCreate([
                    'tenant_id' => 1,
                    'network_service_id' => $netService->id,
                    'username' => $spec['username'],
                    'password_encrypted' => Crypt::encryptString('secret123'),
                    'service_name' => $pppoePlan?->name ?? 'Fiber Starter 15M',
                    'static_ip' => $spec['ip'],
                    'mac_address' => $spec['mac'],
                    'radius_username' => $spec['username'],
                ]);
            }

            if (! RadiusIdentity::where('tenant_id', 1)->where('username', $spec['username'])->exists()) {
                RadiusIdentity::forceCreate([
                    'tenant_id' => 1,
                    'customer_id' => $customer->id,
                    'network_service_id' => $netService->id,
                    'username' => $spec['username'],
                    'radius_group' => 'pppoe_default',
                    'status' => 'active',
                ]);
            }
        }

        // 4. Hotspot Customers + HotspotAccesses (expiring within 3 days)
        $site = HotspotSite::where('tenant_id', 1)->where('status', 'active')->first();
        $hsSpecs = [
            ['username' => 'kevin_hs', 'name' => 'Kevin Ochieng', 'phone' => '+254722100678', 'hours' => 18],
            ['username' => 'sarah_hs', 'name' => 'Sarah Muthoni', 'phone' => '+254722100679', 'hours' => 36],
            ['username' => 'brian_hs', 'name' => 'Brian Kiprop', 'phone' => '+254722100680', 'hours' => 60],
        ];

        $hsCustomers = [];
        foreach ($hsSpecs as $idx => $spec) {
            $customer = Customer::where('tenant_id', 1)->where('username', $spec['username'])->first();
            if (! $customer) {
                $customer = Customer::forceCreate([
                    'tenant_id' => 1,
                    'account_number' => 'HST-200'.($idx + 1),
                    'name' => $spec['name'],
                    'phone' => $spec['phone'],
                    'username' => $spec['username'],
                    'connection_type' => 'hotspot',
                    'status' => 'active',
                    'created_at' => now()->subMonths(2),
                    'updated_at' => now(),
                ]);
            }
            $hsCustomers[] = $customer;

            if ($site && HotspotAccess::where('tenant_id', 1)->where('customer_id', $customer->id)->count() === 0) {
                HotspotAccess::forceCreate([
                    'tenant_id' => 1,
                    'customer_id' => $customer->id,
                    'site_id' => $site->id,
                    'router_id' => $router1->id,
                    'plan_id' => $hotspotPlan?->id,
                    'username' => $spec['username'],
                    'msisdn' => $spec['phone'],
                    'status' => 'active',
                    'expires_at' => now()->addHours($spec['hours']),
                ]);
            }
        }

        // 5. Invoices + Payments (only if tenant 1 has 0 payments)
        if (Payment::where('tenant_id', 1)->count() === 0) {
            $methods = ['mpesa', 'cash', 'bank_transfer'];
            $amounts = [2500, 4500, 2500, 4500, 1500];
            $dates = [
                '2026-12-02 10:00:00', '2026-12-05 11:30:00', '2026-12-08 14:15:00',
                '2026-12-10 09:45:00', '2026-12-12 16:20:00', '2026-12-13 13:10:00',
                '2026-11-05 10:00:00', '2026-11-15 12:00:00', '2026-11-25 15:00:00',
                '2026-10-06 10:00:00', '2026-10-18 14:00:00', '2026-10-28 16:00:00',
                '2026-09-10 10:00:00', '2026-09-20 11:00:00', '2026-09-28 17:00:00',
            ];

            foreach ($dates as $i => $paidAt) {
                $cust = $pppoeCustomers[$i % count($pppoeCustomers)];
                $amount = $amounts[$i % count($amounts)];
                $subscription = Subscription::where('tenant_id', 1)
                    ->where('customer_id', $cust->id)
                    ->where('status', 'active')
                    ->latest('id')
                    ->first();
                $invoice = Invoice::forceCreate([
                    'tenant_id' => 1,
                    'customer_id' => $cust->id,
                    'subscription_id' => $subscription?->id,
                    'invoice_number' => 'INV-SEED-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                    'amount' => $amount,
                    'tax_amount' => 0,
                    'total_amount' => $amount,
                    'status' => 'paid',
                    'due_date' => substr($paidAt, 0, 10),
                    'paid_at' => $paidAt,
                    'created_at' => $paidAt,
                    'updated_at' => $paidAt,
                ]);
                Payment::forceCreate([
                    'tenant_id' => 1,
                    'customer_id' => $cust->id,
                    'invoice_id' => $invoice->id,
                    'amount' => $amount,
                    'payment_method' => $methods[$i % count($methods)],
                    'transaction_ref' => 'ELARA-SEED-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                    'mpesa_receipt_number' => $methods[$i % count($methods)] === 'mpesa'
                        ? 'ELM'.str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT)
                        : null,
                    'status' => 'completed',
                    'paid_at' => $paidAt,
                    'created_at' => $paidAt,
                    'updated_at' => $paidAt,
                ]);
            }
        }

        // 6. trans_actions_ke (only if 0 rows for tenant 1)
        if (DB::table('trans_actions_ke')->where('tenant_id', 1)->count() === 0) {
            $txDates = [
                '2026-12-03 09:00:00', '2026-12-07 15:00:00', '2026-12-11 18:00:00', '2026-12-13 11:00:00',
                '2026-10-12 10:00:00', '2026-10-22 14:00:00',
                '2026-09-14 12:00:00', '2026-08-20 16:00:00',
            ];
            foreach ($txDates as $i => $txTime) {
                $cust = $hsCustomers[$i % count($hsCustomers)];
                DB::table('trans_actions_ke')->insert([
                    'tenant_id' => 1,
                    'customer_id' => $cust->id,
                    'plan_id' => $hotspotPlan?->id,
                    'router_id' => $router1->id,
                    'trans_id' => 'SEEDTX'.str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT),
                    'mpesa_receipt_number' => 'MPESA'.str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT),
                    'trans_amount' => ($i % 2 === 0) ? 200 : 800,
                    'trans_time' => $txTime,
                    'status' => 'completed',
                    'created_at' => $txTime,
                    'updated_at' => $txTime,
                ]);
            }
        }

        // 7. tenant_insights_targets for 2026-12
        if (! InsightsTarget::where('tenant_id', 1)->where('year', 2026)->where('month', 12)->exists()) {
            InsightsTarget::forceCreate([
                'tenant_id' => 1,
                'year' => 2026,
                'month' => 12,
                'target_revenue' => 150000,
                'target_subscribers' => 250,
            ]);
        }

        // 8. radius_db: radcheck, radusergroup, radacct
        $radius = DB::connection('radius');
        $nasIp = $router1->management_ip ?: $router1->ip_address ?: '192.168.88.1';

        foreach ($pppoeSpecs as $idx => $spec) {
            $u = $spec['username'];
            $radius->table('radcheck')->updateOrInsert(
                ['username' => $u, 'attribute' => 'Cleartext-Password'],
                ['op' => ':=', 'value' => 'secret123']
            );
            $radius->table('radusergroup')->updateOrInsert(
                ['username' => $u, 'groupname' => 'pppoe_default'],
                ['priority' => 1]
            );

            // Active session
            $activeId = 'SEED-ACT-'.strtoupper($u);
            if (! $radius->table('radacct')->where('acctuniqueid', $activeId)->exists()) {
                $radius->table('radacct')->insert([
                    'acctsessionid' => 'SES-ACT-'.($idx + 1),
                    'acctuniqueid' => $activeId,
                    'username' => $u,
                    'nasipaddress' => $nasIp,
                    'acctstarttime' => now()->subHours(4 + $idx),
                    'acctstoptime' => null,
                    'acctsessiontime' => (4 + $idx) * 3600,
                    'acctinputoctets' => 300 * 1024 * 1024,
                    'acctoutputoctets' => (4 + $idx) * 1024 * 1024 * 1024,
                    'framedipaddress' => $spec['ip'],
                    'callingstationid' => $spec['mac'],
                ]);
            }

            // 10 historical sessions per user across Oct-Dec 2026
            for ($d = 1; $d <= 10; $d++) {
                $histId = 'SEED-HIST-'.strtoupper($u).'-'.$d;
                if (! $radius->table('radacct')->where('acctuniqueid', $histId)->exists()) {
                    $start = now()->subDays($d * 5)->setTime(8, 0);
                    $radius->table('radacct')->insert([
                        'acctsessionid' => 'SES-H-'.($idx + 1).'-'.$d,
                        'acctuniqueid' => $histId,
                        'username' => $u,
                        'nasipaddress' => $nasIp,
                        'acctstarttime' => $start,
                        'acctstoptime' => $start->copy()->addHours(6),
                        'acctsessiontime' => 6 * 3600,
                        'acctinputoctets' => 150 * 1024 * 1024,
                        'acctoutputoctets' => 1500 * 1024 * 1024,
                        'framedipaddress' => $spec['ip'],
                        'callingstationid' => $spec['mac'],
                    ]);
                }
            }
        }

        $this->command?->info('Seeded Tenant 1 operational data in alphaconnect and radius_db.');
    }
}

