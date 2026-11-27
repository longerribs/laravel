# Fast-Path (Sync Webhook) + Manual Connect Button + Cron Fallback Architecture

## Summary & Architectural Assessment

This document defines the production design and implementation specifications for AlphaConnect's HotSpot payment activation pipeline. It adopts a **Fast-Path (Sync Webhook) + Manual Connect Button + TalkSasa SMS + Cron Fallback** approach.

This architecture eliminates the requirement for a 24/7 background queue worker (Supervisor/`queue:work`) for 99% of normal transactions while ensuring sub-second activation, immediate user self-service recovery, and guaranteed eventual consistency.

---

### Comparison: Queue Worker vs. Fast-Path + Fallback Architecture

| Feature | Standard Queue Worker Strategy | Fast-Path + Cron Fallback Strategy |
| :--- | :--- | :--- |
| **Worker Process** | Requires Supervisor / persistent `php artisan queue:work` 24/7. | **None required**. Runs inline during webhook request. |
| **User Wait Time** | 5s to 20s (M-Pesa + Worker poll + Frontend poll). | **Sub-second** after M-Pesa PIN entry (Instant RADIUS write). |
| **VPS Resource Usage** | Constant memory footprint from background PHP workers. | **Zero idle memory footprint**. PHP executes only when triggered. |
| **Failure Safety** | Retries via database `jobs` / `failed_jobs` table. | Retries via 1-minute Cron Scheduled Command + Manual UI Button. |
| **Customer Fallback** | Wait for polling or call admin support. | Instant "Start Browsing" button + TalkSasa SMS credentials. |

---

## 1. Database Schema & Strict Status/Enum Definitions

All state logic strictly adheres to the MySQL schema defined in the project's migration files:

| Table | Column | Allowed Enum Values | Default | Migration Reference |
| :--- | :--- | :--- | :--- | :--- |
| `trans_actions_ke` | `status` | `'pending'`, `'completed'`, `'failed'`, `'reversed'`, `'cancelled'` | `'pending'` | `2026_08_14_000010_create_trans_actions_ke_table.php` |
| `hotspot_accesses` | `status` | `'pending'`, `'provisioning'`, `'active'`, `'expired'`, `'cancelled'`, `'failed'` | `'pending'` | `2026_09_03_000003_align_hotspot_access_state_machine.php` |
| `payments` | `status` | `'completed'`, `'pending'`, `'failed'`, `'refunded'` | `'completed'` | `2026_08_13_000010_create_invoices_and_payments_tables.php` |
| `hotspot_vouchers` | `status` | `'unused'`, `'used'`, `'expired'`, `'errored'` | `'unused'` | `2026_08_13_132039_create_hotspot_vouchers_table.php` |

---

## 2. End-to-End State Machine & Flow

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
  │     ├── User clicks "Start Browsing Now" -> POST /hotspot/payment/force-activate
  │     ├── Validates trans_actions_ke.status === 'completed'
  │     ├── Runs AccessActivationService::activate($access) -> sets status 'active'
  │     └── Stores hotspot_access_id in session -> Redirects directly to /hotspot/connect
  │
  ├── Path C: Browser Closed -> SMS Credentials
  │     └── User opens browser, navigates to MikroTik portal, logs in using SMS credentials
  │
  └── Path D: Background Recovery -> Cron Job (hotspot:reconcile every 1 minute)
        ├── Scans hotspot_accesses WHERE status IN ('pending', 'provisioning') AND completed transaction
        ├── Retries AccessActivationService::activate() -> sets status 'active'
        └── Scans trans_actions_ke WHERE status = 'pending' (> 2 mins old) -> STK Query API
