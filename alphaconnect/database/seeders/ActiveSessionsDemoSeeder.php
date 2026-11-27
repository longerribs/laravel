<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\HotspotVoucher;
use App\Models\NetworkService;
use App\Models\Plan;
use App\Models\Payment;
use App\Models\PPPoEService;
use App\Models\RadiusIdentity;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TransActionKe;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ActiveSessionsDemoSeeder
 *
 * Seeds verified test subscribers, active & historical FreeRADIUS radacct sessions,
 * and distinct Hotspot voucher entitlement records (both connected and offline)
 * for testing unified active session visibility.
 *
 * Usage: php artisan db:seed --class=ActiveSessionsDemoSeeder
 */
class ActiveSessionsDemoSeeder extends Seeder
{
    const RADIUS_DB = 'radius';

    public function run(): void
    {
        $tenant = Tenant::first() ?: Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'AlphaConnect Demo ISP',
            'slug' => 'alphaconnect-demo',
            'status' => 'active',
        ]);

        $router = Router::where('tenant_id', $tenant->id)->first() ?: Router::create([
            'tenant_id' => $tenant->id,
            'name' => 'Nairobi Core CCR2004',
            'management_ip' => '192.168.88.1',
            'vendor' => 'mikrotik',
            'platform' => 'routeros',
            'api_port' => 8728,
            'api_username' => 'admin',
            'secret_key' => 'secret123',
            'status' => 'online',
            'last_seen_at' => now(),
        ]);

        $pppoePlan = Plan::where('tenant_id', $tenant->id)->where('access_type', 'pppoe')->first() ?: Plan::create([
            'tenant_id' => $tenant->id,
            'name' => 'Fiber Home 20M',
            'access_type' => 'pppoe',
            'speed_download_mbps' => 20,
            'speed_upload_mbps' => 20,
            'price' => 2500.00,
            'billing_cycle' => 'monthly',
            'status' => 'active',
        ]);

        $hotspotPlan = Plan::where('tenant_id', $tenant->id)->where('access_type', 'hotspot')->first() ?: Plan::create([
            'tenant_id' => $tenant->id,
            'name' => 'Unlimited Day Pass',
            'access_type' => 'hotspot',
            'price' => 50.00,
            'duration_hours' => 24,
            'status' => 'active',
            'is_public' => true,
        ]);

        $hotspotExpressPlan = Plan::firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => '3-Hour Express Pass'],
            [
                'access_type' => 'hotspot',
                'price' => 20.00,
                'duration_hours' => 3,
                'status' => 'active',
                'is_public' => true,
            ]
        );

        $hotspotWeeklyPlan = Plan::firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => '7-Day Weekly Pass'],
            [
                'access_type' => 'hotspot',
                'price' => 250.00,
                'duration_hours' => 168,
                'status' => 'active',
                'is_public' => true,
            ]
        );

        $site = HotspotSite::where('tenant_id', $tenant->id)->first() ?: HotspotSite::create([
            'tenant_id' => $tenant->id,
            'router_id' => $router->id,
            'site_code' => 'DEMO_SITE_01',
            'name' => 'Nairobi CBD Cafe Hotspot',
            'nas_identifier' => 'cbd-hotspot-01',
            'status' => 'active',
        ]);

        // 1. Demo PPPoE Subscribers in FreeRADIUS radacct
        $pppoeDemoUsers = [
            [
                'account_number' => 'PPP-DEMO-001',
                'name' => 'Alice Wanjiku',
                'username' => 'alice.wanjiku@alphaconnect',
                'ip' => '10.10.20.11',
                'mac' => 'AA:BB:CC:11:22:01',
                'upload_bytes' => 142 * 1024 * 1024,
                'download_bytes' => 1840 * 1024 * 1024,
                'hours_ago' => 3,
                'is_active' => true,
            ],
            [
                'account_number' => 'PPP-DEMO-002',
                'name' => 'James Mutua',
                'username' => 'james.mutua@alphaconnect',
                'ip' => '10.10.20.12',
                'mac' => 'AA:BB:CC:11:22:02',
                'upload_bytes' => 850 * 1024 * 1024,
                'download_bytes' => 14500 * 1024 * 1024,
                'hours_ago' => 28,
                'is_active' => true,
            ],
            [
                'account_number' => 'PPP-DEMO-003',
                'name' => 'Grace Njeri',
                'username' => 'grace.njeri@alphaconnect',
                'ip' => '10.10.20.13',
                'mac' => 'AA:BB:CC:11:22:03',
                'upload_bytes' => 20 * 1024 * 1024,
                'download_bytes' => 110 * 1024 * 1024,
                'hours_ago' => 5,
                'is_active' => false, // Offline (historical only)
            ],
        ];

        foreach ($pppoeDemoUsers as $u) {
            $customer = Customer::firstOrCreate(
                ['tenant_id' => $tenant->id, 'account_number' => $u['account_number']],
                [
                    'name' => $u['name'],
                    'phone' => '+254 712 '.rand(100000, 999999),
                    'status' => 'active',
                    'connection_type' => 'pppoe',
                ]
            );

            $subscription = Subscription::firstOrCreate(
                ['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'plan_id' => $pppoePlan->id],
                [
                    'status' => 'active',
                    'starts_at' => now()->subDays(15),
                    'expires_at' => now()->addDays(15),
                ]
            );

            $netService = NetworkService::firstOrCreate(
                ['tenant_id' => $tenant->id, 'subscription_id' => $subscription->id],
                [
                    'customer_id' => $customer->id,
                    'router_id' => $router->id,
                    'access_type' => 'pppoe',
                    'status' => 'active',
                    'provision_status' => 'provisioned',
                ]
            );

            PPPoEService::firstOrCreate(
                ['network_service_id' => $netService->id],
                [
                    'tenant_id' => $tenant->id,
                    'username' => $u['username'],
                    'password_encrypted' => Crypt::encryptString('Secret2026!'),
                    'static_ip' => $u['ip'],
                    'mac_address' => $u['mac'],
                    'radius_username' => $u['username'],
                ]
            );

            RadiusIdentity::firstOrCreate(
                ['tenant_id' => $tenant->id, 'username' => $u['username']],
                [
                    'customer_id' => $customer->id,
                    'network_service_id' => $netService->id,
                    'radius_group' => 'pppoe_default',
                    'status' => 'active',
                ]
            );

            // FreeRADIUS radcheck
            DB::connection(self::RADIUS_DB)->table('radcheck')->updateOrInsert(
                ['username' => $u['username'], 'attribute' => 'Cleartext-Password'],
                ['op' => ':=', 'value' => 'Secret2026!']
            );

            // Seed payment history for PPPoE customer Lifetime Spend (LTV)
            $paymentCount = match ($u['account_number']) {
                'PPP-DEMO-001' => 3, // Alice Wanjiku: 3 months = KES 7,500 LTV
                'PPP-DEMO-002' => 6, // James Mutua: 6 months = KES 15,000 LTV
                default => 1,        // Grace Njeri: 1 month = KES 2,500 LTV
            };

            for ($p = 1; $p <= $paymentCount; $p++) {
                Payment::firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'customer_id' => $customer->id,
                        'transaction_ref' => 'PAY-PPP-'.$customer->id.'-0'.$p,
                    ],
                    [
                        'amount' => 2500.00,
                        'payment_method' => 'mpesa',
                        'mpesa_receipt_number' => 'PPP'.strtoupper(Str::random(7)),
                        'phone_number' => $customer->phone,
                        'status' => 'completed',
                        'paid_at' => now()->subMonths($paymentCount - $p),
                    ]
                );
            }

            // FreeRADIUS radacct active session
            if ($u['is_active']) {
                $acctUniqueId = 'DEMO-ACT-'.strtoupper(substr(md5($u['username']), 0, 16));
                $startTime = now()->subHours($u['hours_ago']);

                DB::connection(self::RADIUS_DB)->table('radacct')->updateOrInsert(
                    ['acctuniqueid' => $acctUniqueId],
                    [
                        'acctsessionid' => strtolower(Str::random(8)),
                        'username' => $u['username'],
                        'realm' => '',
                        'nasipaddress' => '192.168.88.1',
                        'nasportid' => 'pppoe-'.rand(1, 50),
                        'nasporttype' => 'Virtual',
                        'acctstarttime' => $startTime,
                        'acctstoptime' => null, // NULL = live session
                        'acctsessiontime' => abs((int) now()->diffInSeconds($startTime)),
                        'acctauthentic' => 'RADIUS',
                        'acctinputoctets' => $u['upload_bytes'],
                        'acctoutputoctets' => $u['download_bytes'],
                        'calledstationid' => 'pppoe-server',
                        'callingstationid' => $u['mac'],
                        'servicetype' => 'Framed-User',
                        'framedprotocol' => 'PPP',
                        'framedipaddress' => $u['ip'],
                    ]
                );
            }
        }

        // 2. Demo Voucher Entitlements in HotspotAccess
        // Voucher 1: Active Entitlement (Unlimited Day Pass, device offline)
        $voucherOffline1 = HotspotVoucher::firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'DEMO-OFFLINE-01'],
            [
                'plan_id' => $hotspotPlan->id,
                'router_id' => $router->id,
                'status' => 'used',
                'price' => 50.00,
            ]
        );

        $accessVoucher1 = HotspotAccess::firstOrCreate(
            ['tenant_id' => $tenant->id, 'voucher_id' => $voucherOffline1->id],
            [
                'router_id' => $router->id,
                'site_id' => $site->id,
                'plan_id' => $hotspotPlan->id,
                'username' => 'DEMO-OFFLINE-01',
                'access_type' => 'voucher',
                'status' => 'active',
                'starts_at' => now()->subHours(2),
                'expires_at' => now()->addHours(22),
            ]
        );

        // Voucher 2: Active Entitlement (3-Hour Express Pass, freshly redeemed)
        $voucherOffline2 = HotspotVoucher::firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'DEMO-OFFLINE-02'],
            [
                'plan_id' => $hotspotExpressPlan->id,
                'router_id' => $router->id,
                'status' => 'used',
                'price' => 20.00,
            ]
        );

        $accessVoucher2 = HotspotAccess::firstOrCreate(
            ['tenant_id' => $tenant->id, 'voucher_id' => $voucherOffline2->id],
            [
                'router_id' => $router->id,
                'site_id' => $site->id,
                'plan_id' => $hotspotExpressPlan->id,
                'username' => 'DEMO-OFFLINE-02',
                'access_type' => 'voucher',
                'status' => 'active',
                'starts_at' => now()->subMinutes(15),
                'expires_at' => now()->addMinutes(165),
            ]
        );

        // Voucher 3: Active Entitlement claimed by customer with phone number (7-Day Weekly Pass)
        $voucherCustomer = Customer::firstOrCreate(
            ['tenant_id' => $tenant->id, 'phone' => '+254712000111'],
            [
                'account_number' => 'HS-VOUCH-003',
                'name' => 'Mercy Atieno',
                'status' => 'active',
                'connection_type' => 'hotspot',
            ]
        );

        $voucherClaimed = HotspotVoucher::firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'DEMO-VOUCH-CLAIMED'],
            [
                'plan_id' => $hotspotWeeklyPlan->id,
                'router_id' => $router->id,
                'status' => 'used',
                'price' => 250.00,
            ]
        );

        $accessVoucher3 = HotspotAccess::firstOrCreate(
            ['tenant_id' => $tenant->id, 'voucher_id' => $voucherClaimed->id],
            [
                'customer_id' => $voucherCustomer->id,
                'router_id' => $router->id,
                'site_id' => $site->id,
                'plan_id' => $hotspotWeeklyPlan->id,
                'username' => 'DEMO-VOUCH-CLAIMED',
                'msisdn' => '254712000111',
                'access_type' => 'voucher',
                'status' => 'active',
                'starts_at' => now()->subDay(),
                'expires_at' => now()->addDays(6),
            ]
        );

        // Seed Subscription & Payment for Voucher Customer LTV (KES 250)
        Subscription::firstOrCreate(
            ['tenant_id' => $tenant->id, 'customer_id' => $voucherCustomer->id, 'plan_id' => $hotspotWeeklyPlan->id],
            [
                'status' => 'active',
                'starts_at' => now()->subDay(),
                'expires_at' => now()->addDays(6),
            ]
        );

        Payment::firstOrCreate(
            ['tenant_id' => $tenant->id, 'customer_id' => $voucherCustomer->id, 'transaction_ref' => 'VOUCH-PAY-003'],
            [
                'amount' => 250.00,
                'payment_method' => 'cash',
                'status' => 'completed',
                'paid_at' => now()->subDay(),
            ]
        );

        // Voucher 4: Historical Expired Voucher (verifies expired entries are excluded from active list)
        $voucherExpired = HotspotVoucher::firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'DEMO-VOUCH-EXPIRED'],
            [
                'plan_id' => $hotspotPlan->id,
                'router_id' => $router->id,
                'status' => 'used',
                'price' => 50.00,
            ]
        );

        HotspotAccess::firstOrCreate(
            ['tenant_id' => $tenant->id, 'voucher_id' => $voucherExpired->id],
            [
                'router_id' => $router->id,
                'site_id' => $site->id,
                'plan_id' => $hotspotPlan->id,
                'username' => 'DEMO-VOUCH-EXPIRED',
                'access_type' => 'voucher',
                'status' => 'expired',
                'starts_at' => now()->subDays(3),
                'expires_at' => now()->subDays(2),
            ]
        );

        // 3. Demo M-Pesa Hotspot Users (with linked transactions and customers)
        // M-Pesa User 1: Brian Kiprop - Unlimited Day Pass (KES 50)
        $mpesaCustomer1 = Customer::firstOrCreate(
            ['tenant_id' => $tenant->id, 'phone' => '+254799887766'],
            [
                'account_number' => 'HS-MPESA-001',
                'name' => 'Brian Kiprop',
                'status' => 'active',
                'connection_type' => 'hotspot',
            ]
        );

        Subscription::firstOrCreate(
            ['tenant_id' => $tenant->id, 'customer_id' => $mpesaCustomer1->id, 'plan_id' => $hotspotPlan->id],
            [
                'status' => 'active',
                'starts_at' => now()->subMinutes(25),
                'expires_at' => now()->addHours(23)->addMinutes(35),
            ]
        );

        $tx1 = TransActionKe::firstOrCreate(
            ['tenant_id' => $tenant->id, 'mpesa_receipt_number' => 'QKD89X1234'],
            [
                'customer_id' => $mpesaCustomer1->id,
                'plan_id' => $hotspotPlan->id,
                'site_id' => $site->id,
                'router_id' => $router->id,
                'transaction_type' => 'CustomerPayBillOnline',
                'trans_id' => 'QKD89X1234',
                'trans_amount' => 50.00,
                'trans_time' => now()->subMinutes(25),
                'business_short_code' => '522522',
                'bill_ref_number' => $site->site_code,
                'msisdn' => '254799887766',
                'first_name' => 'Brian',
                'last_name' => 'Kiprop',
                'status' => 'completed',
            ]
        );

        $accessMpesa1 = HotspotAccess::firstOrCreate(
            ['tenant_id' => $tenant->id, 'username' => 'hs_demo_mpesa_01'],
            [
                'customer_id' => $mpesaCustomer1->id,
                'transaction_id' => $tx1->id,
                'router_id' => $router->id,
                'site_id' => $site->id,
                'plan_id' => $hotspotPlan->id,
                'msisdn' => '254799887766',
                'access_type' => 'mpesa',
                'status' => 'active',
                'starts_at' => now()->subMinutes(25),
                'expires_at' => now()->addHours(23)->addMinutes(35),
            ]
        );

        // Seed 5 payments for Brian Kiprop = KES 250 LTV
        for ($k = 1; $k <= 5; $k++) {
            $receipt = $k === 5 ? 'QKD89X1234' : 'QKD89X100'.$k;
            $txObj = $k === 5 ? $tx1 : TransActionKe::firstOrCreate(
                ['tenant_id' => $tenant->id, 'mpesa_receipt_number' => $receipt],
                [
                    'customer_id' => $mpesaCustomer1->id,
                    'plan_id' => $hotspotPlan->id,
                    'site_id' => $site->id,
                    'router_id' => $router->id,
                    'transaction_type' => 'CustomerPayBillOnline',
                    'trans_id' => $receipt,
                    'trans_amount' => 50.00,
                    'trans_time' => now()->subDays(6 - $k),
                    'business_short_code' => '522522',
                    'bill_ref_number' => $site->site_code,
                    'msisdn' => '254799887766',
                    'first_name' => 'Brian',
                    'last_name' => 'Kiprop',
                    'status' => 'completed',
                ]
            );

            Payment::firstOrCreate(
                ['tenant_id' => $tenant->id, 'customer_id' => $mpesaCustomer1->id, 'transaction_ref' => 'PAY-MPESA-01-'.$k],
                [
                    'transaction_id' => $txObj->id,
                    'amount' => 50.00,
                    'payment_method' => 'mpesa',
                    'mpesa_receipt_number' => $receipt,
                    'phone_number' => '254799887766',
                    'status' => 'completed',
                    'paid_at' => now()->subDays(6 - $k),
                ]
            );
        }

        // M-Pesa User 2: Kelvin Ochieng - 3-Hour Express Pass (KES 20, using phone as username)
        $mpesaCustomer2 = Customer::firstOrCreate(
            ['tenant_id' => $tenant->id, 'phone' => '+254711223344'],
            [
                'account_number' => 'HS-MPESA-002',
                'name' => 'Kelvin Ochieng',
                'status' => 'active',
                'connection_type' => 'hotspot',
            ]
        );

        Subscription::firstOrCreate(
            ['tenant_id' => $tenant->id, 'customer_id' => $mpesaCustomer2->id, 'plan_id' => $hotspotExpressPlan->id],
            [
                'status' => 'active',
                'starts_at' => now()->subMinutes(40),
                'expires_at' => now()->addHours(2)->addMinutes(20),
            ]
        );

        $tx2 = TransActionKe::firstOrCreate(
            ['tenant_id' => $tenant->id, 'mpesa_receipt_number' => 'RJH44Y5678'],
            [
                'customer_id' => $mpesaCustomer2->id,
                'plan_id' => $hotspotExpressPlan->id,
                'site_id' => $site->id,
                'router_id' => $router->id,
                'transaction_type' => 'CustomerPayBillOnline',
                'trans_id' => 'RJH44Y5678',
                'trans_amount' => 20.00,
                'trans_time' => now()->subMinutes(40),
                'business_short_code' => '522522',
                'bill_ref_number' => $site->site_code,
                'msisdn' => '254711223344',
                'first_name' => 'Kelvin',
                'last_name' => 'Ochieng',
                'status' => 'completed',
            ]
        );

        $accessMpesa2 = HotspotAccess::firstOrCreate(
            ['tenant_id' => $tenant->id, 'username' => '254711223344'],
            [
                'customer_id' => $mpesaCustomer2->id,
                'transaction_id' => $tx2->id,
                'router_id' => $router->id,
                'site_id' => $site->id,
                'plan_id' => $hotspotExpressPlan->id,
                'msisdn' => '254711223344',
                'access_type' => 'mpesa',
                'status' => 'active',
                'starts_at' => now()->subMinutes(40),
                'expires_at' => now()->addHours(2)->addMinutes(20),
            ]
        );

        // Seed 4 payments for Kelvin Ochieng = KES 80 LTV
        for ($m = 1; $m <= 4; $m++) {
            $receipt = $m === 4 ? 'RJH44Y5678' : 'RJH44Y500'.$m;
            $txObj = $m === 4 ? $tx2 : TransActionKe::firstOrCreate(
                ['tenant_id' => $tenant->id, 'mpesa_receipt_number' => $receipt],
                [
                    'customer_id' => $mpesaCustomer2->id,
                    'plan_id' => $hotspotExpressPlan->id,
                    'site_id' => $site->id,
                    'router_id' => $router->id,
                    'transaction_type' => 'CustomerPayBillOnline',
                    'trans_id' => $receipt,
                    'trans_amount' => 20.00,
                    'trans_time' => now()->subDays(5 - $m),
                    'business_short_code' => '522522',
                    'bill_ref_number' => $site->site_code,
                    'msisdn' => '254711223344',
                    'first_name' => 'Kelvin',
                    'last_name' => 'Ochieng',
                    'status' => 'completed',
                ]
            );

            Payment::firstOrCreate(
                ['tenant_id' => $tenant->id, 'customer_id' => $mpesaCustomer2->id, 'transaction_ref' => 'PAY-MPESA-02-'.$m],
                [
                    'transaction_id' => $txObj->id,
                    'amount' => 20.00,
                    'payment_method' => 'mpesa',
                    'mpesa_receipt_number' => $receipt,
                    'phone_number' => '254711223344',
                    'status' => 'completed',
                    'paid_at' => now()->subDays(5 - $m),
                ]
            );
        }

        // M-Pesa User 3: Faith Jepkemoi - 7-Day Weekly Pass (KES 250)
        $mpesaCustomer3 = Customer::firstOrCreate(
            ['tenant_id' => $tenant->id, 'phone' => '+254733445566'],
            [
                'account_number' => 'HS-MPESA-003',
                'name' => 'Faith Jepkemoi',
                'status' => 'active',
                'connection_type' => 'hotspot',
            ]
        );

        Subscription::firstOrCreate(
            ['tenant_id' => $tenant->id, 'customer_id' => $mpesaCustomer3->id, 'plan_id' => $hotspotWeeklyPlan->id],
            [
                'status' => 'active',
                'starts_at' => now()->subHours(8),
                'expires_at' => now()->addDays(6)->addHours(16),
            ]
        );

        $tx3 = TransActionKe::firstOrCreate(
            ['tenant_id' => $tenant->id, 'mpesa_receipt_number' => 'PLM99Z7890'],
            [
                'customer_id' => $mpesaCustomer3->id,
                'plan_id' => $hotspotWeeklyPlan->id,
                'site_id' => $site->id,
                'router_id' => $router->id,
                'transaction_type' => 'CustomerPayBillOnline',
                'trans_id' => 'PLM99Z7890',
                'trans_amount' => 250.00,
                'trans_time' => now()->subHours(8),
                'business_short_code' => '522522',
                'bill_ref_number' => $site->site_code,
                'msisdn' => '254733445566',
                'first_name' => 'Faith',
                'last_name' => 'Jepkemoi',
                'status' => 'completed',
            ]
        );

        $accessMpesa3 = HotspotAccess::firstOrCreate(
            ['tenant_id' => $tenant->id, 'username' => 'hs_demo_mpesa_03'],
            [
                'customer_id' => $mpesaCustomer3->id,
                'transaction_id' => $tx3->id,
                'router_id' => $router->id,
                'site_id' => $site->id,
                'plan_id' => $hotspotWeeklyPlan->id,
                'msisdn' => '254733445566',
                'access_type' => 'mpesa',
                'status' => 'active',
                'starts_at' => now()->subHours(8),
                'expires_at' => now()->addDays(6)->addHours(16),
            ]
        );

        // Seed 2 weekly payments for Faith Jepkemoi = KES 500 LTV
        Payment::firstOrCreate(
            ['tenant_id' => $tenant->id, 'customer_id' => $mpesaCustomer3->id, 'transaction_ref' => 'PAY-MPESA-03-1'],
            [
                'amount' => 250.00,
                'payment_method' => 'mpesa',
                'mpesa_receipt_number' => 'PLM99Z7001',
                'phone_number' => '254733445566',
                'status' => 'completed',
                'paid_at' => now()->subDays(8),
            ]
        );

        Payment::firstOrCreate(
            ['tenant_id' => $tenant->id, 'customer_id' => $mpesaCustomer3->id, 'transaction_ref' => 'PAY-MPESA-03-2'],
            [
                'transaction_id' => $tx3->id,
                'amount' => 250.00,
                'payment_method' => 'mpesa',
                'mpesa_receipt_number' => 'PLM99Z7890',
                'phone_number' => '254733445566',
                'status' => 'completed',
                'paid_at' => now()->subHours(8),
            ]
        );

        // M-Pesa User 4: Expired STK access (should be excluded from active sessions)
        $txExpired = TransActionKe::firstOrCreate(
            ['tenant_id' => $tenant->id, 'mpesa_receipt_number' => 'OLD12A3456'],
            [
                'plan_id' => $hotspotPlan->id,
                'site_id' => $site->id,
                'router_id' => $router->id,
                'transaction_type' => 'CustomerPayBillOnline',
                'trans_id' => 'OLD12A3456',
                'trans_amount' => 50.00,
                'trans_time' => now()->subDays(2),
                'business_short_code' => '522522',
                'bill_ref_number' => $site->site_code,
                'msisdn' => '254788990011',
                'first_name' => 'Daniel',
                'last_name' => 'Mutiso',
                'status' => 'completed',
            ]
        );

        HotspotAccess::firstOrCreate(
            ['tenant_id' => $tenant->id, 'username' => 'hs_demo_mpesa_expired'],
            [
                'transaction_id' => $txExpired->id,
                'router_id' => $router->id,
                'site_id' => $site->id,
                'plan_id' => $hotspotPlan->id,
                'msisdn' => '254788990011',
                'access_type' => 'mpesa',
                'status' => 'expired',
                'starts_at' => now()->subDays(2),
                'expires_at' => now()->subDay(),
            ]
        );

        // 4. Synchronize FreeRADIUS radcheck for Hotspot users (if FreeRADIUS database is available)
        try {
            $radius = DB::connection(self::RADIUS_DB);
            $hotspotRadiusUsers = [
                ['username' => 'DEMO-OFFLINE-01', 'password' => 'pass1234'],
                ['username' => 'DEMO-OFFLINE-02', 'password' => 'pass1234'],
                ['username' => 'DEMO-VOUCH-CLAIMED', 'password' => 'pass1234'],
                ['username' => 'hs_demo_mpesa_01', 'password' => 'mpesaPass1'],
                ['username' => '254711223344', 'password' => 'mpesaPass2'],
                ['username' => 'hs_demo_mpesa_03', 'password' => 'mpesaPass3'],
            ];

            foreach ($hotspotRadiusUsers as $hu) {
                $radius->table('radcheck')->updateOrInsert(
                    ['username' => $hu['username'], 'attribute' => 'Cleartext-Password'],
                    ['op' => ':=', 'value' => $hu['password']]
                );
            }
        } catch (\Throwable $e) {
            // FreeRADIUS database connection may not be active in non-radius environments
        }
    }
}
