# AlphaConnect — Post-Callback Connection Logic & Lifecycle Architecture

> **Historical reference — do not use as the current implementation contract.** This
> document contains stale route names, callback/queue descriptions, and code excerpts
> that no longer match the source. The current M-Pesa activation path settles payment
> and attempts RADIUS provisioning inline after commit; scheduled
> `hotspot:reconcile` is the deferred retry path. For current behavior, see
> [Payment Activation and RouterOS Connection Architecture](./Payment%20Activation%20and%20RouterOS%20Connection%20Architecture.md),
> [hotspot sequence](./hotspot%20sequence.md), and
> [What is passed in session and pay](./What%20is%20passed%20in%20session%20and%20pay.md).

After a successful payment callback, a tightly coordinated sequence spans **Business Logic**, **Database Logic**, and the **MikroTik RouterOS Network Gatekeeper**.

Below is the complete walkthrough with **exact code snippets, file paths, and architectural mapping**, followed by a web-informed analysis of how and why the client transitions to having active internet access.

---

### The Complete End-to-End Flow at a Glance

```mermaid
---
id: 35834014-7b7e-409b-9fe8-66603a51d0aa
---
sequenceDiagram
    autonumber
    participant Safaricom as Safaricom Daraja
    participant CC as CallbackController
    participant PCP as PaymentCallbackProcessor
    participant AppDB as MySQL (App DB)
    participant Worker as ActivateHotspotAccess (Queue)
    participant EAS as AccessActivationService
    participant RadSync as HotspotRadiusSyncService
    participant RadDB as MySQL (FreeRADIUS DB)
    participant Browser as Client Device Browser
    participant ConnCtrl as ConnectController
    participant Router as MikroTik RouterOS

    Safaricom->>CC: POST /api/v1/payments/callbacks/daraja (STK Callback JSON)
    CC->>PCP: process(payload)
    Note over PCP,AppDB: 1. Business & DB Logics (Atomicity & Pessimistic Locks)
    PCP->>AppDB: Lock TransActionKe (lockForUpdate)
    PCP->>AppDB: Validate Receipt, Deduplicate, Verify Plan Price
    PCP->>AppDB: Update TransActionKe (completed), Create Payment ledger, Create HotspotAccess (pending)
    PCP-->>Worker: Dispatch ActivateHotspotAccess(accessId) (After Commit)
    CC-->>Safaricom: HTTP 200 { ResultCode: 0, ResultDesc: "Accepted" }

    Note over Worker,RadDB: 2. Entitlement Provisioning & AAA Sync
    Worker->>EAS: activate(HotspotAccess)
    EAS->>EAS: Calculate starts_at & expires_at from Plan duration
    EAS->>RadSync: sync(HotspotAccess)
    RadSync->>RadDB: INSERT Cleartext-Password into radcheck
    RadSync->>RadDB: INSERT Session-Timeout & Mikrotik-Rate-Limit into radreply
    RadSync->>RadDB: INSERT plan group into radusergroup
    EAS->>AppDB: Update HotspotAccess status = 'active'

    Note over Browser,Router: 3. Polling, Servlet Handoff & Internet Access
    Browser->>Browser: Polling /hotspot/payment/check-status
    Browser->>ConnCtrl: GET /hotspot/connect (when access_ready=true)
    ConnCtrl-->>Browser: Render connect_handoff.blade.php (with CHAP MD5 auto-submit form)
    Browser->>Router: POST $(link-login-only) [username, password/CHAP-hash]
    Router->>RadDB: RADIUS Access-Request (UDP 1812)
    RadDB-->>Router: RADIUS Access-Accept (Session-Timeout, Mikrotik-Rate-Limit)
    Router->>Router: Remove captive firewall drop rules, and bind client IP/MAC to active session
    Router-->>Browser: Redirect to Destination URL (Internet Access Granted!)
```

---

## 1. Business Logic

The business logic ensures financial integrity, prevents fraud/replay attacks, establishes customer records, and calculates time entitlements.

