# Implementation Specification: Fast-Path Webhook, Manual Connect Button & Cron Fallback Architecture

> **Historical implementation prompt, not a current-state guide.** The current
> callback activates inline and `hotspot:reconcile` retries accesses whose payment is
> already completed. STK Query recovery for missed callbacks is not implemented. Treat
> requirements and code sketches below as original design intent; verify current
> behavior in `PaymentCallbackProcessor`, `PaymentController`, and
> `ReconcileHotspotAccess` before using them.

## 1. Overview & Objectives

This specification defines the production implementation plan for AlphaConnect's HotSpot payment activation pipeline. The goal is to eliminate worker dependency bottlenecks, ensure sub-second Wi-Fi activation for 99% of transactions, and guarantee zero dropped payments under network disruptions or database lockouts.

### Core Architectural Pillars:
1. **Synchronous Fast-Path Webhook Activation**:
   - Executes FreeRADIUS provisioning (`AccessActivationService::activate()`) inline during the Safaricom M-Pesa webhook callback (`PaymentCallbackProcessor.php`) immediately after committing the payment transaction.
   - Delivers sub-second activation without requiring a long-running background queue worker.
2. **Frontend Self-Service "Start Browsing" Button**:
   - Displays a manual connection button on the captive portal whenever `trans_actions_ke.status === 'completed'` but `hotspot_accesses.status !== 'active'`.
   - Clicking triggers `POST /hotspot/payment/force-activate`, synchronously running RADIUS activation and handing off to RouterOS without waiting for status polling or queue workers.
3. **TalkSasa SMS Credential Delivery**:
   - Sends a backup SMS with Wi-Fi credentials (`username` + `cleartext_password` + expiration date) to the customer's phone upon successful payment.
   - Allows off-screen recovery if the user closes their browser window or pop-up.
4. **Cron Job Scheduled Reconciliation**:
   - A scheduled Laravel console command (`hotspot:reconcile`) running every 1 minute via Linux `crontab`.
   - Retries pending/provisioning activations and queries Safaricom's STK Query API for unacknowledged callbacks.

---

## 2. Database Enums & Strict Schema Alignment

All code implementation must strictly adhere to the MySQL schema definitions in database migrations:

| Table | Column | Allowed ENUM Values | Default | Migration Source |
| :--- | :--- | :--- | :--- | :--- |
| `trans_actions_ke` | `status` | `'pending'`, `'completed'`, `'failed'`, `'reversed'`, `'cancelled'` | `'pending'` | `2026_08_14_000010_create_trans_actions_ke_table.php` |
| `hotspot_accesses` | `status` | `'pending'`, `'provisioning'`, `'active'`, `'expired'`, `'cancelled'`, `'failed'` | `'pending'` | `2026_09_03_000003_align_hotspot_access_state_machine.php` |
| `payments` | `status` | `'completed'`, `'pending'`, `'failed'`, `'refunded'` | `'completed'` | `2026_08_13_000010_create_invoices_and_payments_tables.php` |
| `hotspot_vouchers` | `status` | `'unused'`, `'used'`, `'expired'`, `'errored'` | `'unused'` | `2026_08_13_132039_create_hotspot_vouchers_table.php` |

---

## 3. End-to-End State Machine

