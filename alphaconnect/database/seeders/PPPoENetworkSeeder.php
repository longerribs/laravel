<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\NetworkService;
use App\Models\PPPoEService;
use App\Models\RadiusIdentity;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

/**
 * PPPoENetworkSeeder
 *
 * Idempotent seeder for PPPoE test data in both alphaconnect and radius databases.
 *
 * Creates:
 * 1. PPPoE test customers and services in alphaconnect
 * 2. RADIUS credentials: radcheck (Cleartext-Password), radusergroup
 * 3. radius_identities bridge records
 * 4. Active radacct sessions (acctstoptime IS NULL) — for active sessions dashboard
 * 5. Completed historical radacct sessions — for per-user usage analytics/charts
 *
 * NOTE: Hotspot live sessions cannot be seeded here (they live on the MikroTik router).
 * Only PPPoE active RADIUS accounting sessions are seeded.
 *
 * Usage: php artisan db:seed --class=PPPoENetworkSeeder
 */
class PPPoENetworkSeeder extends Seeder
{
    // RADIUS database connection name (from config/database.php)
    const RADIUS_DB = 'radius';

    public function run(): void
    {
        $this->command->info('PPPoENetworkSeeder: Starting...');

        // Resolve tenant and router
        $tenant = Tenant::where('slug', 'alphaconnect')->first() ?? Tenant::firstOrFail();
        $router = Router::where('tenant_id', $tenant->id)->first();
        $plan   = Plan::where('tenant_id', $tenant->id)->where('access_type', 'pppoe')->first();

        if (!$plan) {
            $this->command->warn('No PPPoE plan found. Run DatabaseSeeder first.');
            return;
        }

        // Test subscriber dataset — idempotent (uses firstOrCreate)
        $subscribers = [
            [
                'account_number' => 'PPP-TEST-001',
                'name'           => 'Alice Wanjiku',
                'email'          => 'alice.w@test.alphaconnect.co.ke',
                'phone'          => '+254 712 000 001',
                'pppoe_username' => 'alice.wanjiku@alphaconnect',
                'pppoe_password' => 'AlicePass2026!',
                'static_ip'      => '10.10.20.11',
                'mac_address'    => 'AA:BB:CC:11:22:01',
                'is_online'      => true,
            ],
            [
                'account_number' => 'PPP-TEST-002',
                'name'           => 'James Mutua',
                'email'          => 'james.m@test.alphaconnect.co.ke',
                'phone'          => '+254 712 000 002',
                'pppoe_username' => 'james.mutua@alphaconnect',
                'pppoe_password' => 'JamesPass2026!',
                'static_ip'      => '10.10.20.12',
                'mac_address'    => 'AA:BB:CC:11:22:02',
                'is_online'      => true,
            ],
            [
                'account_number' => 'PPP-TEST-003',
                'name'           => 'Grace Njeri',
                'email'          => 'grace.n@test.alphaconnect.co.ke',
                'phone'          => '+254 712 000 003',
                'pppoe_username' => 'grace.njeri@alphaconnect',
                'pppoe_password' => 'GracePass2026!',
                'static_ip'      => '10.10.20.13',
                'mac_address'    => 'AA:BB:CC:11:22:03',
                'is_online'      => false, // Offline — only historical sessions
            ],
        ];

        foreach ($subscribers as $sub) {
            $this->seedSubscriber($tenant, $router, $plan, $sub);
        }

        $this->command->info('PPPoENetworkSeeder: Completed successfully.');
    }

