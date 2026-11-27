<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\PlatformInvoice;
use App\Models\SmsRequest;
use App\Models\SmsWallet;
use App\Models\Tenant;
use App\Modules\Outreach\Services\SmsSendService;
use App\Modules\Outreach\Services\SmsWalletService;
use App\Services\Hotspot\HotspotExpirySmsService;
use App\Services\Licensing\PlatformLicensingService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

echo "====================================================\n";
echo " ALPHACONNECT TERMINAL SMS INTEGRATION TEST\n";
echo " Target Phone: 0711486334\n";
echo "====================================================\n\n";

// 1. Verify sms_api_keys table is DROPPED
$hasTable = Schema::hasTable('sms_api_keys');
echo "[1] Database Schema Check: 'sms_api_keys' table exists? " . ($hasTable ? "YES (FAIL - MUST BE DROPPED)" : "NO (PASSED - Table successfully dropped)") . "\n";
if ($hasTable) {
    exit(1);
}

// 2. Verify platform TalkSasa key in config/.env
$platformKey = config('services.talksasa.api_key', env('TALKSASA_API_KEY'));
$maskedKey = substr($platformKey, 0, 10) . '...' . substr($platformKey, -5);
echo "[2] Platform Provider Key resolved from .env: {$maskedKey}\n";
if (empty($platformKey)) {
    echo "ERROR: TALKSASA_API_KEY is empty in .env!\n";
    exit(1);
}

// 3. Resolve Tenant 16 (or first tenant)
$tenant = Tenant::find(16) ?? Tenant::first();
if (!$tenant) {
    echo "ERROR: No tenant found!\n";
    exit(1);
}
echo "[3] Tenant Selected: #{$tenant->id} - {$tenant->name}\n";

$wallet = SmsWallet::firstOrCreate(['tenant_id' => $tenant->id]);
$initialBalance = (float)$wallet->balance_units;
echo "    Initial Wallet Balance: {$initialBalance} units\n\n";

// Ensure enough balance for live testing
if ($initialBalance < 10) {
    app(SmsWalletService::class)->creditUnits($tenant->id, 50, 'LIVE_TEST_TOPUP', 'Test topup for live validation');
    $wallet->refresh();
    echo "    Topped up wallet with 50 units. New balance: {$wallet->balance_units} units\n";
}

$phone = '0711486334';

// ---------------------------------------------------------------------
// TEST A: Hotspot Expiry SMS Test
// ---------------------------------------------------------------------
echo "--- TEST A: HOTSPOT EXPIRY SMS ---\n";
try {
    $unique = Str::lower(Str::random(8));
    $customerHotspot = Customer::create([
        'tenant_id'       => $tenant->id,
        'account_number'  => 'HTS-' . strtoupper($unique),
        'username'        => 'hotspot_' . $unique,
        'name'            => 'Hotspot Live Tester',
        'phone'           => $phone,
        'connection_type' => 'hotspot',
        'status'          => 'active',
    ]);

    $access = HotspotAccess::create([
        'tenant_id'   => $tenant->id,
        'customer_id' => $customerHotspot->id,
        'username'    => $customerHotspot->username,
        'msisdn'      => $phone,
        'status'      => 'expired',
        'expires_at'  => now()->subMinute(),
        'meta'        => json_encode([]),
    ]);

    $hotspotService = app(HotspotExpirySmsService::class);
    $notified = $hotspotService->notify($access);

    $access->refresh();
    $smsReqA = $access->sms_expiry_sms_request_id ? SmsRequest::find($access->sms_expiry_sms_request_id) : null;

    echo "    Notify Result: " . ($notified ? "SUCCESS" : "FAILED") . "\n";
    if ($smsReqA) {
        echo "    SmsRequest ID: {$smsReqA->id}\n";
        echo "    Recipient: {$smsReqA->recipient}\n";
        echo "    Sender ID: {$smsReqA->sender_id}\n";
        echo "    Status: {$smsReqA->status}\n";
        echo "    Delivery Status: {$smsReqA->delivery_status}\n";
        echo "    Provider Msg ID: {$smsReqA->provider_message_id}\n";
    } else {
        echo "    WARNING: No SmsRequest linked!\n";
    }

    // Cleanup test records
    $access->delete();
    $customerHotspot->delete();
} catch (\Throwable $e) {
    echo "    EXCEPTION in Test A: " . $e->getMessage() . "\n";
}
echo "\n";