```text
[1. Payment Initiation: POST /hotspot/payment/initiate]
  │
  ├── trans_actions_ke.status = 'pending'
  └── hotspot_accesses.status = 'pending'

[2. Safaricom Webhook Received: POST /payment/callback/mpesa]
  │
  ├── IF ResultCode != 0 (Cancelled or Failed by User/Safaricom):
  │     ├── trans_actions_ke.status = 'cancelled' (ResultCode 1032/1037) or 'failed'
  │     └── hotspot_accesses.status = 'failed'
  │
  └── IF ResultCode == 0 (Payment Successful & Amount Valid):
        ├── DB Transaction Commit:
        │     ├── trans_actions_ke.status = 'completed'
        │     └── payments row inserted with status = 'completed'
        │
        └── Fast-Path Execution (Outside DB Lock):
              ├── AccessActivationService::activate($access) called
              │     └── hotspot_accesses.status = 'provisioning'
              │
              ├── FreeRADIUS SQL Write (radcheck, radreply, radusergroup)
              │     ├── SUCCESS: hotspot_accesses.status = 'active'
              │     │          └── Send TalkSasa SMS with credentials
              │     └── FAILURE (Caught safely): hotspot_accesses.status remains 'provisioning'
              │
              └── Return HTTP 200 OK to Safaricom

[3. User Connection Paths]
  │
  ├── Path A: Fast-Path Succeeded
  │     └── Next frontend poll detects access_ready = true -> Auto-redirect to /hotspot/connect
  │
  ├── Path B: Fast-Path Deferred/Failed -> Manual "Start Browsing" Button
  │     ├── User clicks "Start Browsing" -> POST /hotspot/payment/force-activate
  │     ├── Validates trans_actions_ke.status === 'completed'
  │     ├── Runs AccessActivationService::activate($access) -> sets 'active'
  │     └── Stores hotspot_access_id in session -> Redirects directly to /hotspot/connect
  │
  ├── Path C: Browser Closed -> SMS Credentials
  │     └── User opens browser, navigates to MikroTik portal, types SMS credentials
  │
  └── Path D: Background Recovery -> Cron Job (hotspot:reconcile every 1 minute)
        ├── Scans hotspot_accesses WHERE status IN ('pending', 'provisioning') AND completed transaction
        ├── Retries AccessActivationService::activate() -> sets 'active'
        └── Scans trans_actions_ke WHERE status = 'pending' (> 2 mins old) -> STK Query API
```

---

## 4. File-by-File Implementation Details

### A. Fast-Path Webhook Activation (`app/Services/Payments/PaymentCallbackProcessor.php`)

Modify `PaymentCallbackProcessor::process()` to execute `AccessActivationService::activate()` synchronously inline right after the database transaction commits.

```php
// --- Dispatch/Execute activation AFTER the DB transaction has committed ---
if ($activateAccessId !== null) {
    try {
        $access = HotspotAccess::find($activateAccessId);
        if ($access) {
            /** @var \App\Services\Hotspot\AccessActivationService $activationService */
            $activationService = app(AccessActivationService::class);
            
            // Fast-path inline RADIUS sync (~20ms)
            // Transitions: pending → provisioning → active
            $activationResult = $activationService->activate($access);

            // Send backup SMS containing credentials via TalkSasa
            $this->sendBackupCredentialsSms($transaction, $access);
        }
    } catch (\Throwable $e) {
        // Fast path failed! Keep transaction as 'completed', access stays as 'provisioning'/'pending'.
        // The Cron job or manual "Start Browsing" button will execute the activation.
        Log::warning("Fast-path RADIUS activation deferred for access [{$activateAccessId}]: " . $e->getMessage());
    }
}

return ['accepted' => true, 'message' => 'Processed'];
```

Add SMS Helper Method:
```php
private function sendBackupCredentialsSms(TransActionKe $transaction, HotspotAccess $access): void
{
    try {
        $phone = $transaction->msisdn;
        $username = $access->username;
        // Access decrypted password or voucher code
        $password = $access->cleartext_password ?? $access->voucher?->code;
        $expiresAt = $access->expires_at ? $access->expires_at->format('d-M H:i') : 'N/A';

        $message = "AlphaConnect: Payment received! Wi-Fi Username: {$username}, Password: {$password}. Valid until: {$expiresAt}.";

        // Dispatch TalkSasa SMS Service
        if (class_exists(\App\Services\Sms\TalkSasaSmsService::class)) {
            app(\App\Services\Sms\TalkSasaSmsService::class)->sendSms($phone, $message);
        }
    } catch (\Throwable $e) {
        Log::error("Failed to send backup credentials SMS for access [{$access->id}]: " . $e->getMessage());
    }
}
```

---

### B. Manual "Start Browsing" Endpoint (`app/Http/Controllers/Hotspot/PaymentController.php`)

Add method `forceActivate(Request $request)` to `PaymentController`:

```php
/**
 * Manual force-activation endpoint for completed payments where fast-path was deferred.
 * Route: POST /hotspot/payment/force-activate
 */
public function forceActivate(Request $request): JsonResponse
{
    $transactionId = $request->input('transaction_id');
    $checkoutId = $request->input('checkout_id') ?? $request->input('checkout_request_id');

    if (! $transactionId && ! $checkoutId) {
        return response()->json(['success' => false, 'message' => 'Missing transaction correlation ID.'], 400);
    }

    // Verify session authorization
    $sessionAuth = $checkoutId ? $request->session()->get("hotspot_auth_purchase_{$checkoutId}") : null;
    if (! $sessionAuth && $transactionId) {
        foreach ($request->session()->all() as $key => $val) {
            if (str_starts_with($key, 'hotspot_auth_purchase_') && isset($val['transaction_id']) && (string) $val['transaction_id'] === (string) $transactionId) {
                $sessionAuth = $val;
                break;
            }
        }
    }

    if (! $sessionAuth) {
        return response()->json(['success' => false, 'message' => 'Unauthorized or session expired.'], 401);
    }

    $query = TransActionKe::with('hotspotAccess');
    if ($transactionId) {
        $query->where('id', $transactionId);
    } else {
        $query->where('checkout_request_id', $checkoutId);
    }

    $transaction = $query->first();

    // Strict Guard: Payment MUST be completed in database
    if (! $transaction || $transaction->status !== 'completed') {
        return response()->json(['success' => false, 'message' => 'Payment has not been confirmed yet.'], 400);
    }

    $access = $transaction->hotspotAccess;

    if (! $access) {
        return response()->json(['success' => false, 'message' => 'Hotspot access record not found.'], 404);
    }

    // Idempotency: If already active, save session and return connect redirect
    if ($access->status === 'active') {
        $request->session()->put('hotspot_access_id', $access->id);
        return response()->json([
            'success' => true,
            'message' => 'Access is active.',
            'redirect_url' => route('hotspot.connect'),
        ]);
    }

    // Force activation via AccessActivationService
    try {
        $activationService = app(AccessActivationService::class);
        $activationService->activate($access);

        // Store access_id in session for ConnectController handoff
        $request->session()->put('hotspot_access_id', $access->id);

        return response()->json([
            'success' => true,
            'message' => 'Access activated successfully.',
            'redirect_url' => route('hotspot.connect'),
        ]);
    } catch (\Throwable $e) {
        Log::error("Force activation failed for access [{$access->id}]: " . $e->getMessage());

        return response()->json([
            'success' => false,
            'message' => 'Network provisioning is taking longer than expected. Please check your SMS for login credentials or try again in a few seconds.',
        ], 500);
    }
}
```

---

### C. Route Registration (`routes/web.php`)

Add route inside public hotspot section:

```php
Route::post('/hotspot/payment/force-activate', [\App\Http\Controllers\Hotspot\PaymentController::class, 'forceActivate'])->name('hotspot.payment.force_activate');
```

---

### D. Scheduled Reconciliation Artisan Command (`app/Console/Commands/ReconcileHotspotAccess.php`)

Create command file `app/Console/Commands/ReconcileHotspotAccess.php`:

```php
<?php

namespace App\Console\Commands;

use App\Models\HotspotAccess;
use App\Models\TransActionKe;
use App\Services\Hotspot\AccessActivationService;
use App\Services\Payments\DarajaClient;
use App\Services\Payments\PaymentCallbackProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReconcileHotspotAccess extends Command
{
    protected $signature = 'hotspot:reconcile';
    protected $description = 'Reconcile pending payments and retry deferred hotspot access activations';

    public function handle(AccessActivationService $activationService, PaymentCallbackProcessor $callbackProcessor): void
    {
        $this->info('Starting hotspot access reconciliation...');

        // 1. Retry pending/provisioning access for completed payments
        $pendingAccesses = HotspotAccess::whereIn('status', ['pending', 'provisioning'])
            ->whereHas('transaction', function ($q) {
                $q->where('status', 'completed');
            })
            ->where('created_at', '>=', now()->subHours(24))
            ->get();

        foreach ($pendingAccesses as $access) {
            try {
                $this->info("Activating access ID [{$access->id}]...");
                $activationService->activate($access);
                $this->info("Access ID [{$access->id}] activated successfully.");
            } catch (\Throwable $e) {
                Log::error("Cron Reconciliation failed for access [{$access->id}]: " . $e->getMessage());
            }
        }

        // 2. Query Daraja STK Query API for stuck pending transactions (older than 2 minutes)
        $stuckTransactions = TransActionKe::where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes(2))
            ->where('created_at', '>=', now()->subHours(1))
            ->get();

        foreach ($stuckTransactions as $transaction) {
            if (! $transaction->checkout_request_id) {
                continue;
            }

            try {
                /** @var DarajaClient $daraja */
                $daraja = app(DarajaClient::class);
                $queryResult = $daraja->queryStkStatus($transaction->checkout_request_id);

                if (isset($queryResult['ResultCode']) && (int) $queryResult['ResultCode'] === 0) {
                    $this->info("Reconciling paid transaction ID [{$transaction->id}] via Daraja STK Query...");
                    // Process synthetic callback payload
                    $callbackProcessor->processSyntheticSuccess($transaction, $queryResult);
                } elseif (isset($queryResult['ResultCode']) && in_array((int) $queryResult['ResultCode'], [1032, 1037])) {
                    $transaction->status = 'cancelled';
                    $transaction->save();
                }
            } catch (\Throwable $e) {
                Log::error("STK Query reconciliation failed for transaction [{$transaction->id}]: " . $e->getMessage());
            }
        }

        $this->info('Reconciliation complete.');
    }
}
```

