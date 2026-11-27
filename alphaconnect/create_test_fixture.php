<?php
/**
 * Minimal tenant-scoped fixture for STK Push real payment test.
 *
 * Creates (if not already existing, no duplicates):
 *   1. active tenant
 *   2. active hotspot site (router_id nullable - no router needed)
 *   3. plan ID 6 named "zimeshika", price 20.00, active, hotspot-visible
 *
 * Rules: Does NOT alter credentials, migrations, or unrelated records.
 *        Does NOT create duplicates.
 */

define('LARAVEL_START', microtime(true));
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

echo "=== FIXTURE CREATION ===\n\n";

// --- 1. Tenant ---
$tenant = DB::table('tenants')->where('slug', 'alphaconnect-test')->first();
if ($tenant) {
    echo "[1] Tenant: EXISTS (id={$tenant->id} name={$tenant->name} status={$tenant->status})\n";
    $tenantId = $tenant->id;
} else {
    $tenantId = DB::table('tenants')->insertGetId([
        'uuid'           => (string) Str::uuid(),
        'name'           => 'AlphaConnect Test ISP',
        'slug'           => 'alphaconnect-test',
        'account_number' => 'TEN-001',
        'email'          => 'test@alphaconnect.ke',
        'phone'          => '254711486334',
        'status'         => 'active',
        'timezone'       => 'Africa/Nairobi',
        'currency'       => 'KES',
        'created_at'     => now(),
        'updated_at'     => now(),
    ]);
    echo "[1] Tenant: CREATED (id={$tenantId})\n";
}