### 1.1 Fast Webhook Ingestion & Decoupling
* **File**: [`CallbackController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Payment/CallbackController.php#L28-L68)
* **Logic**: Safaricom requires an immediate HTTP 200 acknowledgment. The controller validates payload structure before touching the database and offloads heavy work.

```php
// File: app/Http/Controllers/Payment/CallbackController.php
public function darajaCallback(Request $request): JsonResponse
{
    $payload = $request->json()->all() ?: (json_decode($request->getContent(), true) ?: []);
    $checkoutId = $payload['Body']['stkCallback']['CheckoutRequestID'] ?? null;

    if (empty($checkoutId)) {
        return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid payload structure'], 200);
    }

    try {
        $this->callbackProcessor->process($payload);
    } catch (\Throwable $e) {
        Log::error("Callback processing exception for CheckoutID [{$checkoutId}]: " . $e->getMessage());
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted'], 200);
    }

    return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted'], 200);
}
```

### 1.2 Fraud Prevention & Financial Checks
* **File**: [`PaymentCallbackProcessor.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Payments/PaymentCallbackProcessor.php#L77-L145)
* **Logic**:
  1. **Receipt Validation**: Rejects any callback missing a valid `MpesaReceiptNumber`.
  2. **Duplicate Receipt Check**: Rejects replay attacks if the receipt already exists in `payments` or `transactions_ke`.
  3. **Authoritative Price Reload**: Prevents client-side price tampering by reloading the authoritative plan price from the database and asserting `$amountPaid >= $expectedAmount`.

```php
// File: app/Services/Payments/PaymentCallbackProcessor.php
// Validation 1: Receipt must exist
if (empty($receipt)) {
    $transaction->status = 'failed';
    $transaction->provider_result_desc = 'Missing MpesaReceiptNumber';
    $transaction->save();
    return;
}

// Validation 2: Duplicate receipt detection
$duplicateExists = Payment::where('mpesa_receipt_number', $receipt)->exists()
    || TransActionKe::where('mpesa_receipt_number', $receipt)
        ->where('id', '!=', $transaction->id)
        ->exists();

if ($duplicateExists) {
    $transaction->status = 'failed';
    $transaction->provider_result_desc = "Duplicate receipt [{$receipt}]";
    $transaction->save();
    return;
}

// Validation 4: Reload authoritative plan price and compare
$expectedAmount = (float) $transaction->trans_amount;
if ($transaction->plan_id) {
    $plan = Plan::where('id', $transaction->plan_id)
        ->where('tenant_id', $transaction->tenant_id)
        ->where('status', 'active')
        ->first();
    if ($plan) {
        $expectedAmount = (float) $plan->price;
    }
}

if ($amountPaid < $expectedAmount) {
    $transaction->status = 'failed';
    $transaction->provider_result_desc = "Underpayment: expected {$expectedAmount}, received {$amountPaid}";
    $transaction->save();
    return;
}
```

### 1.3 Package Time Calculation & Expiration Engine
* **Files**: 
  - Model: [`Plan.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Models/Plan.php#L116-L133)
  - Service: [`AccessActivationService.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Hotspot/AccessActivationService.php#L26-L58)
  - Controller: [`VoucherController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Network/Controllers/VoucherController.php#L111-L127)

#### How Package Time is Calculated
Packages define access duration using two database fields:
1. `billing_cycle`: `'hourly' | 'daily' | 'weekly' | 'monthly' | 'custom'`
2. `duration_hours`: optional/nullable integer for custom or explicit durations.

> [!WARNING]
> **Deficiency Found & Fixed**:
> Previously, `AccessActivationService` and `VoucherController` evaluated plan duration as:
> `($plan->duration_hours ?? 24) * 60`
> This caused severe errors whenever an administrator created standard plans without typing an explicit `duration_hours` value:
> - A **Weekly** plan (`billing_cycle = 'weekly'`) defaulted to **24 hours** (1 day) instead of 7 days (168 hours = 10,080 minutes).
> - A **Monthly** plan (`billing_cycle = 'monthly'`) defaulted to **24 hours** instead of 30 days (720 hours = 43,200 minutes).
> - An **Hourly** plan (`billing_cycle = 'hourly'`) defaulted to **24 hours** instead of 1 hour (60 minutes).

#### The Standardized Solution: `Plan::duration_minutes`
Duration calculation is now centralized inside the `Plan` model as an authoritative accessor:

```php
// File: app/Models/Plan.php
public function getDurationMinutesAttribute(): int
{
    // 1. If explicit duration_hours is configured, it takes precedence
    if (! empty($this->duration_hours) && $this->duration_hours > 0) {
        return (int) ($this->duration_hours * 60);
    }

    // 2. Otherwise, resolve from commercial billing_cycle definition
    return match ($this->billing_cycle) {
        'hourly'  => 60,                // 1 hour = 60 min
        'daily'   => 24 * 60,           // 1 day = 1,440 min
        'weekly'  => 7 * 24 * 60,       // 7 days = 10,080 min
        'monthly' => 30 * 24 * 60,      // 30 days = 43,200 min
        default   => 24 * 60,           // 24 hours fallback
    };
}
```

#### Access Activation Implementation
During activation, `AccessActivationService` sets `starts_at` and computes `expires_at`:

```php
// File: app/Services/Hotspot/AccessActivationService.php
public function activate(HotspotAccess $access): array
{
    $now = Carbon::now();
    $access->refresh();

    $access->starts_at = $access->starts_at ?: $now;

    // Calculate expiration: Plan takes precedence, Voucher as fallback
    if (! $access->expires_at) {
        $durationMinutes = 1440; // 24h fallback

        if ($access->plan) {
            $durationMinutes = $access->plan->duration_minutes;
        } elseif ($access->voucher && $access->voucher->duration_minutes) {
            $durationMinutes = (int) $access->voucher->duration_minutes;
        }

        $access->expires_at = (clone $access->starts_at)->addMinutes($durationMinutes);
    }

    // Transition to 'provisioning'
    $access->status = 'provisioning';
    $access->save();

    // Synchronize to FreeRADIUS SQL (throws RuntimeException on failure)
    $this->radiusSync->sync($access);

    // Transition to 'active' ONLY after RADIUS confirms
    $access->status = 'active';
    $access->save();

    return ['success' => true, 'status' => 'active'];
}
```

#### Dynamic FreeRADIUS `Session-Timeout` Mapping
Once `expires_at` is set on `HotspotAccess`, `HotspotRadiusSyncService` converts the remaining time into seconds for MikroTik RouterOS:

```php
// File: app/Services/Radius/HotspotRadiusSyncService.php
if ($access->expires_at) {
    $secondsRemaining = max(0, (int) Carbon::now()->diffInSeconds($access->expires_at, false));
    $replies[] = [
        'attribute' => 'Session-Timeout',
        'op' => ':=',
        'value' => (string) $secondsRemaining,
    ];
}
```
* **Weekly package (168h)**: Injects `Session-Timeout := 604800` into `radreply`.
* **Daily package (24h)**: Injects `Session-Timeout := 86400` into `radreply`.
* **Hourly package (1h)**: Injects `Session-Timeout := 3600` into `radreply`.

---

## 2. Database Logics

AlphaConnect enforces a strict two-database separation: the **Application Database** (MySQL tenant-scoped tables) and the **FreeRADIUS Database** (AAA authentication tables).

### 2.1 Application DB: Atomicity & Pessimistic Locking
* **File**: [`PaymentCallbackProcessor.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Payments/PaymentCallbackProcessor.php#L46-L233)
* **Logic**:
  - `DB::transaction()` guarantees all tables update together or roll back.
  - `lockForUpdate()` prevents race conditions if Safaricom fires duplicate concurrent webhook notifications.

```php
// File: app/Services/Payments/PaymentCallbackProcessor.php
DB::transaction(function () use (...) {
    // 1. Fetch and lock transaction
    $transaction = TransActionKe::where('checkout_request_id', $checkoutRequestId)
        ->lockForUpdate()
        ->first();

    // 2. Resolve/Create Customer (tenant-scoped)
    $customer = Customer::firstOrCreate(
        ['tenant_id' => $transaction->tenant_id, 'phone' => $phone],
        [...]
    );

    // 3. Mark TransActionKe completed
    $transaction->status = 'completed';
    $transaction->mpesa_receipt_number = $receipt;
    $transaction->save();

    // 4. Create immutable Payment audit record
    Payment::create([
        'tenant_id' => $transaction->tenant_id,
        'customer_id' => $customerId,
        'amount' => $amountPaid,
        'mpesa_receipt_number' => $receipt,
        'status' => 'completed',
        'paid_at' => $transTime,
        'transaction_id' => $transaction->id,
    ]);

    // 5. Create or update HotspotAccess in 'pending' state
    $access = HotspotAccess::firstOrCreate(
        ['transaction_id' => $transaction->id],
        ['status' => 'pending', 'tenant_id' => $transaction->tenant_id, ...]
    );
    $activateAccessId = $access->id;
});

// 6. RADIUS work dispatched AFTER commit
if ($activateAccessId !== null) {
    ActivateHotspotAccess::dispatch($activateAccessId);
}
```

### 2.2 FreeRADIUS DB: SQL Sync for AAA
* **File**: [`HotspotRadiusSyncService.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Radius/HotspotRadiusSyncService.php#L23-L76)
* **Logic**: Writes directly to the `radius` connection across three tables:
  1. `radcheck`: Stores the password as `Cleartext-Password` (allowing MikroTik to authenticate via both PAP and CHAP).
  2. `radreply`: Injects `Session-Timeout` (in seconds) and `Mikrotik-Rate-Limit` (bandwidth rate limit from the plan).
  3. `radusergroup`: Binds user to group `plan_{id}`.

```php
// File: app/Services/Radius/HotspotRadiusSyncService.php
$radius = DB::connection('radius');

// 1. radcheck: Set per-user Cleartext-Password
$radius->table('radcheck')->updateOrInsert(
    ['username' => $username, 'attribute' => 'Cleartext-Password'],
    ['op' => ':=', 'value' => $password]
);

// 2. radreply: Session-Timeout and Bandwidth limit
$radius->table('radreply')
    ->where('username', $username)
    ->whereIn('attribute', ['Session-Timeout', 'Mikrotik-Rate-Limit'])
    ->delete();

foreach ($replies as $r) {
    $radius->table('radreply')->insert([
        'username' => $username,
        'attribute' => $r['attribute'],
        'op' => $r['op'],
        'value' => $r['value'],
    ]);
}

// 3. radusergroup: Map user to plan group
$radius->table('radusergroup')->updateOrInsert(
    ['username' => $username],
    ['groupname' => 'plan_' . ($access->plan_id ?? 'default'), 'priority' => 1]
);
```

---

## 3. The Native API and Access to Internet

### 3.1 Architectural Reality: Can the Native API Log In the User Directly?
In MikroTik RouterOS:
* `/ip/hotspot/active` is an **operational state table**, not a provisioning endpoint.
* You **cannot** simply call an API command like `/ip/hotspot/active/add` to log someone in. RouterOS's HotSpot kernel module requires an actual login challenge handshake to associate the client's physical MAC, IP, ARP entry, interface, and dynamic NAT rules.

### 3.2 What the Native API (EvilFreelancer) Is Used For in AlphaConnect
The EvilFreelancer RouterOS Native API is used for:
1. **Inspecting Live Active Sessions**:
   * **File**: [`HotspotSessionService.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/RouterOs/HotspotSessionService.php#L28-L40)
   ```php
   // File: app/Services/RouterOs/HotspotSessionService.php
   public function list(HotspotSite $site): array
   {
       $client = $this->client($site);
       $query = new Query('/ip/hotspot/active/print');
       if (! empty($site->hotspot_server_name)) {
           $query->where('server', $site->hotspot_server_name);
       }
       return $client->query($query)->read();
   }
   ```
2. **Kicking / Terminating Sessions**:
   * **File**: [`HotspotSessionService.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/RouterOs/HotspotSessionService.php#L71-L94)
   ```php
   $client->query(
       (new Query('/ip/hotspot/active/remove'))->equal('.id', $sessionId)
   )->read();
   ```
3. **Automated Server Profile Inspection & Maintenance**:
   * **File**: [`HotspotProfileService.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/RouterOs/HotspotProfileService.php#L24-L65)

---

### 3.3 How the User Actually Gets Internet: The Handshake Sequence

Because the Native API cannot initiate a HotSpot session from the outside, the system uses the **Captive Portal Auto-Submit Handshake** (the industry-standard mechanism for MikroTik HotSpots).

#### Step A: Browser Polling
While the payment is processing, the user's browser polls `checkStatus`:
* **File**: [`PaymentController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/PaymentController.php#L249-L263)
```php
// File: app/Http/Controllers/Hotspot/PaymentController.php
$access = $transaction->hotspotAccess;
$isReady = ($transaction->status === 'completed' && $access && $access->status === 'active');

if ($isReady && $access) {
    $request->session()->put('hotspot_access_id', $access->id);
}

return response()->json([
    'success' => true,
    'status' => $transaction->status,
    'access_status' => $access ? $access->status : null,
    'access_ready' => $isReady,
]);
```
When `access_ready` is `true`, JavaScript redirects the browser to `GET /hotspot/connect`.

#### Step B: Preparing the Router Handshake
* **File**: [`ConnectController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/ConnectController.php#L61-L102)
* **Logic**: Decrypts the stored password, reads the original RouterOS servlet URL (`link_login_only`), and passes the CHAP challenge attributes.

```php
// File: app/Http/Controllers/Hotspot/ConnectController.php
$password = Crypt::decryptString($access->encrypted_radius_password);
$loginLink = $context['link_login_only']; // e.g. http://10.0.0.1/login

return view('hotspot.portal.connect_handoff', [
    'loginLink' => $loginLink,
    'username' => $access->username,
    'password' => $password,
    'dst' => $context['dst'] ?? 'https://www.google.com',
    'chapId' => $context['chap_id'] ?? null,
    'chapChallenge' => $context['chap_challenge'] ?? null,
]);
```

#### Step C: Auto-Submitting to MikroTik's Servlet
* **File**: [`connect_handoff.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/portal/connect_handoff.blade.php#L66-L139)
* **Logic**: If the router uses `http-chap`, JavaScript hashes `hexMD5(chapId + rawPassword + chapChallenge)`. If `http-pap`, it sends cleartext. The form auto-submits directly to `http://<router-ip>/login`.

```html
<!-- File: resources/views/hotspot/portal/connect_handoff.blade.php -->
<form id="loginForm" method="POST" action="{{ $loginLink }}">
    <input type="hidden" id="usernameField" name="username" value="{{ $username }}">
    <input type="hidden" id="passwordField" name="password" value="{{ $password }}">
    <input type="hidden" name="dst" value="{{ $dst }}">
    <input type="hidden" name="popup" value="true">
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var chapId = @json($chapId ?? '');
    var chapChallenge = @json($chapChallenge ?? '');
    var passwordField = document.getElementById('passwordField');

    if (chapId && chapChallenge) {
        // Compute RouterOS CHAP MD5 response
        passwordField.value = hexMD5(chapId + passwordField.value + chapChallenge);
    }

    setTimeout(function() {
        document.getElementById('loginForm').submit();
    }, 600);
});
</script>
```

#### Step D: RouterOS & FreeRADIUS Finalize the Connection
1. **MikroTik Servlet Receives POST**: The router receives the credentials from the client device at `$(link-login-only)`.
2. **RADIUS Query**: MikroTik sends a standard `Access-Request` to FreeRADIUS on UDP port 1812.
3. **FreeRADIUS Match**: FreeRADIUS looks up `radcheck` for `Cleartext-Password`, validates the CHAP hash, and returns `Access-Accept` with `Session-Timeout` and `Mikrotik-Rate-Limit`.
4. **Firewall Gate Opens**: MikroTik moves the client's MAC/IP from the captive portal drop filter into the authorized NAT chain and queues bandwidth limits.
5. **Redirect**: RouterOS serves `alogin.html` and forwards the browser to the original destination URL (`$dst`). **The client now has unrestricted internet access.**

---

### Comparison Summary

| Dimension | In AlphaConnect Codebase | Industry Standard Pattern | Match? |
|---|---|---|---|
| **Webhook Processing** | Fast structural 200 acknowledgment; background activation via `ActivateHotspotAccess` | Asynchronous worker decoupled from webhook payload | ✅ **100% Match** |
| **Payment Validation** | Pessimistic DB locking, receipt uniqueness check, authoritative DB price comparison | Idempotent transaction locking & server-side pricing | ✅ **100% Match** |
| **User Authorization** | Writes per-user credentials & limits to FreeRADIUS (`radcheck`, `radreply`) | SQL-backed RADIUS AAA | ✅ **100% Match** |
| **Internet Access Delivery** | Browser auto-POST to RouterOS `$(link-login-only)` with dynamic CHAP/PAP adaptation | MikroTik Captive Servlet Handoff | ✅ **100% Match** |
| **Native API Role** | Router profiling, session monitoring (`/ip/hotspot/active/print`), and forced disconnects | Operational control plane (not session initiator) | ✅ **100% Match** |

---

## 4. Database Status Lifecycles, Triggers & Network Actions

### 4.1 State Machine Overview

```mermaid
stateDiagram-v2
    [*] --> TransPending: User Initiates STK Push
    TransPending --> TransCompleted: Daraja Callback (ResultCode 0, Verified)
    TransPending --> TransFailed: Underpayment / Duplicate / Fraud
    TransPending --> TransCancelled: User Cancelled PIN (1032 / 1037)

    [*] --> AccessPending: Transaction Initialized
    AccessPending --> AccessProvisioning: ActivateHotspotAccess Job Dispatched
    AccessProvisioning --> AccessActive: FreeRADIUS SQL Sync Confirmed
    AccessProvisioning --> AccessFailed: Max Queue Retries Exhausted
    AccessPending --> AccessFailed: Transaction Failed / Cancelled

    AccessActive --> RouterActive: Browser Auto-POST $(link-login-only)
    RouterActive --> RouterEvicted: Session-Timeout Reached (NAT Closed)
    RouterActive --> RouterKicked: Admin Disconnect via Native API
    AccessActive --> AccessExpired: Expiration Worker / Session Closed
```

---

### 4.2 Comprehensive Trigger & Action Matrix

| Entity | Transition | Trigger Event | Database Mutations & Locks | Network & System Actions |
|---|---|---|---|---|
| **`TransActionKe`** | `None` &rarr; `pending` | `POST /hotspot/payment/initiate` from captive portal | `DB::transaction()` inserts row into `trans_actions_ke` with UUID `trans_id`, `plan_id`, `site_id`, `status='pending'` | Dispatches Safaricom Daraja STK Push via HTTP. Stores `hotspot_auth_purchase_{checkoutId}` in session for authorized polling. |
| **`HotspotAccess`** | `None` &rarr; `pending` | Same transaction initiation | Inserts row into `hotspot_accesses` with `status='pending'`, linked via `transaction_id` and `plan_id` | Reserved entitlement token waiting for payment confirmation. |
| **`TransActionKe`** | `pending` &rarr; `completed` | Safaricom Webhook `POST /api/v1/payments/callbacks/daraja` (ResultCode: 0) | `lockForUpdate()` on `TransActionKe`. Validates receipt uniqueness and reloaded plan price. Sets `status='completed'`, sets `mpesa_receipt_number`, records `trans_amount` and `trans_time`. | Immediately acknowledges Daraja with HTTP 200 `{ ResultCode: 0, ResultDesc: "Accepted" }`. Commits DB transaction. |
| **`Payment`** | `None` &rarr; `completed` | Inside same callback DB transaction | Atomically inserts permanent audit record into `payments` table with `status='completed'` and tenant scoping | Financial ledger committed and immutable for billing audit. |
| **Queue Worker** | `pending` &rarr; `dispatched` | Callback DB transaction commits | None (Queue transport) | Dispatches `ActivateHotspotAccess(accessId)` onto Laravel background queue worker. |
| **`HotspotAccess`** | `pending` &rarr; `provisioning` | `ActivateHotspotAccess` job execution (`handle()`) | Calculates `starts_at = now()` and authoritative `expires_at = starts_at + plan.duration_minutes`. Sets `status='provisioning'`. | Prepares per-user credentials and session parameters. |
| **FreeRADIUS Tables** (`radcheck`, `radreply`, `radusergroup`) | `None` &rarr; `Synchronized` | Called by `AccessActivationService::activate()` | Direct writes to `DB::connection('radius')`: <br>1. `radcheck`: Inserts `Cleartext-Password` <br>2. `radreply`: Inserts `Session-Timeout := diffInSeconds` & `Mikrotik-Rate-Limit` <br>3. `radusergroup`: Binds to `plan_{id}` | AAA database is now armed. RouterOS can authenticate this user immediately over UDP 1812. |
| **`HotspotAccess`** | `provisioning` &rarr; `active` | FreeRADIUS connection and insert confirmed | Updates `hotspot_accesses.status = 'active'` | Unlocks portal state. Client polling will now detect `access_ready = true`. |
| **Client Portal** | Polling &rarr; Handoff | `GET /hotspot/payment/check-status` detects `status='completed'` & `access_status='active'` | Sets `session('hotspot_access_id', $access->id)` | Browser JavaScript executes client-side redirect: `window.location.href = '/hotspot/connect'`. |
| **Client Device & Router** | `connect` &rarr; Form Submit | `GET /hotspot/connect` loaded by browser | Decrypts RADIUS password from application DB; passes CHAP challenge from session to view | `connect_handoff.blade.php` calculates `hexMD5(chapId + password + chapChallenge)` and auto-submits POST to `http://<router-ip>/login`. |
| **RouterOS HotSpot** | Unauthenticated &rarr; Active Session | Router receives POST at `$(link-login-only)` | None in Laravel DB; RouterOS registers active session in RAM | Router sends RADIUS `Access-Request` to FreeRADIUS &rarr; receives `Access-Accept` with `Session-Timeout` & rate limit &rarr; binds client IP/MAC in firewall NAT &rarr; redirects client to `$dst`. **Internet is active.** |
| **RouterOS Live Session** | Active &rarr; Evicted | `Session-Timeout` countdown reaches 0 on MikroTik RouterOS | RouterOS removes dynamic binding from `/ip/hotspot/active` | Firewall drop rules re-engage on router. Subsequent client web requests are intercepted back to captive portal. |
| **RouterOS Live Session** | Active &rarr; Terminated | Admin kicks user via `HotspotSessionService::disconnect()` | None in DB (operational session state) | RouterOS Native API command `(new Query('/ip/hotspot/active/remove'))->equal('.id', $sessionId)` executed via EvilFreelancer client. User is disconnected immediately. |
| **`TransActionKe`** | `pending` &rarr; `cancelled` / `failed` | Daraja Webhook returns ResultCode != 0 (e.g. 1032 cancelled, 1037 timeout, or underpayment) | Sets `trans_actions_ke.status = 'cancelled'` or `'failed'` with error description in `provider_result_desc` | Associated `HotspotAccess` status set to `'failed'`. No RADIUS records written. Client polling informs user of cancellation. |
| **`HotspotVoucher`** | `available` &rarr; `used` | Voucher redeemed on captive portal (`POST /hotspot/redeem`) | `HotspotVoucher::where('code', $code)->update(['status' => 'used', 'used_at' => now(), ...])` | Creates `HotspotAccess` record directly with voucher's `duration_minutes`. Triggers immediate RADIUS sync and connect handoff. |