Schedule in `routes/console.php` (or `app/Console/Kernel.php`):

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('hotspot:reconcile')->everyMinute();
```

---

### E. Frontend Integration (`resources/js/Pages/Hotspot/RealPaymentTest.vue`)

In `RealPaymentTest.vue`, update status handling and render the manual "Start Browsing" button when payment is completed:

1. **Add state variables & functions**:
```javascript
const busyForceConnect = ref(false);

async function forceConnect() {
  busyForceConnect.value = true;
  message.value = 'Connecting to network...';
  try {
    const response = await fetch(route('hotspot.payment.force_activate'), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf()
      },
      body: JSON.stringify({
        transaction_id: transactionId.value,
        checkout_id: checkoutId.value
      })
    });
    const data = await response.json();
    if (!response.ok || !data.success) throw new Error(data.message || 'Connection failed.');
    
    if (data.redirect_url) {
      window.location.href = data.redirect_url;
    }
  } catch (error) {
    message.value = error.message || 'Unable to complete connection. Please check the credentials sent to your phone via SMS.';
  } finally {
    busyForceConnect.value = false;
  }
}
```

2. **Add Manual Connect Button in Template**:
```html
<!-- Displayed when payment is confirmed in DB, but access activation is deferred -->
<div v-if="flowState === 'completed' || flowState === 'activation_queued'" class="manual-connect-card">
  <p class="status-message">Payment received! If you are not redirected automatically, click below to start browsing:</p>
  <button type="button" class="real-button connect-now-btn" :disabled="busyForceConnect" @click="forceConnect">
    {{ busyForceConnect ? 'Connecting...' : 'Start Browsing Now' }}
  </button>
  <p class="fine-print">Login details were also sent via SMS to <code>{{ phone }}</code>.</p>
</div>
```

---

## 5. Verification & Testing Checklist

1. **Database Enum Validation**:
   - Verify `trans_actions_ke.status` transitions correctly: `pending` → `completed` (or `cancelled`/`failed`).
   - Verify `hotspot_accesses.status` transitions correctly: `pending` → `provisioning` → `active` (or `failed`).
   - Confirm `payments` row is created with `status = 'completed'`.

2. **Fast-Path Verification**:
   - Simulate/Trigger STK callback -> Verify FreeRADIUS SQL rows (`radcheck`, `radreply`, `radusergroup`) are created in < 50ms without running `php artisan queue:work`.
   - Verify next frontend poll returns `access_ready = true`.

3. **Deferred Fast-Path & Manual Button Verification**:
   - Temporarily break RADIUS connection -> Trigger callback -> Verify payment becomes `completed` and `hotspot_accesses` stays `provisioning`/`pending`.
   - Observe "Start Browsing Now" button appearing in UI.
   - Restore RADIUS connection -> Click "Start Browsing Now" -> Confirm `forceActivate` activates access and redirects to `/hotspot/connect`.

4. **Cron Reconciliation Verification**:
   - Leave a payment in `completed` state with `hotspot_accesses` as `pending`.
   - Run `php artisan hotspot:reconcile` -> Confirm access transitions to `active` in FreeRADIUS and DB.

5. **TalkSasa SMS Verification**:
   - Confirm TalkSasa API payload is dispatched with customer phone and Wi-Fi credentials upon activation.