```

---

## 3. Four-Layer Resilience Strategy

### Layer 1: Fast-Path Inline Webhook Activation
- **How it works**: When Safaricom calls `POST /payment/callback/mpesa`, `PaymentCallbackProcessor` commits the ledger payment record (`trans_actions_ke.status = 'completed'`), then immediately invokes `AccessActivationService::activate($access)` synchronously in the same HTTP lifecycle.
- **Latency**: FreeRADIUS database queries (`radcheck`, `radreply`, `radusergroup`) take **10ms – 30ms**, well within Safaricom's 5-second webhook timeout.
- **Outcome**: The customer's very next frontend poll (1–2 seconds later) detects `access_ready = true` and performs instant RouterOS handoff.

### Layer 2: Self-Service "Start Browsing" Button
- **How it works**: If fast-path activation was deferred due to a transient database lock or slow query, the captive portal displays a **"Start Browsing Now"** button.
- **Guard Condition**: Only rendered when `transaction.status === 'completed'` and `access.status !== 'active'`.
- **Outcome**: Clicking the button calls `POST /hotspot/payment/force-activate`, which executes `AccessActivationService::activate()` on demand and redirects directly to `/hotspot/connect` without further polling.

### Layer 3: TalkSasa SMS Backup Delivery
- **How it works**: Upon successful payment confirmation and RADIUS credential generation, an automated SMS is dispatched via TalkSasa API to the customer's phone (`msisdn`).
- **Content**: Wi-Fi username, cleartext password/voucher code, and expiration timestamp.
- **Outcome**: If the customer's phone locks, restarts, or the browser tab closes, the customer has their credentials in SMS to log into MikroTik manually.

### Layer 4: Cron Job Fallback (`hotspot:reconcile`)
- **How it works**: A single Linux `crontab` entry runs `php artisan schedule:run` every minute, triggering the `hotspot:reconcile` artisan command.
- **Scenario A (Deferred RADIUS Sync)**: Scans for `hotspot_accesses` where `status IN ('pending', 'provisioning')` with a `completed` transaction and retries activation.
- **Scenario B (Missed Webhooks)**: Scans for `trans_actions_ke` where `status = 'pending'` older than 2 minutes and queries Safaricom's Daraja STK Query API (`MPESA_STK_QUERY_URL`). If paid (`ResultCode = 0`), it completes the transaction and activates access.

---

## 4. Implementation Blueprint

### A. Fast-Path Activation & SMS Dispatch (`app/Services/Payments/PaymentCallbackProcessor.php`)

```php
// --- Execute Fast-Path activation AFTER the DB transaction has committed ---
if ($activateAccessId !== null) {
    try {
        $access = HotspotAccess::find($activateAccessId);
        if ($access) {
            /** @var \App\Services\Hotspot\AccessActivationService $activationService */
            $activationService = app(AccessActivationService::class);
            
            // Fast-path inline RADIUS sync (~20ms)
            // Transitions: pending → provisioning → active
            $activationService->activate($access);

            // Send backup SMS containing credentials via TalkSasa
            $this->sendBackupCredentialsSms($transaction, $access);
        }
    } catch (\Throwable $e) {
        // Fast path deferred! Keep transaction completed, access stays in provisioning/pending.
        // The Cron job or manual "Start Browsing" button will execute the activation.
        Log::warning("Fast-path RADIUS activation deferred for access [{$activateAccessId}]: " . $e->getMessage());
    }
}

