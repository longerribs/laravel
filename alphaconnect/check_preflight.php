<?php
// Preflight checks - run via: php check_preflight.php
// No credentials are printed.

define('LARAVEL_START', microtime(true));

require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Plan;
use App\Models\HotspotSite;
use App\Models\TransActionKe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

echo "=== PREFLIGHT CHECKS FOR STK PUSH TEST ===\n\n";

// 1. PHP version
echo "[1] PHP Version: " . PHP_VERSION . " - " . (version_compare(PHP_VERSION, '8.2.0', '>=') ? "PASS" : "FAIL - need >= 8.2") . "\n";

// 2. Main DB connectivity
try {
    DB::connection('mysql')->getPdo();
    echo "[2] Main DB (alphaconnect): CONNECTED\n";
} catch (Exception $e) {
    echo "[2] Main DB: FAILED - " . $e->getMessage() . "\n";
}

// 3. RADIUS DB connectivity
try {
    DB::connection('radius')->getPdo();
    echo "[3] RADIUS DB (radius_db): CONNECTED\n";
} catch (Exception $e) {
    echo "[3] RADIUS DB: FAILED - " . $e->getMessage() . "\n";
}

// 4. Plan ID 6
echo "\n--- PLAN CHECK ---\n";
$plan = Plan::find(6);
if ($plan) {
    echo "[4] Plan ID 6: FOUND\n";
    echo "    name        : " . $plan->name . "\n";
    echo "    price       : KES " . number_format((float)$plan->price, 2) . " - " . ((float)$plan->price === 20.0 ? "PASS (exactly 20)" : "WARNING: not 20") . "\n";
    echo "    status      : " . $plan->status . " - " . ($plan->status === 'active' ? "PASS" : "FAIL") . "\n";
    echo "    access_type : " . $plan->access_type . "\n";
    echo "    hotspot_vis : " . ($plan->is_hotspot_visible ? 'true' : 'false') . "\n";
    echo "    tenant_id   : " . $plan->tenant_id . "\n";
    $tenantId = $plan->tenant_id;
} else {
    echo "[4] Plan ID 6: NOT FOUND - must create fixture\n";
    $tenantId = null;
}

// 5. Active hotspot sites
echo "\n--- HOTSPOT SITES ---\n";
$sitesQuery = HotspotSite::where('status', 'active');
if ($tenantId) {
    $sitesQuery->where('tenant_id', $tenantId);
}
$sites = $sitesQuery->get();
if ($sites->isEmpty()) {
    echo "[5] Active hotspot sites: NONE FOUND";
    if ($tenantId) echo " for tenant_id={$tenantId}";
    echo " - must create fixture\n";
} else {
    echo "[5] Active hotspot sites (" . $sites->count() . "):\n";
    foreach ($sites as $s) {
        echo "    ID={$s->id} code={$s->site_code} name={$s->name} tenant_id={$s->tenant_id} router_id={$s->router_id}\n";
    }
}

// 6. RADIUS table existence
echo "\n--- RADIUS TABLES ---\n";
try {
    $tables = ['radcheck', 'radreply', 'radusergroup'];
    foreach ($tables as $tbl) {
        $exists = Schema::connection('radius')->hasTable($tbl);
        echo "[6] radius.{$tbl}: " . ($exists ? "EXISTS" : "MISSING") . "\n";
    }
} catch (Exception $e) {
    echo "[6] RADIUS schema check failed: " . $e->getMessage() . "\n";
}

// 7. Application tables
echo "\n--- APP TABLES ---\n";
$appTables = ['trans_actions_ke', 'payments', 'hotspot_accesses', 'jobs', 'failed_jobs', 'sessions'];
foreach ($appTables as $tbl) {
    echo "[7] {$tbl}: " . (Schema::hasTable($tbl) ? "EXISTS" : "MISSING") . "\n";
}

// 8. Pending/active transactions for test phone
echo "\n--- PENDING TRANSACTIONS ---\n";
$pending = TransActionKe::where('msisdn', '254711486334')
    ->whereIn('status', ['pending', 'provisioning'])
    ->get(['id', 'status', 'msisdn', 'checkout_request_id', 'created_at', 'trans_amount', 'plan_id']);
if ($pending->isEmpty()) {
    echo "[8] No pending/provisioning transactions for 254711486334: CLEAR\n";
} else {
    echo "[8] WARNING: Existing pending/provisioning transactions:\n";
    foreach ($pending as $tx) {
        echo "    TX_ID={$tx->id} status={$tx->status} checkout={$tx->checkout_request_id} amount={$tx->trans_amount} plan_id={$tx->plan_id} created={$tx->created_at}\n";
    }
}

// 9. App/Mpesa config (no secret values, just verification)
echo "\n--- MPESA CONFIG ---\n";
$mpesaEnv = config('services.mpesa.env');
$callbackUrl = config('services.mpesa.callback_url');
$shortCode = config('services.mpesa.shortcode');
$stkUrl = config('services.mpesa.stk_push_url');
$authUrl = config('services.mpesa.auth_url');
$appUrl = config('app.url');
$queueConn = config('queue.default');

echo "[9] MPESA_ENV       : " . $mpesaEnv . " - " . ($mpesaEnv === 'production' ? "PRODUCTION (real money!)" : "sandbox") . "\n";
echo "[9] SHORTCODE       : " . $shortCode . "\n";
echo "[9] STK_PUSH_URL    : " . $stkUrl . "\n";
echo "[9] AUTH_URL        : " . $authUrl . "\n";
echo "[9] CALLBACK_URL    : " . $callbackUrl . "\n";
echo "[9] APP_URL         : " . $appUrl . "\n";
echo "[9] QUEUE_CONNECTION: " . $queueConn . "\n";

// 10. Callback URL contains ngrok?
echo "\n--- CALLBACK REACHABILITY ---\n";
$callbackHasNgrok = str_contains($callbackUrl, 'ngrok');
echo "[10] Callback has ngrok URL: " . ($callbackHasNgrok ? "YES - check ngrok is live" : "NO - check URL is publicly reachable") . "\n";

// Verify callback route name matches URL
$expectedCallbackPath = '/payment/callback/mpesa';
echo "[10] Callback path ends with '{$expectedCallbackPath}': " . (str_ends_with($callbackUrl, $expectedCallbackPath) ? "PASS" : "WARNING - mismatch") . "\n";

// 11. Consumer key/secret present (length check only)
$consumerKey = config('services.mpesa.consumer_key');
$consumerSecret = config('services.mpesa.consumer_secret');
echo "\n--- CREDENTIAL PRESENCE (no values shown) ---\n";
echo "[11] Consumer key present  : " . (!empty($consumerKey) ? "YES (len=" . strlen($consumerKey) . ")" : "MISSING") . "\n";
echo "[11] Consumer secret present: " . (!empty($consumerSecret) ? "YES (len=" . strlen($consumerSecret) . ")" : "MISSING") . "\n";
$passkey = config('services.mpesa.passkey');
echo "[11] Passkey present       : " . (!empty($passkey) ? "YES (len=" . strlen($passkey) . ")" : "MISSING") . "\n";

echo "\n=== END PREFLIGHT ===\n";