// ---------------------------------------------------------------------
// TEST B: PPPoE Lifecycle SMS Test
// ---------------------------------------------------------------------
echo "--- TEST B: PPPoE LIFECYCLE SMS ---\n";
try {
    $uniqueP = Str::lower(Str::random(8));
    $customerPppoe = Customer::create([
        'tenant_id'       => $tenant->id,
        'account_number'  => 'PPP-' . strtoupper($uniqueP),
        'username'        => 'pppoe_' . $uniqueP,
        'name'            => 'PPPoE Live Tester',
        'phone'           => $phone,
        'connection_type' => 'pppoe',
        'status'          => 'active',
    ]);

    $smsSendService = app(SmsSendService::class);
    $msgB = "Hello {$customerPppoe->name}, your PPPoE Internet service account {$customerPppoe->account_number} renewal test notice. Sent via AlphaConnect.";
    
    $resultB = $smsSendService->sendSingle(
        $tenant->id,
        $phone,
        $msgB,
        'TALKSASA',
        $customerPppoe->id
    );

    echo "    Send Result: " . ($resultB['success'] ? "SUCCESS" : "FAILED") . "\n";
    echo "    Message: " . ($resultB['message'] ?? 'N/A') . "\n";
    $smsReqB = $resultB['sms_request'] ?? null;
    if ($smsReqB) {
        echo "    SmsRequest ID: {$smsReqB->id}\n";
        echo "    Recipient: {$smsReqB->recipient}\n";
        echo "    Sender ID: {$smsReqB->sender_id}\n";
        echo "    Status: {$smsReqB->status}\n";
        echo "    Delivery Status: {$smsReqB->delivery_status}\n";
        echo "    Provider Msg ID: {$smsReqB->provider_message_id}\n";
    }

    // Cleanup
    $customerPppoe->delete();
} catch (\Throwable $e) {
    echo "    EXCEPTION in Test B: " . $e->getMessage() . "\n";
}
echo "\n";

// ---------------------------------------------------------------------
// TEST C: Platform License Payment Confirmation SMS Test
// ---------------------------------------------------------------------
echo "--- TEST C: PLATFORM LICENSE PAYMENT CONFIRMATION SMS ---\n";
try {
    $licensingService = app(PlatformLicensingService::class);

    // Find or mock an invoice
    $invoice = PlatformInvoice::where('tenant_id', $tenant->id)->latest('id')->first();
    if (!$invoice) {
        $invoice = new PlatformInvoice([
            'tenant_id'      => $tenant->id,
            'invoice_number' => 'INV-TEST-' . rand(1000, 9999),
            'amount'         => 1500.00,
            'status'         => 'paid',
        ]);
        $invoice->id = 99999;
    }

    $ref = 'TEST-MPESA-' . strtoupper(Str::random(6));
    $smsSentC = $licensingService->sendPaymentConfirmationSms(
        $tenant,
        $invoice,
        $phone,
        $ref
    );

    echo "    License SMS Send Result: " . ($smsSentC ? "SUCCESS" : "FAILED") . "\n";
    echo "    Payment Ref: {$ref}\n";
    echo "    Target Phone: {$phone}\n";
} catch (\Throwable $e) {
    echo "    EXCEPTION in Test C: " . $e->getMessage() . "\n";
}
echo "\n";

// Final Wallet Balance Check
$wallet->refresh();
echo "====================================================\n";
echo " FINAL WALLET AUDIT\n";
echo " Balance Units: {$wallet->balance_units}\n";
echo " Reserved Units: {$wallet->reserved_units}\n";
echo " Available Units: " . ($wallet->balance_units - $wallet->reserved_units) . "\n";
echo "====================================================\n";

