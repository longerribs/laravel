<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\HotspotService;
use App\Models\HotspotVoucher;
use App\Models\Invoice;
use App\Models\NetworkService;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PPPoEService;
use App\Models\RadiusIdentity;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Create Default Tenant
        $tenant = Tenant::firstOrCreate(
            ['slug' => 'alphaconnect'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'AlphaConnect ISP',
                'account_number' => 'TEN-001',
                'email' => 'support@alphaconnect.co.ke',
                'phone' => '+254 700 000 000',
                'status' => 'active',
                'timezone' => 'Africa/Nairobi',
                'currency' => 'KES',
            ]
        );

        // 2. Create Default User & Tenant Owner User
        $user = User::firstOrCreate(
            ['email' => 'admin@alphaconnect.co.ke'],
            [
                'name' => 'Alpha Operations',
                'password' => Hash::make('password'),
            ]
        );

        TenantUser::firstOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $user->id],
            ['role' => 'owner', 'status' => 'active']
        );

        // 3. Create Core MikroTik Router
        $router = Router::firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Nairobi Core CCR2004'],
            [
                'hostname' => 'core-router.alphaconnect.co.ke',
                'management_ip' => '192.168.88.1',
                'vendor' => 'mikrotik',
                'platform' => 'routeros',
                'api_port' => 8728,
                'status' => 'online',
                'last_seen_at' => now(),
            ]
        );

        // 4. Create Fine-Tuned Plans
        $plansData = [
            [
                'name' => 'Fiber Starter 15M',
                'access_type' => 'pppoe',
                'speed_download_mbps' => 15,
                'speed_upload_mbps' => 15,
                'mikrotik_rate_limit' => '15M/15M',
                'price' => 2500.00,
                'billing_cycle' => 'monthly',
                'status' => 'active',
            ],
            [
                'name' => 'Fiber Ultra 50M',
                'access_type' => 'pppoe',
                'speed_download_mbps' => 50,
                'speed_upload_mbps' => 50,
                'mikrotik_rate_limit' => '50M/50M',
                'price' => 4500.00,
                'billing_cycle' => 'monthly',
                'status' => 'active',
            ],
            [
                'name' => 'Hotspot 24HR Unlimited',
                'access_type' => 'hotspot',
                'speed_download_mbps' => 10,
                'speed_upload_mbps' => 5,
                'mikrotik_rate_limit' => '10M/5M',
                'price' => 200.00,
                'billing_cycle' => 'daily',
                'duration_hours' => 24,
                'status' => 'active',
                'is_public' => true,
                'is_hotspot_visible' => true,
            ],
            [
                'name' => 'Hotspot Weekly Pass',
                'access_type' => 'hotspot',
                'speed_download_mbps' => 20,
                'speed_upload_mbps' => 10,
                'mikrotik_rate_limit' => '20M/10M',
                'price' => 800.00,
                'billing_cycle' => 'weekly',
                'duration_hours' => 168,
                'status' => 'active',
                'is_public' => true,
                'is_hotspot_visible' => true,
            ],
            [
                'name' => 'Enterprise Fiber 500M',
                'access_type' => 'pppoe',
                'speed_download_mbps' => 500,
                'speed_upload_mbps' => 500,
                'mikrotik_rate_limit' => '500M/500M',
                'price' => 18000.00,
                'billing_cycle' => 'monthly',
                'status' => 'active',
            ],
        ];

        $plans = [];
        foreach ($plansData as $p) {
            $p['tenant_id'] = $tenant->id;
            $plans[] = Plan::firstOrCreate(['tenant_id' => $tenant->id, 'name' => $p['name']], $p);
        }

        // 5. Seed Hotspot Vouchers Pool
        $voucherCodes = ['HST-88219', 'HST-55104', 'HST-33019', 'VCH-99410', 'VCH-12094'];
        foreach ($voucherCodes as $index => $code) {
            $plan = $plans[$index % 2 + 2];
            HotspotVoucher::firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $code],
                [
                    'plan_id' => $plan->id,
                    'router_id' => $router->id,
                    'price' => $plan->price,
                    'duration_minutes' => ($plan->duration_hours ?? 24) * 60,
                    'status' => $index < 3 ? 'used' : 'available',
                    'used_by_phone' => $index < 3 ? '+254 799 112 2' . $index : null,
                    'used_at' => $index < 3 ? now()->subHours($index * 5) : null,
                ]
            );
        }

        // 6. Seed Customers, Subscriptions, Network Services, Invoices & Payments
        $customersData = [
            [
                'account_number' => 'ALP-90412',
                'name' => 'Apex Tech Solutions',
                'email' => 'billing@apextech.co.ke',
                'phone' => '+254 712 345 678',
                'connection_type' => 'pppoe',
                'status' => 'active',
                'plan_index' => 4, // Enterprise Fiber
            ],
            [
                'account_number' => 'HST-88219',
                'name' => 'Campus Hotspot User - Kevin',
                'email' => 'kevin.m@student.uon.ac.ke',
                'phone' => '+254 799 112 233',
                'connection_type' => 'hotspot',
                'status' => 'active',
                'plan_index' => 2, // Hotspot 24HR
            ],
            [
                'account_number' => 'ALP-44182',
                'name' => 'Grace Wanjiku',
                'email' => 'grace.w@gmail.com',
                'phone' => '+254 733 112 233',
                'connection_type' => 'pppoe',
                'status' => 'active',
                'plan_index' => 0, // Fiber Starter
            ],
            [
                'account_number' => 'HST-55104',
                'name' => 'Mall Visitor - Sarah',
                'email' => 'sarah.k@gmail.com',
                'phone' => '+254 705 667 788',
                'connection_type' => 'hotspot',
                'status' => 'active',
                'plan_index' => 3, // Hotspot Weekly
            ],
            [
                'account_number' => 'ALP-10923',
                'name' => 'Kiptoo & Sons Logistics',
                'email' => 'info@kiptoologistics.com',
                'phone' => '+254 701 445 566',
                'connection_type' => 'pppoe',
                'status' => 'suspended',
                'plan_index' => 1, // Fiber Ultra
            ],
            [
                'account_number' => 'HST-33019',
                'name' => 'Cafe Hotspot User - Brian',
                'email' => 'brian.n@yahoo.com',
                'phone' => '+254 718 223 344',
                'connection_type' => 'hotspot',
                'status' => 'pending',
                'plan_index' => 2, // Hotspot 24HR
            ],
        ];

        foreach ($customersData as $c) {
            $planIndex = $c['plan_index'];
            unset($c['plan_index']);

            $c['tenant_id'] = $tenant->id;
            $customer = Customer::firstOrCreate(['tenant_id' => $tenant->id, 'account_number' => $c['account_number']], $c);

            $selectedPlan = $plans[$planIndex];

            // Create Subscription
            $subscription = Subscription::firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'customer_id' => $customer->id,
                    'plan_id' => $selectedPlan->id,
                ],
                [
                    'status' => $customer->status,
                    'auto_renew' => true,
                    'starts_at' => now()->subDays(15),
                    'expires_at' => now()->addDays(15),
                ]
            );

            // Create Network Service abstraction
            $netService = NetworkService::firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'subscription_id' => $subscription->id,
                ],
                [
                    'customer_id' => $customer->id,
                    'router_id' => $router->id,
                    'access_type' => $customer->connection_type === 'hotspot' ? 'hotspot' : 'pppoe',
                    'status' => $customer->status === 'active' ? 'active' : 'suspended',
                    'provision_status' => 'provisioned',
                ]
            );

            // Create technical details & RADIUS bridge
            if ($customer->connection_type === 'pppoe' || $customer->connection_type === 'both') {
                PPPoEService::firstOrCreate(
                    ['network_service_id' => $netService->id],
                    [
                        'tenant_id' => $tenant->id,
                        'username' => strtolower(str_replace(' ', '', $customer->name)) . '@alphaconnect',
                        'password_encrypted' => encrypt('Secret123!'),
                        'service_name' => 'pppoe-fiber',
                        'static_ip' => '10.10.10.' . rand(20, 200),
                        'radius_username' => strtolower(str_replace(' ', '', $customer->name)),
                    ]
                );

                RadiusIdentity::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'username' => strtolower(str_replace(' ', '', $customer->name))],
                    [
                        'customer_id' => $customer->id,
                        'network_service_id' => $netService->id,
                        'radius_group' => $selectedPlan->name,
                        'status' => $customer->status === 'active' ? 'active' : 'disabled',
                    ]
                );
            }

            if ($customer->connection_type === 'hotspot' || $customer->connection_type === 'both') {
                HotspotService::firstOrCreate(
                    ['network_service_id' => $netService->id],
                    [
                        'tenant_id' => $tenant->id,
                        'username' => 'hs_' . strtolower(Str::slug($customer->name)),
                        'voucher_code' => $c['account_number'],
                        'hotspot_profile' => 'hsp_' . Str::slug($selectedPlan->name),
                        'radius_username' => 'hs_' . strtolower(Str::slug($customer->name)),
                        'expires_at' => now()->addDays(7),
                    ]
                );
            }

            // Invoices & Payments
            $invNum = 'INV-2026-' . rand(1000, 9999);
            if ($customer->status === 'active') {
                $inv = Invoice::create([
                    'tenant_id' => $tenant->id,
                    'customer_id' => $customer->id,
                    'subscription_id' => $subscription->id,
                    'invoice_number' => $invNum,
                    'amount' => $selectedPlan->price,
                    'tax_amount' => 0.00,
                    'total_amount' => $selectedPlan->price,
                    'due_date' => now()->subDays(3),
                    'status' => 'paid',
                    'paid_at' => now()->subDays(4),
                ]);

                Payment::create([
                    'tenant_id' => $tenant->id,
                    'invoice_id' => $inv->id,
                    'customer_id' => $customer->id,
                    'amount' => $inv->total_amount,
                    'payment_method' => 'mpesa',
                    'mpesa_receipt_number' => 'R' . strtoupper(Str::random(9)),
                    'phone_number' => $customer->phone,
                    'transaction_ref' => 'MPS-' . strtoupper(Str::random(8)),
                    'status' => 'completed',
                    'paid_at' => now()->subDays(4),
                ]);
            } elseif ($customer->status === 'suspended') {
                Invoice::create([
                    'tenant_id' => $tenant->id,
                    'customer_id' => $customer->id,
                    'subscription_id' => $subscription->id,
                    'invoice_number' => $invNum,
                    'amount' => $selectedPlan->price,
                    'tax_amount' => 0.00,
                    'total_amount' => $selectedPlan->price,
                    'due_date' => now()->subDays(15),
                    'status' => 'overdue',
                ]);
            } else {
                Invoice::create([
                    'tenant_id' => $tenant->id,
                    'customer_id' => $customer->id,
                    'subscription_id' => $subscription->id,
                    'invoice_number' => $invNum,
                    'amount' => $selectedPlan->price,
                    'tax_amount' => 0.00,
                    'total_amount' => $selectedPlan->price,
                    'due_date' => now()->addDays(10),
                    'status' => 'pending',
                ]);
            }
        }

        // Seed tenant-scoped starter defaults without router, RADIUS, or SMS credits.
        $this->call(TenantWorkspaceSeeder::class, false, ['tenantId' => $tenant->id]);
    }
}