// --- 2. Hotspot Site ---
$site = DB::table('hotspot_sites')->where('tenant_id', $tenantId)->where('site_code', 'ALPHA-TEST-01')->first();
if ($site) {
    echo "[2] Hotspot Site: EXISTS (id={$site->id} code={$site->site_code} status={$site->status})\n";
    $siteId   = $site->id;
    $siteCode = $site->site_code;
    // Ensure it's active
    if ($site->status !== 'active') {
        DB::table('hotspot_sites')->where('id', $siteId)->update(['status' => 'active', 'updated_at' => now()]);
        echo "          -> Activated site\n";
    }
} else {
    $siteId   = DB::table('hotspot_sites')->insertGetId([
        'tenant_id'   => $tenantId,
        'router_id'   => null,   // nullable - no router needed for payment test
        'site_code'   => 'ALPHA-TEST-01',
        'name'        => 'AlphaConnect Test Hotspot',
        'brand_name'  => 'AlphaConnect',
        'portal_mode' => 'live',
        'status'      => 'active',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);
    $siteCode = 'ALPHA-TEST-01';
    echo "[2] Hotspot Site: CREATED (id={$siteId} code={$siteCode})\n";
}

// --- 3. Plan ID 6 "zimeshika" KES 20 ---
// Check if plan ID 6 already exists
$existingPlan6 = DB::table('plans')->where('id', 6)->first();
if ($existingPlan6) {
    echo "[3] Plan ID 6: EXISTS (name={$existingPlan6->name} price={$existingPlan6->price} status={$existingPlan6->status})\n";
    // Verify it's correct for the test
    $needsUpdate = false;
    $updates = [];
    if ((float)$existingPlan6->price !== 20.0) { $updates['price'] = '20.00'; $needsUpdate = true; }
    if ($existingPlan6->status !== 'active') { $updates['status'] = 'active'; $needsUpdate = true; }
    if (!$existingPlan6->is_hotspot_visible) { $updates['is_hotspot_visible'] = 1; $needsUpdate = true; }
    if ($existingPlan6->tenant_id != $tenantId) { $updates['tenant_id'] = $tenantId; $needsUpdate = true; }
    if ($needsUpdate) {
        $updates['updated_at'] = now();
        DB::table('plans')->where('id', 6)->update($updates);
        echo "          -> Updated plan 6: " . json_encode($updates) . "\n";
    }
} else {
    // Check how many plans exist (to determine auto_increment state)
    $maxId = DB::table('plans')->max('id') ?? 0;
    if ($maxId < 6) {
        // We can set auto_increment so the next insert gets ID 6
        DB::statement('ALTER TABLE plans AUTO_INCREMENT = 6');
        echo "          -> Set AUTO_INCREMENT to 6\n";
    }

    $newId = DB::table('plans')->insertGetId([
        'tenant_id'           => $tenantId,
        'name'                => 'zimeshika',
        'access_type'         => 'hotspot',
        'speed_download_mbps' => 5,
        'speed_upload_mbps'   => 2,
        'mikrotik_rate_limit' => '5M/2M',
        'data_limit_mb'       => null,
        'price'               => '20.00',
        'billing_cycle'       => 'hourly',
        'duration_hours'      => 1,
        'status'              => 'active',
        'is_public'           => 1,
        'is_featured'         => 0,
        'is_hotspot_visible'  => 1,
        'created_at'          => now(),
        'updated_at'          => now(),
    ]);
    echo "[3] Plan ID {$newId}: CREATED (name=zimeshika price=20.00 access_type=hotspot is_hotspot_visible=true)\n";
    if ($newId !== 6) {
        echo "    WARNING: Expected plan ID 6, got {$newId}. This will cause test failure.\n";
    }
}

// --- 4. Additional package choices for frontend/customer-flow testing ---
$additionalPlans = [
    ['name' => 'Mwanzo Pass', 'price' => '5.00', 'duration_hours' => 1, 'speed_download_mbps' => 3, 'speed_upload_mbps' => 1, 'mikrotik_rate_limit' => '3M/1M'],
    ['name' => 'Kawaida Pass', 'price' => '6.00', 'duration_hours' => 2, 'speed_download_mbps' => 5, 'speed_upload_mbps' => 2, 'mikrotik_rate_limit' => '5M/2M'],
    ['name' => 'Juu Pass', 'price' => '7.00', 'duration_hours' => 3, 'speed_download_mbps' => 8, 'speed_upload_mbps' => 3, 'mikrotik_rate_limit' => '8M/3M'],
];

foreach ($additionalPlans as $additionalPlan) {
    $existing = DB::table('plans')
        ->where('tenant_id', $tenantId)
        ->where('name', $additionalPlan['name'])
        ->first();

    $planData = array_merge($additionalPlan, [
        'tenant_id' => $tenantId,
        'access_type' => 'hotspot',
        'data_limit_mb' => null,
        'billing_cycle' => 'hourly',
        'status' => 'active',
        'is_public' => 1,
        'is_featured' => 0,
        'is_hotspot_visible' => 1,
        'updated_at' => now(),
    ]);

    if ($existing) {
        DB::table('plans')->where('id', $existing->id)->update($planData);
        echo "[4] Package {$additionalPlan['name']}: UPDATED (id={$existing->id} price={$additionalPlan['price']})\n";
    } else {
        $planData['created_at'] = now();
        $newId = DB::table('plans')->insertGetId($planData);
        echo "[4] Package {$additionalPlan['name']}: CREATED (id={$newId} price={$additionalPlan['price']})\n";
    }
}

// --- Verification ---
echo "\n=== FIXTURE VERIFICATION ===\n";
$plan6 = DB::table('plans')->where('id', 6)->first();
$site1 = DB::table('hotspot_sites')->where('id', $siteId)->first();
$tenant1 = DB::table('tenants')->where('id', $tenantId)->first();

echo "Tenant  : id={$tenant1->id} name={$tenant1->name} status={$tenant1->status}\n";
echo "Site    : id={$site1->id} code={$site1->site_code} status={$site1->status} tenant_id={$site1->tenant_id}\n";
$availablePlans = DB::table('plans')->where('tenant_id', $tenantId)->where('status', 'active')->where('is_hotspot_visible', 1)->orderBy('price')->get(['id', 'name', 'price']);
echo "Packages: " . json_encode($availablePlans->toArray()) . "\n";
if ($plan6) {
    echo "Plan 6  : id={$plan6->id} name={$plan6->name} price={$plan6->price} status={$plan6->status} ";
    echo "access_type={$plan6->access_type} is_hotspot_visible={$plan6->is_hotspot_visible} tenant_id={$plan6->tenant_id}\n";

    // Cross-check: plan tenant matches site tenant
    echo "\nCHECK - Plan tenant matches site tenant: " . ($plan6->tenant_id == $site1->tenant_id ? "PASS" : "FAIL") . "\n";
    echo "CHECK - Plan ID is 6: " . ($plan6->id == 6 ? "PASS" : "FAIL - got {$plan6->id}") . "\n";
    echo "CHECK - Price is 20.00: " . ((float)$plan6->price === 20.0 ? "PASS" : "FAIL - got {$plan6->price}") . "\n";
    echo "CHECK - Status is active: " . ($plan6->status === 'active' ? "PASS" : "FAIL") . "\n";
    echo "CHECK - access_type is hotspot: " . ($plan6->access_type === 'hotspot' ? "PASS" : "WARNING - {$plan6->access_type}") . "\n";
    echo "CHECK - is_hotspot_visible: " . ($plan6->is_hotspot_visible ? "PASS" : "FAIL") . "\n";
    echo "CHECK - Site status active: " . ($site1->status === 'active' ? "PASS" : "FAIL") . "\n";
} else {
    echo "Plan 6  : NOT FOUND - FIXTURE CREATION FAILED\n";
}

echo "\n=== READY FOR TEST ===\n";
echo "POST /hotspot/payment/initiate\n";
echo json_encode([
    'plan_id'   => 6,
    'msisdn'    => '254711486334',
    'site_code' => $siteCode,
], JSON_PRETTY_PRINT) . "\n";