    /**
     * Seed one complete PPPoE subscriber with credentials and sessions.
     */
    private function seedSubscriber(Tenant $tenant, Router $router, Plan $plan, array $data): void
    {
        // 1. Create Customer
        $customer = Customer::firstOrCreate(
            ['tenant_id' => $tenant->id, 'account_number' => $data['account_number']],
            [
                'name'            => $data['name'],
                'email'           => $data['email'],
                'phone'           => $data['phone'],
                'connection_type' => 'pppoe',
                'status'          => $data['is_online'] ? 'active' : 'suspended',
            ]
        );

        // 2. Create Subscription
        $subscription = Subscription::firstOrCreate(
            ['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'plan_id' => $plan->id],
            [
                'status'    => $data['is_online'] ? 'active' : 'suspended',
                'starts_at' => now()->subDays(30),
                'expires_at'=> now()->addDays(30),
            ]
        );

        // 3. Create NetworkService
        $netService = NetworkService::firstOrCreate(
            ['tenant_id' => $tenant->id, 'subscription_id' => $subscription->id],
            [
                'customer_id'      => $customer->id,
                'router_id'        => $router?->id,
                'access_type'      => 'pppoe',
                'status'           => $data['is_online'] ? 'active' : 'suspended',
                'provision_status' => 'provisioned',
            ]
        );

        // 4. Create PPPoEService (stores encrypted password)
        $pppoeService = PPPoEService::firstOrCreate(
            ['network_service_id' => $netService->id],
            [
                'tenant_id'        => $tenant->id,
                'username'         => $data['pppoe_username'],
                'password_encrypted'=> encrypt($data['pppoe_password']),
                'service_name'     => 'pppoe-fiber-test',
                'static_ip'        => $data['static_ip'],
                'mac_address'      => $data['mac_address'],
                'radius_username'  => $data['pppoe_username'],
            ]
        );

        // 5. Create RadiusIdentity bridge
        RadiusIdentity::firstOrCreate(
            ['tenant_id' => $tenant->id, 'username' => $data['pppoe_username']],
            [
                'customer_id'      => $customer->id,
                'network_service_id'=> $netService->id,
                'radius_group'     => $plan->name,
                'status'           => $data['is_online'] ? 'active' : 'disabled',
            ]
        );

        // 6. Sync to RADIUS radcheck (Cleartext-Password)
        DB::connection(self::RADIUS_DB)->table('radcheck')->updateOrInsert(
            ['username' => $data['pppoe_username'], 'attribute' => 'Cleartext-Password'],
            ['op' => ':=', 'value' => $data['pppoe_password']]
        );

        // 7. Sync to RADIUS radusergroup
        DB::connection(self::RADIUS_DB)->table('radusergroup')->updateOrInsert(
            ['username' => $data['pppoe_username'], 'groupname' => 'pppoe_default'],
            ['priority' => 1]
        );

        // 8. Seed active RADIUS accounting session (if subscriber is online)
        if ($data['is_online']) {
            $this->seedActiveRadacctSession($data, $tenant);
        }

        // 9. Seed historical completed sessions (for analytics/charts)
        $this->seedHistoricalRadacctSessions($data, $tenant);

        $this->command->line("  → Seeded PPPoE subscriber: {$data['pppoe_username']}");
    }

    /**
     * Create an active RADIUS accounting session (acctstoptime IS NULL).
     * These sessions appear in the Active Sessions dashboard.
     */
    private function seedActiveRadacctSession(array $data, Tenant $tenant): void
    {
        $username     = $data['pppoe_username'];
        $acctUniqueId = 'SEED-ACTIVE-' . strtoupper(Str::random(12));
        $startedAt    = now()->subHours(rand(1, 8));

        // Check if active session already exists
        $exists = DB::connection(self::RADIUS_DB)->table('radacct')
            ->where('username', $username)
            ->whereNull('acctstoptime')
            ->exists();

        if (!$exists) {
            DB::connection(self::RADIUS_DB)->table('radacct')->insert([
                'acctuniqueid'    => $acctUniqueId,
                'acctsessionid'   => strtolower(Str::random(8)),
                'username'        => $username,
                'realm'           => '',
                'nasipaddress'    => '192.168.88.1',      // Test NAS IP (router)
                'nasportid'       => 'pppoe-' . rand(1, 100),
                'nasporttype'     => 'Virtual',
                'acctstarttime'   => $startedAt,
                'acctstoptime'    => null,                 // NULL = still active
                'acctsessiontime' => (int) now()->diffInSeconds($startedAt),
                'acctauthentic'   => 'RADIUS',
                'acctinputoctets' => rand(10, 500) * 1024 * 1024,  // 10-500 MB upload
                'acctoutputoctets'=> rand(50, 5000) * 1024 * 1024, // 50-5000 MB download
                'calledstationid' => 'pppoe-server',
                'callingstationid'=> $data['mac_address'],
                'acctterminatecause' => null,
                'servicetype'     => 'Framed-User',
                'framedprotocol'  => 'PPP',
                'framedipaddress' => $data['static_ip'],
            ]);
        }
    }

    /**
     * Create historical completed RADIUS accounting sessions for analytics.
     * These sessions have acctstoptime set and are used for usage charts.
     */
    private function seedHistoricalRadacctSessions(array $data, Tenant $tenant): void
    {
        $username = $data['pppoe_username'];
        $db = DB::connection(self::RADIUS_DB);

        // Seed 30 days of historical sessions (1-2 sessions per day)
        for ($dayOffset = 1; $dayOffset <= 30; $dayOffset++) {
            $sessionDate = now()->subDays($dayOffset);

            // Check if historical session already exists for this day
            $exists = $db->table('radacct')
                ->where('username', $username)
                ->whereNotNull('acctstoptime')
                ->whereDate('acctstarttime', $sessionDate->toDateString())
                ->exists();

            if (!$exists) {
                $sessionStart    = $sessionDate->copy()->setTime(rand(6, 10), rand(0, 59));
                $durationHours   = rand(4, 16);
                $sessionEnd      = $sessionStart->copy()->addHours($durationHours);

                $db->table('radacct')->insert([
                    'acctuniqueid'       => 'SEED-HIST-' . strtoupper(Str::random(12)),
                    'acctsessionid'      => strtolower(Str::random(8)),
                    'username'           => $username,
                    'realm'              => '',
                    'nasipaddress'       => '192.168.88.1',
                    'nasportid'          => 'pppoe-' . rand(1, 100),
                    'nasporttype'        => 'Virtual',
                    'acctstarttime'      => $sessionStart,
                    'acctstoptime'       => $sessionEnd,
                    'acctsessiontime'    => $durationHours * 3600,
                    'acctauthentic'      => 'RADIUS',
                    'acctinputoctets'    => rand(5, 200) * 1024 * 1024,
                    'acctoutputoctets'   => rand(20, 2000) * 1024 * 1024,
                    'calledstationid'    => 'pppoe-server',
                    'callingstationid'   => $data['mac_address'],
                    'acctterminatecause' => 'User-Request',
                    'servicetype'        => 'Framed-User',
                    'framedprotocol'     => 'PPP',
                    'framedipaddress'    => $data['static_ip'],
                ]);
            }
        }
    }
}