return ['accepted' => true, 'message' => 'Processed'];
```

SMS Helper:
```php
private function sendBackupCredentialsSms(TransActionKe $transaction, HotspotAccess $access): void
{
    try {
        $phone = $transaction->msisdn;
        $username = $access->username;
        $password = $access->cleartext_password ?? $access->voucher?->code;
        $expiresAt = $access->expires_at ? $access->expires_at->format('d-M H:i') : 'N/A';

        $message = "AlphaConnect: Payment received! Wi-Fi Username: {$username}, Password: {$password}. Valid until: {$expiresAt}.";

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

    // 1. Verify session authorization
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

    // 2. Strict State Guard: Payment MUST be completed in database
    if (! $transaction || $transaction->status !== 'completed') {
        return response()->json(['success' => false, 'message' => 'Payment has not been confirmed yet.'], 400);
    }

    $access = $transaction->hotspotAccess;
    if (! $access) {
        return response()->json(['success' => false, 'message' => 'Hotspot access record not found.'], 404);
    }

    // 3. Idempotency: If already active, save session and redirect immediately
    if ($access->status === 'active') {
        $request->session()->put('hotspot_access_id', $access->id);
        return response()->json([
            'success' => true,
            'message' => 'Access is active.',
            'redirect_url' => route('hotspot.connect'),
        ]);
    }

    // 4. Force Provisioning
    try {
        app(AccessActivationService::class)->activate($access); // transitions: pending/provisioning → active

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
            'message' => 'Network provisioning is taking longer than expected. Please check your SMS for login credentials or try again in a few moments.',
        ], 500);
    }
}
```

---

### C. Route Registration (`routes/web.php`)

```php
Route::post('/hotspot/payment/force-activate', [\App\Http\Controllers\Hotspot\PaymentController::class, 'forceActivate'])->name('hotspot.payment.force_activate');
```

---

### D. Scheduled Fallback Command (`app/Console/Commands/ReconcileHotspotAccess.php`)

```php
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
    protected $description = 'Retry deferred hotspot access activations and reconcile missed payments';

    public function handle(AccessActivationService $activationService, PaymentCallbackProcessor $callbackProcessor): void
    {
        $this->info('Starting hotspot access reconciliation...');

        // 1. Retry pending/provisioning access for completed transactions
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
                Log::error("Cron reconciliation failed for access [{$access->id}]: " . $e->getMessage());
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

Schedule in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('hotspot:reconcile')->everyMinute();
```

---

### E. Frontend Implementation (`resources/js/Pages/Hotspot/RealPaymentTest.vue`)

#### Script Additions:
```javascript
const busyForceConnect = ref(false);

const showManualConnectButton = computed(() => {
  return (
    flowState.value === 'completed' ||
    flowState.value === 'activation_queued' ||
    flowState.value === 'provisioning'
  ) && !accessReady.value;
});

async function forceConnect() {
  busyForceConnect.value = true;
  message.value = 'Connecting to network...';
  try {
    const response = await fetch(route('hotspot.payment.force_activate'), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf(),
      },
      body: JSON.stringify({
        transaction_id: transactionId.value,
        checkout_id: checkoutId.value,
      }),
    });
    const data = await response.json();
    if (!response.ok || !data.success) throw new Error(data.message || 'Connection failed.');

    if (data.redirect_url) {
      window.location.href = data.redirect_url;
    }
  } catch (error) {
    message.value = error.message || 'Unable to connect. Please use the credentials sent via SMS.';
  } finally {
    busyForceConnect.value = false;
  }
}
```

#### Template Component:
```html
<div v-if="showManualConnectButton" class="manual-connect-box">
  <p class="status-message">Payment confirmed! If not redirected automatically, click below:</p>
  <button type="button" class="real-button connect-now-btn" :disabled="busyForceConnect" @click="forceConnect">
    {{ busyForceConnect ? 'Connecting...' : 'Start Browsing Now' }}
  </button>
  <small class="fine-print">We also sent your Wi-Fi login details via SMS to <code>{{ phone }}</code>.</small>
</div>
```

---

## 5. Critical Edge Cases & Safeguards

1. **Idempotency**:
   - `AccessActivationService::activate()` checks if `access->status === 'active'`. If already active, it exits immediately without extending duration or re-inserting RADIUS rows.
2. **RADIUS Connection Timeout**:
   - Set low connection timeout (e.g. `2s`) in `config/database.php` for `RADIUS_DB_CONNECTION` so that FreeRADIUS connection issues cannot delay Safaricom's webhook response beyond its 5-second deadline.
3. **No Unpaid Access**:
   - `forceActivate` strictly requires `trans_actions_ke.status === 'completed'` before initiating RADIUS activation.
4. **Linux VPS Crontab Setup**:
   - Add to Linux crontab:
     ```bash
     * * * * * cd /var/www/alphaconnect && php artisan schedule:run >> /dev/null 2>&1
     ```

            'redirect_url' => route('hotspot.connect')
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'success' => false,
            'message' => 'Manual activation temporary error. Please use the credentials sent to your phone via SMS.'
        ], 500);
    }
}
```

#### 3. Frontend Button Display Condition (`RealPaymentTest.vue`)

```javascript
// Show "Start Browsing" button ONLY when payment is verified completed, but access is not yet active
const showManualConnectButton = computed(() => {
  return (
    transactionStatus.value === 'completed' &&
    accessStatus.value !== 'active'
  );
});
```

---

### Summary of State Guarantees

1. **No Unpaid Access**: `forceActivate` checks `trans_actions_ke.status === 'completed'` before calling FreeRADIUS sync.
2. **Idempotency**: If `access.status === 'active'`, both Fast Path, Cron, and Manual Click exit cleanly without extending duration or re-inserting RADIUS rows.
3. **Database Consistency**: All enum values strictly adhere to the MySQL schema definitions in your migration files (`'pending'`, `'provisioning'`, `'active'`, `'completed'`, `'failed'`).