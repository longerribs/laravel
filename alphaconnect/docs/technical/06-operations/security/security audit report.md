# Comprehensive System Architecture, Security, and Reliability Review

> **Historical review note:** This is a point-in-time static audit. SEC-03's original registration exploit description below is historical; the registration and first-tenant fallback paths it identified were subsequently changed. The broader tenant-isolation findings in this report remain separate and are not resolved by onboarding changes.

**System:** AlphaConnect Multi-Tenant ISP Management, PPPoE & Captive Portal Platform  
**Target Codebase:** `c:\xammp\htdocs\laravel\alphaconnect`  
**Review Type:** Deep Architecture, Security, Reliability, Concurrency, and Payment Gateway Audit  
**Status:** Completed (Static Source Code Inspection)  

---

## Executive Summary

AlphaConnect is designed as a hybrid ISP management, FreeRADIUS AAA, MikroTik RouterOS orchestration, and captive portal billing platform. It integrates Safaricom Daraja M-Pesa mobile money payments, SMS bulk messaging via TalkSasa, FreeRADIUS MySQL AAA tables, and multi-tenant billing models.

A comprehensive, end-to-end trace of workflows across controllers, services, repositories, database schemas, scheduled commands, and external integrations revealed severe architectural, security, and financial integrity vulnerabilities. The system exhibits fundamental flaws in payment callback verification, multi-tenant data isolation, credential handling, distributed transaction atomicity, and scheduled batch processing.

### Critical Risk Summary:
1. **Financial Integrity & Payment Fraud:** Webhook callbacks from payment gateways (M-Pesa STK Push and SMS Top-Up) are unauthenticated and lack digital signature verification, IP whitelisting, and authoritative transaction confirmation. Any attacker can forge callbacks using predictable or leaked correlation IDs to obtain free hotspot access, replenish SMS credit wallets, or mark SaaS licensing invoices as paid.
2. **Multi-Tenant Isolation:** Multi-tenancy remains inconsistently implemented in parts of the application. The historical public-registration path that could inherit Tenant 1 has been mitigated on the registration, license-middleware, and dashboard paths (see SEC-03). Other administrative endpoints have documented unscoped queries or authorization gaps; the separate SEC-07 finding remains open and requires continued remediation.
3. **Authentication Bypass & Credential Disclosure:** Captive portal quick-connect and cookie auto-connect features contain critical logic defects. An unencrypted cookie fallback allows attackers to forge JSON payloads and hijack active subscriber accounts. The `/hotspot/connect` endpoint exposes decrypted cleartext FreeRADIUS passwords directly in the client HTML response without verifying tenant or session ownership.
4. **Data Integrity & Distributed Concurrency Defects:** Operations across distinct database connections (the primary Laravel application database and the FreeRADIUS database) mismanage transaction boundaries (`DB::beginTransaction()` is called on the default connection instead of the `radius` connection). Furthermore, queries attempt cross-database SQL joins across disparate connection drivers, resulting in fatal runtime exceptions.

---

### Severity Legend
| Badge | Severity Level | Operational Impact | Recommended Resolution SLA |
| :--- | :--- | :--- | :--- |
| ![Very High](https://img.shields.io/badge/Severity-Very%20High%20%2F%20Critical-red?style=flat-square) | **Very High / Critical** | Direct payment fraud, unauthenticated FreeRADIUS provisioning, cross-tenant takeover | Fix immediately (24–48 hours) |
| ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) | **High** | Session hijacking, cross-database crashes, premature voucher expiration | Fix within 1–2 weeks |
| ![Medium](https://img.shields.io/badge/Severity-Medium-yellow?style=flat-square) | **Medium** | HTTP 504 timeouts, cron memory exhaustion, invoice ID collisions | Fix within 2–4 weeks |
| ![Low](https://img.shields.io/badge/Severity-Low-blue?style=flat-square) | **Low** | Synthetic mock session fallbacks, reporting discrepancies | Routine maintenance cycle |

## Findings Table of Contents

| Finding ID | Title | Severity | Status | Category |
| :--- | :--- | :--- | :--- | :--- |
| **SEC-01** | Unauthenticated, Unsigned M-Pesa Callback Endpoint Allows Arbitrary Free Internet Provisioning | ![Very High](https://img.shields.io/badge/Very%20High-red?style=flat-square) | Confirmed Vulnerability | Payment Security |
| **SEC-02** | Unauthenticated SMS Top-Up Callback Allows Unlimited Free SMS Unit Injection | ![Very High](https://img.shields.io/badge/Very%20High-red?style=flat-square) | Confirmed Vulnerability | Payment Security |
| **SEC-03** | Public Registration Assigns New Registrants Administrative Control of Tenant 1 | ![Very High](https://img.shields.io/badge/Very%20High-red?style=flat-square) | Mitigated on onboarding path; historical finding | Authentication & Access Control |
| **SEC-04** | Captive Portal Auto-Connect Cookie Tampering Enables Account Takeover | ![Very High](https://img.shields.io/badge/Very%20High-red?style=flat-square) | Confirmed Vulnerability | Authentication Bypass |
| **SEC-05** | Cleartext RADIUS Password Exposure in `/hotspot/connect` Endpoint | ![Very High](https://img.shields.io/badge/Very%20High-red?style=flat-square) | Confirmed Vulnerability | Sensitive Data Exposure |
| **SEC-06** | Production Demo Payment Endpoints Enable Free License Renewal & Invoice Settlement | ![Very High](https://img.shields.io/badge/Very%20High-red?style=flat-square) | Confirmed Defect | Payment Security |
| **SEC-07** | Platform-Wide Multi-Tenant Data Leakage & Missing Authorization (IDOR) | ![Very High](https://img.shields.io/badge/Very%20High-red?style=flat-square) | Confirmed Defect | Authorization & Privacy |
| **FIN-01** | Missing Amount Verification & Duplicate Receipt Detection in Platform License Callbacks | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Defect | Financial Integrity |
| **FIN-02** | Missing Automated STK Query Reconciliation Leaves Failed Webhook Transactions Pending | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Defect | Resilience & Reconciliation |
| **SEC-08** | Unauthenticated Phone/Account Quick-Connect Allows Session Hijacking | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Vulnerability | Access Control |
| **SEC-09** | Unrestricted Self-Award of Free SMS Units on Public Outreach Endpoint | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Vulnerability | Authorization Bypass |
| **REL-01** | Broken Authorization in PPPoE Controller Due to Missing Eloquent Policies | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Defect | Service Availability |
| **DAT-01** | Cross-Database Transaction Boundary Failure in FreeRADIUS Synchronization | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Defect | Atomicity & Consistency |
| **DAT-02** | Invalid Cross-Connection SQL Join on FreeRADIUS Connection Crashes Session Queries | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Defect | Data Integrity & Resilience |
| **BUS-01** | Premature Voucher Expiration at Generation Time Destroys Printed Stock | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Defect | Business Logic |
| **SEC-10** | Unthrottled Voucher Brute-Forcing on Captive Portal Endpoints | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Vulnerability | Rate Limiting & Brute Force |
| **BUS-02** | Cross-Tenant Subscription Modification via Unscoped Mass Compensation | ![High](https://img.shields.io/badge/High-orange?style=flat-square) | Confirmed Defect | Data Integrity & Multi-Tenancy |
| **PER-01** | Synchronous Upstream HTTP & Socket Calls in Web Request Cycle Cause 504 Gateway Timeouts | ![Medium](https://img.shields.io/badge/Medium-yellow?style=flat-square) | Confirmed Defect | Performance & Reliability |
| **PER-02** | Unbounded Eloquent Queries in Daily Cron Commands Cause Memory Exhaustion | ![Medium](https://img.shields.io/badge/Medium-yellow?style=flat-square) | Confirmed Defect | Reliability & Scalability |
| **DAT-03** | Birthday Paradox Invoice & Customer Account Number Collision Denial of Service | ![Medium](https://img.shields.io/badge/Medium-yellow?style=flat-square) | Confirmed Defect | Data Integrity |
| **DAT-04** | Missing Database Unique Constraints on Payment Ledger Receipts | ![Medium](https://img.shields.io/badge/Medium-yellow?style=flat-square) | Confirmed Defect | Database Constraints |
| **DAT-05** | Hardcoded Mock Session Data Injected in Production Subscriber Profiles | ![Low](https://img.shields.io/badge/Low-blue?style=flat-square) | Confirmed Defect | Data Integrity |

---

## Detailed Findings

### [SEC-01] Unauthenticated, Unsigned M-Pesa Callback Endpoint Allows Arbitrary Free Internet Provisioning
- **Severity:** ![Very High](https://img.shields.io/badge/Severity-Very%20High%20%2F%20Critical-red?style=flat-square) **Critical (Very High)**
- **Status:** Confirmed vulnerability
- **Location:** 
  - [`app/Http/Controllers/Payment/CallbackController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Payment/CallbackController.php#L28-L68)
  - [`app/Services/Payments/PaymentCallbackProcessor.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Payments/PaymentCallbackProcessor.php#L26-L248)
  - [`app/Http/Controllers/Hotspot/PaymentController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/PaymentController.php#L178-L216)
  - [`bootstrap/app.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php#L28-L33)
  - [`routes/web.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/web.php#L35)

#### Technical Evidence
1. In [`bootstrap/app.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php#L28-L33), the route `payment/callback/*` is explicitly exempted from CSRF verification.
2. In [`CallbackController::darajaCallback`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Payment/CallbackController.php#L28-L68), incoming POST requests are parsed directly without verifying an HMAC signature, mutual TLS certificate, secret query token, or IP address:
```php
public function darajaCallback(Request $request): JsonResponse
{
    $payload = $request->json()->all();
    if (empty($payload)) {
        $payload = json_decode($request->getContent(), true) ?: [];
    }
    $checkoutId = $payload['Body']['stkCallback']['CheckoutRequestID'] ?? null;
    ...
    $this->callbackProcessor->process($payload);
    return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted'], 200);
}
```
3. In [`PaymentController::initiate`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/PaymentController.php#L210-L215), the application returns the internal `checkout_request_id` directly in the HTTP JSON response to the client browser:
```php
return response()->json([
    'success' => true,
    'message' => $stkResult['customer_message'] ?? 'Please check your phone...',
    'transaction_id' => $transaction->id,
    'checkout_request_id' => $checkoutId,
    'status' => 'pending',
], 200);
```
4. In [`PaymentCallbackProcessor::process`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Payments/PaymentCallbackProcessor.php#L123-L211), the processor checks whether the receipt exists in `Payment` or `TransActionKe`. If the attacker supplies an arbitrary receipt string not currently in the table, verification passes. It compares `Amount` against the package price, marks the transaction `status = 'completed'`, creates a `Payment` audit record, and triggers FreeRADIUS and MikroTik provisioning.

#### Failure or Exploitation Scenario
1. An attacker visits the captive portal and selects an expensive 30-day package (e.g., KES 3,000).
2. The attacker calls `POST /hotspot/payment/initiate` with any phone number.
3. The API responds with HTTP 200 containing `"checkout_request_id": "ws_CO_22102026182104123456"`.
4. The attacker ignores the phone prompt and immediately sends a forged HTTP POST request to `/payment/callback/mpesa`:
```json
{
  "Body": {
    "stkCallback": {
      "MerchantRequestID": "29115-34620561-1",
      "CheckoutRequestID": "ws_CO_22102026182104123456",
      "ResultCode": 0,
      "ResultDesc": "The service request is processed successfully.",
      "CallbackMetadata": {
        "Item": [
          {"Name": "Amount", "Value": 3000.00},
          {"Name": "MpesaReceiptNumber", "Value": "QGH8912KLM"},
          {"Name": "TransactionDate", "Value": 20261022182104},
          {"Name": "PhoneNumber", "Value": 254700000000}
        ]
      }
    }
  }
}
```
5. `PaymentCallbackProcessor` marks the transaction as paid, creates a completed payment record, provisions FreeRADIUS credentials, and redirects the attacker's device to active high-speed internet without any money being transferred to the ISP's till/paybill.

#### Impact
Catastrophic revenue loss. Unlimited theft of bandwidth. Corrupted financial ledgers showing fictitious payments and falsified accounting records.

#### Recommended Fix
1. **Never disclose `checkout_request_id` to client browsers:** Return an opaque internal UUID or session identifier.
2. **Implement Callback Secret Verification:** Append a cryptographically random webhook signature token to the callback URL when registering with Safaricom (e.g., `/payment/callback/mpesa/{secretToken}`) and validate that token in middleware.
3. **Mandatory STK Status Query Verification:** Before marking any transaction as completed, query Safaricom's Daraja API via [`DarajaClient::queryStkPush`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Payments/DarajaClient.php#L164-L197) to independently confirm that the transaction was actually settled on Safaricom's ledger.
4. **IP Whitelisting:** Enforce strict reverse-proxy and firewall rules restricting callback endpoints to Safaricom's official IP ranges (e.g., `196.201.214.0/24`, `196.201.213.0/24`).

#### Verification Method
- Issue an initiate request via curl, capture the returned `checkout_request_id`.
- Post a synthetic callback payload with a fabricated `MpesaReceiptNumber` to `/payment/callback/mpesa`.
- Observe if the database transitions `trans_actions_ke.status` to `completed` and provisions the FreeRADIUS user in `radcheck`.

---

### [SEC-02] Unauthenticated SMS Top-Up Callback Allows Unlimited Free SMS Unit Injection
- **Severity:** ![Very High](https://img.shields.io/badge/Severity-Very%20High%20%2F%20Critical-red?style=flat-square) **Critical (Very High)**
- **Status:** Confirmed vulnerability
- **Location:** 
  - [`app/Modules/Outreach/Controllers/SmsApiController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Controllers/SmsApiController.php#L314-L332)
  - [`app/Modules/Outreach/Services/SmsTopupService.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsTopupService.php#L107-L183)
  - [`routes/api.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/api.php#L69)

#### Technical Evidence
1. [`routes/api.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/api.php#L69) defines `Route::post('/topup/callback', [SmsApiController::class, 'topupCallback'])` in a public route group without authentication.
2. In [`SmsTopupService::handleMpesaCallback`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsTopupService.php#L147-L167):
```php
$mpesaReceipt = $metadata['MpesaReceiptNumber'] ?? ('MP_' . uniqid());
$paidAmount = (float) ($metadata['Amount'] ?? $transaction->amount);
$unitsToCredit = $this->pricingService->calculateTopupUnits($transaction->tenant_id, $paidAmount);
$transaction->update([
    'status' => 'completed',
    'amount' => $paidAmount,
    'units_credited' => $unitsToCredit,
    'mpesa_receipt_number' => $mpesaReceipt,
]);
$this->walletService->creditUnits(
    $transaction->tenant_id,
    $unitsToCredit,
    $mpesaReceipt,
    "M-Pesa Topup ({$mpesaReceipt}) - KES {$paidAmount} credited {$unitsToCredit} units"
);
```
3. If `MpesaReceiptNumber` is absent, the code falls back to `'MP_' . uniqid()`.
4. There is no duplicate check on `mpesa_receipt_number`, no webhook secret check, and no validation against the Daraja STK Query API.

#### Failure or Exploitation Scenario
1. A tenant initiates an SMS top-up for KES 50,000 via `/api/outreach/topup`.
2. The response returns `checkout_request_id`.
3. The tenant calls `/api/outreach/topup/callback` with `ResultCode: 0` and `Amount: 50000`.
4. The service credits tens of thousands of SMS units to the tenant's wallet.
5. The tenant uses these fraudulent credits to blast hundreds of thousands of SMS messages through the platform, running up large telecom invoices with TalkSasa charged to the platform owner.

#### Impact
Direct financial loss through downstream telecom API billing without corresponding revenue collection.

#### Recommended Fix
1. Apply signature/secret token verification on `/api/outreach/topup/callback`.
2. Enforce unique database constraints on `sms_topup_transactions.mpesa_receipt_number`.
3. Reject any callback where `MpesaReceiptNumber` is missing instead of defaulting to a synthetic ID.
4. Verify payment status directly with Safaricom's query API before crediting wallet balances.

#### Verification Method
- Call `/api/outreach/topup` with valid credentials to obtain a `checkout_request_id`.
- Post a simulated payload to `/api/outreach/topup/callback`.
- Query `GET /api/outreach/balance` and confirm that unverified units were credited.

---

### [SEC-03] Public Registration Assigns New Registrants Administrative Control of Tenant 1
- **Severity:** ![Very High](https://img.shields.io/badge/Severity-Very%20High%20%2F%20Critical-red?style=flat-square) **Critical (Very High)**
- **Status:** Historical finding; mitigated on the current registration, license-middleware, and dashboard paths (verified 2026-11-16). Other tenant-isolation findings remain open.
- **Location:** 
  - [`app/Http/Controllers/Auth/RegisteredUserController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Auth/RegisteredUserController.php#L32-L51)
  - [`app/Models/User.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Models/User.php#L65-L77)
  - [`app/Http/Middleware/RequireActiveLicense.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Middleware/RequireActiveLicense.php#L22)
  - [`routes/auth.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/auth.php#L15-L18)

#### Historical Technical Evidence (Before Onboarding Fix)
1. [`routes/auth.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/auth.php#L15-L18) exposes public `/register` routes.
2. In [`RegisteredUserController::store`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Auth/RegisteredUserController.php#L40-L50), a user is created in the `users` table:
```php
$user = User::create([
    'name' => $request->name,
    'email' => $request->email,
    'password' => Hash::make($request->password),
]);
Auth::login($user);
return redirect(route('dashboard', absolute: false));
```
3. No tenant is created for the new user, and no `TenantUser` pivot record is associated with them.
4. In [`User::getTenantIdAttribute`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Models/User.php#L65-L77):
```php
public function getTenantIdAttribute(): ?int
{
    $tenantUser = TenantUser::where('user_id', $this->id)
        ->where('status', 'active')
        ->first();
    if ($tenantUser) {
        return (int) $tenantUser->tenant_id;
    }
    $firstTenant = Tenant::first();
    return $firstTenant ? (int) $firstTenant->id : null;
}
```
5. In [`RequireActiveLicense::handle`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Middleware/RequireActiveLicense.php#L22):
```php
$tenant = auth()->user()?->tenant ?? Tenant::first();
```
6. Because `$user->tenant` does not exist as an Eloquent relation, it defaults to `Tenant::first()`.
7. Once registered, the user is redirected to `/dashboard`. All controllers relying on `$user->tenant_id` grant the user full access to manage Tenant 1.

#### Historical Failure Scenario (Before Onboarding Fix)
1. An untrusted internet user visits `http://<domain>/register`.
2. The user signs up with a throwaway email and password.
3. The application creates the user, establishes a web session, and redirects to `/dashboard`.
4. The user gains access to Tenant 1's subscribers, router credentials, accounting ledger, and billing configurations.

#### Impact
Complete compromise of the primary tenant's infrastructure, customer base, billing records, and router credentials.

#### Recommended Fix
The baseline fix has been implemented: both registration URLs use tenant-aware onboarding; the registration service creates an explicit owner membership; the new tenant is selected in session; `User::tenant_id`, `RequireActiveLicense`, and the dashboard fail closed instead of selecting the first tenant; POST registration is throttled. See the current implementation in `app/Services/Tenants/TenantRegistrationService.php`, `app/Models/User.php`, `app/Http/Middleware/RequireActiveLicense.php`, `app/Modules/Billing/Controllers/BillingController.php`, and `routes/auth.php`.

Remaining action: audit other tenant-facing routes and controllers for first-tenant fallbacks and missing tenant scopes. Do not treat this registration fix as closure of the broader SEC-07 tenant-isolation finding.

#### Verification Method
- `tests/Feature/Auth/RegistrationTest.php` verifies both successful tenant provisioning and denial for a user without an active tenant membership.
- The targeted test does not prove application-wide tenant isolation; continue cross-tenant route/query testing under SEC-07.

---

### [SEC-04] Captive Portal Auto-Connect Cookie Tampering Enables Account Takeover
- **Severity:** ![Very High](https://img.shields.io/badge/Severity-Very%20High%20%2F%20Critical-red?style=flat-square) **Critical (Very High)**
- **Status:** Confirmed vulnerability
- **Location:** 
  - [`app/Http/Controllers/Hotspot/QuickConnectController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/QuickConnectController.php#L173-L215)
  - [`bootstrap/app.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php#L20-L22)

#### Technical Evidence
1. In [`bootstrap/app.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php#L20-L22), the cookie `alphaconnect_autoconnect` is exempted from Laravel's cookie encryption:
```php
$middleware->encryptCookies(except: [
    'alphaconnect_autoconnect',
]);
```
2. In [`QuickConnectController::checkAutoConnect`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/QuickConnectController.php#L182-L192):
```php
try {
    $data = null;
    if (is_string($rawCookie)) {
        try {
            $data = json_decode(Crypt::decryptString($rawCookie), true);
        } catch (\Throwable) {
            $data = json_decode($rawCookie, true);
        }
    } ...
    $accessId = $data['access_id'] ?? null;
    if ($accessId) {
        $access = HotspotAccess::with(['plan', 'customer'])->find($accessId);
        if ($access && $access->status === 'active' && ...) {
            $request->session()->put('hotspot_access_id', $access->id);
            $request->session()->put('hotspot_auth_confirmed', true);
            return response()->json(['can_autoconnect' => true, ...]);
        }
    }
}
```
3. Because decryption failure is caught and falls back to decoding `$rawCookie` as plaintext JSON, the client can supply raw unencrypted JSON.

#### Failure or Exploitation Scenario
1. An attacker connects to the captive portal Wi-Fi network.
2. The attacker sets the cookie `alphaconnect_autoconnect={"access_id":1}` in their browser or HTTP request.
3. The attacker calls `GET /hotspot/autoconnect/check`.
4. `Crypt::decryptString` fails, triggering the fallback `json_decode('{"access_id":1}', true)`.
5. The application accepts `access_id: 1`, places `hotspot_access_id = 1` and `hotspot_auth_confirmed = true` into the session, and responds with a redirect URL to `/hotspot/connect`.
6. The attacker receives an authenticated internet session billed to the owner of `access_id: 1`.

#### Impact
Account takeover of legitimate hotspot subscriber sessions, unauthorized Wi-Fi consumption, and quota exhaustion.

#### Recommended Fix
1. Remove `alphaconnect_autoconnect` from the cookie encryption exception list in [`bootstrap/app.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php#L20-L22).
2. Delete the `catch (\Throwable) { $data = json_decode($rawCookie, true); }` fallback in [`QuickConnectController`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/QuickConnectController.php#L186). If decryption fails, reject the cookie.
3. Validate client MAC or IP address against the stored `HotspotAccess` record before granting auto-connect.

#### Verification Method
- Clear cookies in an HTTP client.
- Set `Cookie: alphaconnect_autoconnect={"access_id":1}`.
- Send a GET request to `/hotspot/autoconnect/check` and confirm that `can_autoconnect` returns `true`.

---

### [SEC-05] Cleartext RADIUS Password Exposure in `/hotspot/connect` Endpoint
- **Severity:** ![Very High](https://img.shields.io/badge/Severity-Very%20High%20%2F%20Critical-red?style=flat-square) **Critical (Very High)**
- **Status:** Confirmed vulnerability
- **Location:** 
  - [`app/Http/Controllers/Hotspot/ConnectController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/ConnectController.php#L26-L73)
  - [`resources/views/hotspot/portal/connect_handoff.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/portal/connect_handoff.blade.php#L67-L68)

#### Technical Evidence
1. In [`ConnectController::connect`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/ConnectController.php#L26-L28):
```php
$sessionAccessId = $request->session()->get('hotspot_access_id');
$accessId = $sessionAccessId ?? $request->input('access_id');
```
2. In lines 40-44:
```php
$sessionSiteId = $context['site_id'] ?? null;
if ($sessionSiteId && $access->site_id && (int) $access->site_id !== (int) $sessionSiteId) {
    abort(403, 'Access record does not match this captive portal session.');
}
```
If the user accesses `/hotspot/connect` directly, `$sessionSiteId` is null, so the site-validation check is bypassed.
3. In lines 62-69, the controller decrypts the stored RADIUS password:
```php
$password = Crypt::decryptString($access->encrypted_radius_password);
```
4. The decrypted credentials are passed directly into the Blade view [`connect_handoff.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/portal/connect_handoff.blade.php#L67-L68):
```html
<input type="hidden" id="usernameField" name="username" value="{{ $username }}">
<input type="hidden" id="passwordField" name="password" value="{{ $password }}">
```

#### Failure or Exploitation Scenario
1. An attacker visits `GET /hotspot/connect?access_id=1`.
2. The controller loads `HotspotAccess::find(1)`, decrypts its password, and renders the HTML response.
3. The attacker inspects the page source and retrieves the subscriber's raw FreeRADIUS username and cleartext password.
4. The attacker configures their device or PPPoE/HotSpot dialer with these credentials to gain persistent network access.

#### Impact
Leakage of subscriber authentication credentials and theft of ISP service.

#### Recommended Fix
1. Never accept `access_id` from query parameters or request body; bind authorization strictly to the server-side session created after verified payment or voucher redemption.
2. If MikroTik RouterOS HTTP-CHAP authentication is used, generate the CHAP challenge on the server side and never send the cleartext password to the browser.
3. Restrict `/hotspot/connect` execution to session states that have completed verification.

#### Verification Method
- Issue `curl -s "http://<domain>/hotspot/connect?access_id=1"`.
- Inspect the HTML output to verify whether `name="password"` contains the decrypted cleartext credential.

---

### [SEC-06] Production Demo Payment Endpoints Enable Free License Renewal & Invoice Settlement
- **Severity:** ![Very High](https://img.shields.io/badge/Severity-Very%20High%20%2F%20Critical-red?style=flat-square) **Critical (Very High)**
- **Status:** Confirmed defect
- **Location:** 
  - [`app/Http/Controllers/PlatformBillingController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/PlatformBillingController.php#L146-L212)
  - [`app/Http/Controllers/PaymentSettlementController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/PaymentSettlementController.php#L207-L216)
  - [`app/Modules/Billing/Controllers/InvoiceController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Billing/Controllers/InvoiceController.php#L60-L69)
  - [`app/Modules/Billing/Services/InvoiceService.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Billing/Services/InvoiceService.php#L17-69)
  - [`routes/web.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/web.php#L123,L129,L133)

#### Technical Evidence
1. In [`PlatformBillingController::pay`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/PlatformBillingController.php#L156-L172):
```php
if ($method === 'demo') {
    $payment = $this->licensingService->processLicensePayment(
        $invoice,
        'demo',
        ['phone_number' => $request->input('phone_number')]
    );
    return response()->json(['success' => true, 'status' => 'completed', ...]);
}
if ($method !== 'mpesa') {
    // Cash / Card / Bank Transfer — direct settlement
    $payment = $this->licensingService->processLicensePayment($invoice, $method, ...);
}
```
2. In [`PaymentSettlementController::payDemo`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/PaymentSettlementController.php#L207-L216) and [`InvoiceController::payDemo`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Billing/Controllers/InvoiceController.php#L60-L69), calling `/payments/{invoice}/pay` marks subscriber invoices as paid and creates completed `Payment` records using a mock receipt generator (`'R' . strtoupper(Str::random(9))`).
3. These endpoints are mounted on production web routes with no `APP_ENV === 'local'` guard and no administrative permission check.

#### Failure or Exploitation Scenario
1. A tenant receives an automated monthly platform license invoice of \$4.00 (KES 520).
2. Instead of completing an M-Pesa STK Push, the tenant submits a POST request to `/invoices/1/pay` with `payment_method: "demo"` or `payment_method: "cash"`.
3. The platform marks the invoice as complete, advances the commercial license period by 30 days, and unlocks the system without collecting any fees.

#### Impact
Complete bypass of SaaS platform licensing monetization and subscriber payment reconciliation.

#### Recommended Fix
1. Remove all `demo` payment methods from production routes and services.
2. Conditionally gate demo workflows behind `app()->isLocal()`.
3. For manual payments (cash, bank transfer), require an administrator with verified financial permissions and record an audit log with author tracking.

#### Verification Method
- Issue `POST /invoices/{invoiceId}/pay` with payload `{"payment_method": "demo"}` on an active tenant invoice.
- Verify that `platform_invoices.status` becomes `complete` and `tenant_licenses.current_period_ends_at` is extended.

---

### [SEC-07] Platform-Wide Multi-Tenant Data Leakage & Missing Authorization (IDOR)
- **Severity:** ![Very High](https://img.shields.io/badge/Severity-Very%20High%20%2F%20Critical-red?style=flat-square) **Critical (Very High)**
- **Status:** Confirmed defect
- **Location:** 
  - [`app/Http/Controllers/PaymentSettlementController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/PaymentSettlementController.php#L37-L125)
  - [`app/Modules/Customers/Controllers/CustomerController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Controllers/CustomerController.php#L27-L120)
  - [`app/Modules/Customers/Repositories/CustomerRepository.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Repositories/CustomerRepository.php#L29-L89)
  - [`app/Modules/Billing/Controllers/InvoiceController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Billing/Controllers/InvoiceController.php#L25-L57)
  - [`app/Modules/Support/Controllers/SupportTicketController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Support/Controllers/SupportTicketController.php#L22-L53)
  - [`app/Modules/Finance/Controllers/ExpenseController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Finance/Controllers/ExpenseController.php#L22-L49)
  - [`app/Modules/Network/Controllers/EquipmentController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Network/Controllers/EquipmentController.php#L22-L55)
  - [`app/Http/Controllers/HotspotSiteController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/HotspotSiteController.php#L62-L65)

#### Technical Evidence
1. In [`PaymentSettlementController::index`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/PaymentSettlementController.php#L37-L49), queries join `payments` and `trans_actions_ke` without filtering by `tenant_id`:
```php
$paymentRows = DB::table('payments as p')
    ->leftJoin('customers as c', 'c.id', '=', 'p.customer_id')
    ->leftJoin('trans_actions_ke as tx', 'tx.id', '=', 'p.transaction_id')
    ...
```
2. In [`CustomerRepository::getAllPaginated`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Repositories/CustomerRepository.php#L29-L38):
```php
$query = Customer::with([...])->latest();
```
No `tenant_id` clause is applied.
3. In [`InvoiceController::index`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Billing/Controllers/InvoiceController.php#L25-L55):
```php
$invoices = Invoice::with(...)->latest()->paginate(10);
$customers = Customer::all();
'total_amount' => (float) Invoice::sum('amount')
```
4. In [`ExpenseController::store`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Finance/Controllers/ExpenseController.php#L63) and [`EquipmentController::store`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Network/Controllers/EquipmentController.php#L76):
`$data['tenant_id'] = 1;` is hardcoded.
5. There are no Eloquent Policies in the application (directory `app/Policies` is absent).

#### Failure or Exploitation Scenario
1. Tenant B logs in to the admin portal and navigates to `/payments`, `/customers`, or `/invoices`.
2. Tenant B sees all subscribers, phone numbers, payment records, and M-Pesa receipts belonging to Tenant A.
3. Tenant B sends `DELETE /customers/{tenantA_customer_id}` and deletes Tenant A's customer.

#### Impact
Complete breach of tenant isolation, unauthorized data exposure of subscriber personally identifiable information (PII), and cross-tenant data corruption.

#### Recommended Fix
1. Implement a global Eloquent scope (`TenantScope`) applied across all tenant-owned models (`Customer`, `Payment`, `Invoice`, `Expense`, `EquipmentInventory`, `Lead`, `SupportTicket`, `HotspotSite`, `Plan`, `Router`).
2. Implement Laravel Policies and authorize route-model bindings in controller actions:
```php
abort_unless($model->tenant_id === auth()->user()->tenant_id, 403);
```
3. Remove all hardcoded references to `tenant_id = 1` and `Tenant::first()`.

#### Verification Method
- Authenticate as a user belonging to Tenant 2.
- Query `/customers`, `/payments`, and `/invoices`.
- Verify whether records belonging to Tenant 1 are included in the response JSON or HTML.

---

### [FIN-01] Missing Amount Verification & Duplicate Receipt Detection in Platform License Callbacks
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed defect
- **Location:** [`app/Services/Licensing/PlatformLicensingService.php:328-368`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Licensing/PlatformLicensingService.php#L328-L368)

#### Technical Evidence
In [`PlatformLicensingService::handleMpesaCallback`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Licensing/PlatformLicensingService.php#L328-L358):
```php
$receipt = trim((string) ($metadata['MpesaReceiptNumber'] ?? ''));
$amountPaid = isset($metadata['Amount']) ? (float) $metadata['Amount'] : null;
...
if (empty($receipt) || $amountPaid === null) {
    ...
    return true;
}
$payment->mpesa_receipt_number = $receipt;
$payment->status = 'completed';
$payment->save();
$invoice = $payment->invoice;
if ($invoice && $invoice->status === 'pending') {
    $invoice->update(['status' => 'complete']);
    $this->applyLicenseRenewal($license, $invoice);
}
```
1. Unlike `PaymentCallbackProcessor`, this method never checks if `$amountPaid == $payment->amount_kes` or `$amountPaid == $invoice->total_amount_kes`.
2. It does not verify whether `$receipt` has already been recorded in `PlatformLicensePayment` or `Payment`.

#### Failure or Exploitation Scenario
1. An automated or forged M-Pesa callback is delivered with `Amount: 1.00` for an invoice totaling KES 520.00.
2. The service accepts the payment as full settlement, marks the invoice as complete, and renews the tenant license for 30 days.

#### Impact
Underpayment fraud and license period extensions without full fee settlement.

#### Recommended Fix
1. Add strict amount validation:
```php
if (abs($amountPaid - (float) $invoice->total_amount_kes) > 0.01) {
    $payment->status = 'failed';
    $payment->provider_result_desc = "Amount mismatch: expected {$invoice->total_amount_kes}, got {$amountPaid}";
    $payment->save();
    return false;
}
```
2. Verify that `$receipt` is unique across all payment tables before applying the renewal.

#### Verification Method
- Trigger `handleMpesaCallback` with an `Amount` value lower than the invoice total.
- Verify whether the invoice status transitions to `complete`.

---

### [FIN-02] Missing Automated STK Query Reconciliation Leaves Failed Webhook Transactions Pending
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed defect
- **Location:** 
  - [`app/Console/Commands/ReconcileHotspotAccess.php:87-97`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Console/Commands/ReconcileHotspotAccess.php#L87-L97)
  - [`app/Services/Payments/DarajaClient.php:164-197`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Payments/DarajaClient.php#L164-L197)

#### Technical Evidence
In [`ReconcileHotspotAccess::handle`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Console/Commands/ReconcileHotspotAccess.php#L87-L97):
```php
// Part 2: STK Query reconciliation for missed Safaricom callbacks
// SKIPPED: Enable by setting ENABLE_STK_RECONCILE=true in .env
if (config('app.enable_stk_reconcile', false)) {
    // TODO: Implement Daraja STK Query loop when ENABLE_STK_RECONCILE=true
    $this->info('[hotspot:reconcile] STK Query reconciliation - not yet implemented.');
}
```
The scheduled task `hotspot:reconcile` only retries FreeRADIUS provisioning for transactions already marked `'completed'`. If Safaricom's webhook callback fails to reach the server due to transient network drops, the transaction stays in `'pending'` state indefinitely.

#### Failure or Exploitation Scenario
1. A subscriber enters their M-Pesa PIN on their phone, and funds are deducted by Safaricom.
2. A temporary network drop or reverse-proxy glitch prevents Safaricom's webhook from reaching `/payment/callback/mpesa`.
3. The subscriber waits at the captive portal, but polling times out.
4. The system never queries Safaricom to verify if payment was completed. The user is charged but denied service.

#### Impact
High customer churn, disputed charges, operational support overhead, and loss of trust.

#### Recommended Fix
1. Implement the STK query reconciliation loop in `hotspot:reconcile`:
```php
$staleTransactions = TransActionKe::where('status', 'pending')
    ->where('created_at', '<=', now()->subMinutes(2))
    ->where('created_at', '>=', now()->subHours(2))
    ->whereNotNull('checkout_request_id')
    ->get();

foreach ($staleTransactions as $txn) {
    $result = $darajaClient->queryStkPush($txn->checkout_request_id);
    if (($result['ResultCode'] ?? null) === '0') {
        // Synthesize valid callback payload and process
    }
}
```

#### Verification Method
- Create a pending transaction in `trans_actions_ke` with a valid Safaricom `checkout_request_id`.
- Run `php artisan hotspot:reconcile`.
- Confirm that the command queries Safaricom and updates the transaction status.

---

### [SEC-08] Unauthenticated Phone/Account Quick-Connect Allows Session Hijacking
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed vulnerability
- **Location:** [`app/Http/Controllers/Hotspot/QuickConnectController.php:105-162`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/QuickConnectController.php#L105-L162)

#### Technical Evidence
In [`QuickConnectController::connect`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/Hotspot/QuickConnectController.php#L106-L125):
```php
$phoneOrAccount = trim((string) $request->input('phone_or_account', $request->input('phone', '')));
if (!empty($phoneOrAccount)) {
    $customer = Customer::where('phone', $phoneOrAccount)
        ->orWhere('account_number', $phoneOrAccount)
        ->first();
    if ($customer) {
        $activeAccess = HotspotAccess::where('customer_id', $customer->id)
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', Carbon::now());
            })
            ->latest()
            ->first();
        if ($activeAccess) {
            $request->session()->put('hotspot_access_id', $activeAccess->id);
            $request->session()->put('hotspot_auth_confirmed', true);
            ...
            return response()->json(['success' => true, ...]);
        }
    }
}
```
There is no password, SMS OTP, or PIN challenge. Providing only a customer's phone number or account number immediately authorizes the caller.

#### Failure or Exploitation Scenario
1. Customer Alice purchases a 30-day hotspot package using phone number `0712345678`.
2. Attacker Bob at the same hotspot enters `0712345678` in the Quick Connect box.
3. Bob is authenticated and begins consuming Alice's bandwidth and quota.

#### Impact
Unauthorized access to subscriber accounts, bandwidth theft, and denial of service to legitimate paying customers.

#### Recommended Fix
1. Require an SMS one-time password (OTP) verification before authorizing quick-connect requests via phone number.
2. Alternatively, tie quick-connect authorization to device MAC addresses registered at the time of purchase.

#### Verification Method
- Send a POST request to `/hotspot/quick-connect` with `phone: "<active_subscriber_phone>"`.
- Verify whether the response returns `success: true` and authorizes the session.

---

### [SEC-09] Unrestricted Self-Award of Free SMS Units on Public Operator Endpoint
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed vulnerability
- **Location:** 
  - [`app/Modules/Outreach/Controllers/SmsApiController.php:182-202`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Controllers/SmsApiController.php#L182-L202)
  - [`routes/api.php:60`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/api.php#L60)
  - [`app/Http/Middleware/AuthenticateOutreachRequest.php:24-44`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Middleware/AuthenticateOutreachRequest.php#L24-L44)

#### Technical Evidence
1. In [`routes/api.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/api.php#L60):
`Route::post('/award', [SmsApiController::class, 'awardUnits'])->name('api.outreach.award');`
2. [`AuthenticateOutreachRequest`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Middleware/AuthenticateOutreachRequest.php#L24-L44) only checks if a user is logged in or if a tenant API key is supplied:
```php
if ($user = $request->user()) {
    $tenantId = (int) ($user->tenant_id ?: (Tenant::value('id') ?? 1));
    $request->attributes->set('tenant_id', $tenantId);
    return $next($request);
}
```
3. In [`SmsApiController::awardUnits`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Controllers/SmsApiController.php#L182-L202):
```php
public function awardUnits(Request $request): JsonResponse
{
    $tenantId = $this->getTenantId($request);
    $validated = $request->validate([
        'units' => ['required', 'numeric', 'min:1'],
        'reason' => ['nullable', 'string', 'max:255'],
    ]);
    $units = (float) $validated['units'];
    $ref = 'award_' . bin2hex(random_bytes(6));
    $credited = $this->walletService->creditUnits($tenantId, $units, $ref, $reason);
    ...
}
```
There is no role check (e.g., `superadmin` or `platform_operator`). Any tenant user or API key holder can call this endpoint.

#### Failure or Exploitation Scenario
1. A tenant generates an API key or logs into their portal.
2. The tenant issues `POST /api/outreach/award` with `{"units": 100000}`.
3. The system credits 100,000 SMS units to the tenant's wallet for free.

#### Impact
Theft of SMS units and unconstrained outbound telecom costs.

#### Recommended Fix
1. Move `/award` out of tenant-accessible routes into a dedicated super-administrator management controller.
2. Apply strict role-based authorization: `abort_unless($request->user()?->isSuperAdmin(), 403);`.

#### Verification Method
- Issue a POST request to `/api/outreach/award` with a regular tenant session or API key.
- Verify that units are added to the wallet balance.

---

### [REL-01] Broken Authorization in PPPoE Controller Due to Missing Eloquent Policies
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed defect
- **Location:** [`app/Http/Controllers/PPPoEController.php:52, 107, 134, 169, 197, 225, 377, 428`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/PPPoEController.php#L52)

#### Technical Evidence
In [`PPPoEController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/PPPoEController.php#L52):
```php
public function store(StorePPPoERequest $request): JsonResponse
{
    $customer = Customer::findOrFail($request->input('customer_id'));
    $this->authorize('manage', $customer);
    ...
}
```
1. No `CustomerPolicy` is registered in the application, and the `app/Policies` directory does not exist.
2. No gate for `'manage'` is defined in `AppServiceProvider`.
3. In Laravel, calling `$this->authorize()` on an unregistered ability throws an `Illuminate\Auth\Access\AuthorizationException`.
4. As a result, `store()`, `show()`, `update()`, `suspend()`, `reactivate()`, and `destroy()` actions in `PPPoEController` fail with HTTP 403 Forbidden.

#### Failure or Exploitation Scenario
1. An operator attempts to provision a new PPPoE subscriber via `POST /api/pppoe`.
2. The controller executes `$this->authorize('manage', $customer)`.
3. Laravel throws an `AuthorizationException`, returning an HTTP 403 error and preventing subscriber provisioning.

#### Impact
Complete failure of the PPPoE subscriber API management lifecycle.

#### Recommended Fix
1. Create `app/Policies/CustomerPolicy.php`:
```php
namespace App\Policies;
use App\Models\User;
use App\Models\Customer;

class CustomerPolicy
{
    public function manage(User $user, Customer $customer): bool
    {
        return (int) $user->tenant_id === (int) $customer->tenant_id;
    }
}
```
2. Register the policy in `app/Providers/AppServiceProvider.php`.

#### Verification Method
- Send an authenticated request to `POST /api/pppoe` with valid subscriber data.
- Check whether the response returns HTTP 403 `This action is unauthorized`.

---

### [DAT-01] Cross-Database Transaction Boundary Failure in FreeRADIUS Synchronization
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed defect
- **Location:** [`app/Services/PPPoE/PPPoESyncService.php:61-125, 144-150`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/PPPoE/PPPoESyncService.php#L61-L125)

#### Technical Evidence
In [`PPPoESyncService::provision`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/PPPoE/PPPoESyncService.php#L61-L110):
```php
DB::beginTransaction();
$username = $service->username;
$password = $this->getDecryptedPassword($service->password_encrypted);

DB::connection(self::RADIUS_CONNECTION)
    ->table(self::TABLE_RADCHECK)
    ->updateOrInsert(...);

foreach ($replies as $reply) {
    DB::connection(self::RADIUS_CONNECTION)
        ->table(self::TABLE_RADREPLY)
        ->updateOrInsert(...);
}

DB::connection(self::RADIUS_CONNECTION)
    ->table(self::TABLE_RADUSERGROUP)
    ->updateOrInsert(...);

DB::commit();
```
`DB::beginTransaction()` and `DB::commit()` operate exclusively on the default application database connection. All synchronization queries are executed on `DB::connection('radius')`. If an exception occurs, `DB::rollBack()` does not roll back changes in the FreeRADIUS database, leaving AAA tables partially updated.

#### Failure or Exploitation Scenario
1. An administrator updates a subscriber's service profile.
2. The service writes credentials to `radcheck` on the RADIUS server.
3. Network connectivity drops while inserting into `radreply`.
4. The catch block executes `DB::rollBack()`, which rolls back the default database transaction, but `radcheck` retains the update.
5. The billing database and the RADIUS server are now desynchronized, leading to authentication errors or unmetered connections.

#### Impact
Silent AAA state desynchronization, ghost attributes in FreeRADIUS, and subscriber lockouts.

#### Recommended Fix
1. Explicitly open and commit transactions on the RADIUS connection:
```php
DB::connection('radius')->beginTransaction();
try {
    ...
    DB::connection('radius')->commit();
} catch (\Throwable $e) {
    DB::connection('radius')->rollBack();
    throw $e;
}
```

#### Verification Method
- Mock an exception during `radreply` insertion in `PPPoESyncService`.
- Inspect the FreeRADIUS `radcheck` table and verify whether rows were rolled back or committed.

---

### [DAT-02] Invalid Cross-Connection SQL Join on FreeRADIUS Connection Crashes Session Queries
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed defect
- **Location:** [`app/Repositories/PPPoESessionRepository.php:96-100`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Repositories/PPPoESessionRepository.php#L96-L100)

#### Technical Evidence
In [`PPPoESessionRepository::getSessionsByCustomerId`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Repositories/PPPoESessionRepository.php#L96-L100):
```php
$sessions = DB::connection(self::RADIUS_CONNECTION)
    ->table('radacct')
    ->join('radius_identities', 'radacct.username', '=', 'radius_identities.username')
    ->where('radius_identities.customer_id', $customerId)
    ->whereNull('radacct.acctstoptime')
```
`radius_identities` is an Eloquent table in the application database (`laravel`), whereas `radacct` resides on the `radius` connection (`radius_db`).
In standard multi-host or separate-schema deployments, joining tables across different database connections via a single query builder instance triggers a fatal SQL error:
`Table 'radius_db.radius_identities' doesn't exist`.

#### Failure or Exploitation Scenario
1. An operator opens a subscriber's profile in the admin portal to inspect active connections.
2. The controller calls `getSessionsByCustomerId()`.
3. The SQL join fails, throwing a fatal `QueryException` and rendering an HTTP 500 error page.

#### Impact
Crash of subscriber profile views and failure of active session retrieval.

#### Recommended Fix
1. Decouple the query across database boundaries:
```php
$usernames = RadiusIdentity::where('customer_id', $customerId)->pluck('username')->all();
if (empty($usernames)) {
    return [];
}
return DB::connection(self::RADIUS_CONNECTION)
    ->table('radacct')
    ->whereIn('username', $usernames)
    ->whereNull('acctstoptime')
    ->get()
    ->map(fn($row) => $this->mapRadacctRow($row))
    ->toArray();
```

#### Verification Method
- Execute `PPPoESessionRepository::getSessionsByCustomerId(1)` against distinct application and FreeRADIUS databases.
- Confirm whether the query executes without SQL exceptions.

---

### [BUS-01] Premature Voucher Expiration at Generation Time Destroys Printed Stock
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed defect
- **Location:** [`app/Modules/Network/Controllers/VoucherController.php:148, 181-184`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Network/Controllers/VoucherController.php#L148)

#### Technical Evidence
In [`VoucherController::generate`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Network/Controllers/VoucherController.php#L148):
```php
$voucher = HotspotVoucher::create([
    'tenant_id' => $tenantId,
    'plan_id' => $package->id,
    'code' => $code,
    'duration_minutes' => $package->duration_minutes,
    'issued_at' => now(),
    'expires_at' => now()->addMinutes($package->duration_minutes),
]);
```
In lines 181-184:
```php
if ($voucher->expires_at && now()->greaterThan($voucher->expires_at)) {
    $voucher->update(['status' => 'expired']);
    return back()->with('error', 'This voucher has expired.');
}
```
The voucher's expiration timestamp (`expires_at`) is set to `now() + duration` at the time of creation. If an operator generates vouchers for a 2-hour package, the voucher becomes invalid 2 hours after generation, before it is printed, distributed, or sold.

#### Failure or Exploitation Scenario
1. An ISP prints 500 vouchers for a "2-Hour Wi-Fi Pass" on Monday at 09:00 AM.
2. At 11:01 AM, all 500 vouchers exceed their `expires_at` timestamp in the database.
3. Customers purchase the physical cards in the afternoon, but redemption fails with: `"This voucher has expired"`.

#### Impact
Complete invalidation of printed physical voucher stock, financial losses, and customer dissatisfaction.

#### Recommended Fix
1. Distinguish between shelf-life expiration (`valid_until` or `batch_expiry_date`, e.g., 90 days after generation) and active service duration (`duration_minutes`).
2. Do not set `expires_at` to package duration on creation. Set `expires_at` only upon redemption:
```php
// On generation:
'expires_at' => now()->addDays(90), // shelf life

// On redemption:
$access->expires_at = now()->addMinutes($voucher->duration_minutes);
```

#### Verification Method
- Generate a voucher for a plan with `duration_hours = 1`.
- Fast-forward time by 61 minutes.
- Attempt to redeem the voucher and confirm that it fails due to premature expiration.

---

### [SEC-10] Unthrottled Voucher Brute-Forcing on Captive Portal Endpoints
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed vulnerability
- **Location:** 
  - [`routes/web.php:26, 31`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/web.php#L26)
  - [`app/Modules/Network/Controllers/VoucherController.php:127-133`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Network/Controllers/VoucherController.php#L127-L133)

#### Technical Evidence
1. In [`VoucherController::generate`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Network/Controllers/VoucherController.php#L127-L133):
```php
$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // 32 characters
$code = '';
for ($position = 0; $position < 5; $position++) {
    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
}
```
A 5-character code chosen from a 32-character set yields $32^5 = 33,554,432$ combinations (approx. 25 bits of entropy).
2. In [`routes/web.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/web.php#L26-L31):
```php
Route::post('/hotspot/quick-connect', [QuickConnectController::class, 'connect']);
Route::post('/hotspot/voucher/redeem', [VoucherController::class, 'redeem']);
```
Neither route applies rate-limiting middleware (`throttle`).

#### Failure or Exploitation Scenario
1. An attacker at a venue runs an automated script sending 100 requests per second to `/hotspot/voucher/redeem` with randomly generated 5-character strings.
2. In an active venue with 500 valid vouchers, the probability of guessing a valid voucher within a few hours is high ($500 / 33,554,432$).
3. The attacker gains free internet access without purchasing a ticket.

#### Impact
Systematic theft of prepaid Wi-Fi access and degraded captive portal availability due to request flooding.

#### Recommended Fix
1. Increase voucher entropy to at least 8–10 characters (e.g., `Str::upper(Str::random(8))`).
2. Apply strict rate limiting on redemption routes in [`routes/web.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/web.php#L31):
```php
Route::post('/hotspot/voucher/redeem', [VoucherController::class, 'redeem'])
    ->middleware('throttle:5,1'); // 5 attempts per minute per IP
```

#### Verification Method
- Send 20 rapid redemption requests using invalid codes to `/hotspot/voucher/redeem`.
- Verify whether the application returns HTTP 429 Too Many Requests or continues processing.

---

### [BUS-02] Cross-Tenant Subscription Modification via Unscoped Mass Compensation
- **Severity:** ![High](https://img.shields.io/badge/Severity-High-orange?style=flat-square) **High**
- **Status:** Confirmed defect
- **Location:** [`app/Modules/Customers/Controllers/CustomerController.php:223-276`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Controllers/CustomerController.php#L223-L276)

#### Technical Evidence
In [`CustomerController::compensate`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Controllers/CustomerController.php#L236-L264):
```php
$query = Customer::query();
if ($target === 'selected' && !empty($customerIds)) {
    $query->whereIn('id', $customerIds);
} elseif ($target === 'hotspot') {
    $query->where('connection_type', 'hotspot');
} elseif ($target === 'pppoe') {
    $query->where('connection_type', 'pppoe');
} elseif ($target === 'all_active') {
    $query->where('status', 'active');
}
...
$customers = $query->get();
foreach ($customers as $cust) {
    $sub = $cust->activeSubscription ?? $cust->latestSubscription;
    if ($sub) {
        $sub->update([
            'status' => 'active',
            'expires_at' => $baseTime->addHours($hours),
        ]);
    }
}
```
`Customer::query()` is called without filtering by `tenant_id`.

#### Failure or Exploitation Scenario
1. Tenant A experiences an outage and decides to grant 24 hours of compensation to all active PPPoE subscribers.
2. Tenant A selects target `"pppoe"` and enters `24` hours.
3. The loop extends subscriptions for all PPPoE subscribers across Tenant B, Tenant C, and all other tenants on the shared database.

#### Impact
Widespread disruption of commercial billing cycles and financial calculation errors across unrelated tenants.

#### Recommended Fix
Scope the customer query to the authenticated operator's tenant:
```php
$tenantId = auth()->user()->tenant_id;
$query = Customer::where('tenant_id', $tenantId);
```

#### Verification Method
- Create active subscriptions for two different tenants.
- Call `/customers/compensate` targeting `all_active` as Tenant 1.
- Verify whether Tenant 2's subscription records were modified.

---

### [PER-01] Synchronous Upstream HTTP & Socket Calls in Web Request Cycle Cause 504 Gateway Timeouts
- **Severity:** ![Medium](https://img.shields.io/badge/Severity-Medium-yellow?style=flat-square) **Medium**
- **Status:** Confirmed defect
- **Location:** 
  - [`app/Modules/Outreach/Services/SmsSendService.php:156, 211-218, 373-390`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsSendService.php#L156)
  - [`app/Http/Controllers/ActiveSessionsController.php:97-100`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/ActiveSessionsController.php#L97-L100)

#### Technical Evidence
1. In [`SmsSendService::sendBulk`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsSendService.php#L373-L390), messages are dispatched by calling `sendSingle()` in a loop.
2. In `sendSingle()`, line 156 calls `processSmsRequest()`, which executes a synchronous HTTP POST to TalkSasa (`Http::timeout(30)->post(...)`).
3. For a bulk batch of 200 recipients, 200 sequential HTTP requests are executed inside the web request handler.
4. In [`ActiveSessionsController::apiIndex`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/ActiveSessionsController.php#L97-L100), the controller iterates over all site routers and opens synchronous TCP sockets via MikroTik API to fetch active sessions during dashboard polling.

#### Failure or Exploitation Scenario
1. An operator sends a campaign to 300 customers.
2. The web request takes several minutes, exceeding the PHP execution limit (e.g., 30s/60s) or Nginx/Apache gateway timeout.
3. The connection is dropped, leaving the batch partially processed and wallet balances out of sync.

#### Impact
Application server worker thread exhaustion, high latency, gateway timeouts, and partial job failures.

#### Recommended Fix
1. Queue SMS dispatches asynchronously via background jobs:
```php
foreach ($recipients as $recipient) {
    SendSmsJob::dispatch($tenantId, $recipient, $message);
}
```
2. Cache router active session snapshots using a scheduled background polling task rather than querying live MikroTik sockets during client HTTP polling.

#### Verification Method
- Trigger a bulk SMS send with 50 recipients.
- Inspect request duration and verify whether HTTP execution blocks synchronously.

---

### [PER-02] Unbounded Eloquent Queries in Daily Cron Commands Cause Memory Exhaustion
- **Severity:** ![Medium](https://img.shields.io/badge/Severity-Medium-yellow?style=flat-square) **Medium**
- **Status:** Confirmed defect
- **Location:** 
  - [`app/Console/Commands/PppoeLifecycleTick.php:120-125`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Console/Commands/PppoeLifecycleTick.php#L120-L125)
  - [`app/Modules/Customers/Controllers/CustomerController.php:264-265`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Controllers/CustomerController.php#L264-L265)

#### Technical Evidence
In [`PppoeLifecycleTick::handle`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Console/Commands/PppoeLifecycleTick.php#L120-L124):
```php
$customers = Customer::where('tenant_id', $tenant->id)
    ->whereIn('connection_type', ['pppoe', 'both'])
    ->when($customerId, fn ($query) => $query->whereKey($customerId))
    ->with(['subscriptions' => fn ($q) => $q->with('plan')->orderByDesc('expires_at')->orderByDesc('id')])
    ->get();
```
`->get()` retrieves the entire dataset into memory at once.

#### Failure or Exploitation Scenario
As the subscriber base scales to tens of thousands of records, the scheduled cron command `pppoe:lifecycle-tick` exhausts the PHP memory limit (`Allowed memory size of X bytes exhausted`), crashing the lifecycle engine.

#### Impact
Failure of daily subscription transitions, missed grace period evaluations, and failure to send expiration warning SMS messages.

#### Recommended Fix
Use chunking or lazy collections:
```php
Customer::where('tenant_id', $tenant->id)
    ->whereIn('connection_type', ['pppoe', 'both'])
    ->with(['subscriptions' => ...])
    ->chunkById(100, function ($customers) use (...) {
        foreach ($customers as $customer) {
            // process lifecycle
        }
    });
```

#### Verification Method
- Seed 10,000 subscriber records.
- Run `php artisan pppoe:lifecycle-tick` with a restricted `memory_limit=64M`.
- Observe if the command crashes with an out-of-memory error.

---

### [DAT-03] Birthday Paradox Invoice & Customer Account Number Collision Denial of Service
- **Severity:** ![Medium](https://img.shields.io/badge/Severity-Medium-yellow?style=flat-square) **Medium**
- **Status:** Confirmed defect
- **Location:** 
  - [`app/Modules/Customers/Services/CustomerService.php:30`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Services/CustomerService.php#L30)
  - [`app/Modules/Customers/Repositories/CustomerRepository.php:613-614`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Repositories/CustomerRepository.php#L613-L614)
  - [`database/migrations/2026_08_13_000010_create_invoices_and_payments_tables.php:25`](file:///c:/xammp/htdocs/laravel/alphaconnect/database/migrations/2026_08_13_000010_create_invoices_and_payments_tables.php#L25)

#### Technical Evidence
1. In [`CustomerService::createCustomer`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Services/CustomerService.php#L30):
```php
'invoice_number' => 'INV-2026-' . rand(1000, 9999),
```
`rand(1000, 9999)` has a keyspace of only 9,000 unique integers.
2. In the `invoices` table migration:
`$table->unique(['tenant_id', 'invoice_number']);`
3. By the Birthday Paradox, a collision occurs with 50% probability after approximately 118 invoice generations.
4. A collision inside `DB::transaction` aborts subscriber onboarding with an unhandled database exception (`Integrity constraint violation: 1062 Duplicate entry`).

#### Failure or Exploitation Scenario
Once an ISP onboard more than ~100 subscribers in a year, new customer registrations intermittently crash with HTTP 500 errors.

#### Impact
Intermittent disruption of new subscriber onboarding and automated invoice generation.

#### Recommended Fix
Use sequential, deterministic numbering or higher-entropy formats:
```php
$nextSeq = DB::table('invoices')->where('tenant_id', $tenantId)->max('id') + 1;
$invoiceNumber = sprintf('INV-%s-%06d', date('Y'), $nextSeq);
```

#### Verification Method
- Generate 500 customer records in a loop using `CustomerService::createCustomer()`.
- Confirm that duplicate key exceptions occur within the first few hundred iterations.

---

### [DAT-04] Missing Database Unique Constraints on Payment Ledger Receipts
- **Severity:** ![Medium](https://img.shields.io/badge/Severity-Medium-yellow?style=flat-square) **Medium**
- **Status:** Confirmed defect
- **Location:** [`database/migrations/2026_08_13_000010_create_invoices_and_payments_tables.php:28-41`](file:///c:/xammp/htdocs/laravel/alphaconnect/database/migrations/2026_08_13_000010_create_invoices_and_payments_tables.php#L28-L41)

#### Technical Evidence
In [`create_invoices_and_payments_tables.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/database/migrations/2026_08_13_000010_create_invoices_and_payments_tables.php#L35):
```php
$table->string('mpesa_receipt_number', 100)->nullable();
$table->string('transaction_ref', 100);
```
Neither column has a `unique()` index defined. While `trans_actions_ke` includes a unique constraint on its receipt column, the authoritative `payments` ledger permits duplicate receipts at the database level.

#### Failure or Exploitation Scenario
Concurrent requests or race conditions during manual payment entry or callback processing can write duplicate payment records with identical M-Pesa receipt numbers.

#### Impact
Distorted financial reports, inflated revenue totals, and duplicate settlement accounting.

#### Recommended Fix
Add a unique constraint to the migration:
```php
$table->unique(['tenant_id', 'mpesa_receipt_number'], 'uk_payments_tenant_receipt');
```

#### Verification Method
- Attempt to insert two rows into `payments` with the same `tenant_id` and `mpesa_receipt_number`.
- Observe if the database allows duplicate rows.

---

### [DAT-05] Hardcoded Mock Session Data Injected in Production Subscriber Profiles
- **Severity:** ![Low](https://img.shields.io/badge/Severity-Low-blue?style=flat-square) **Low**
- **Status:** Confirmed defect
- **Location:** [`app/Modules/Customers/Repositories/CustomerRepository.php:107-118, 260-419`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Repositories/CustomerRepository.php#L260-L419)

#### Technical Evidence
In [`CustomerRepository::enrichSubscriberProfile`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Customers/Repositories/CustomerRepository.php#L260-L419), over 150 lines of static mock sessions (`SES-90123-1`, `client_ip: 172.31.16.211`, `router_name: ALPHA1`, `router_ip: 10.9.115.87`) and dummy spend fallbacks (`1185`) are hardcoded into production repository methods:
```php
$totalSpend = (float) $customer->payments->sum('amount');
if ($totalSpend <= 0) {
    $totalSpend = (float) ($plan?->price ?: 1185);
}
```

#### Failure or Exploitation Scenario
An operator triaging customer connectivity or reviewing subscriber usage history sees synthetic test sessions rather than actual FreeRADIUS accounting records.

#### Impact
Misleading diagnostic data, audit confusion, and distorted business analytics.

#### Recommended Fix
Remove hardcoded mock session arrays. Query historical sessions from FreeRADIUS `radacct` filtered by subscriber username.

#### Verification Method
- Inspect the subscriber profile payload returned by `/customers/{id}` and verify whether mock sessions appear for newly created accounts.

---

## Architectural & Security Evaluation

```mermaid
flowchart TD
    subgraph Public Internet
        Attacker[Malicious Client / Attacker]
        Mpesa[Safaricom Daraja API]
    end

    subgraph AlphaConnect Application
        Init[POST /hotspot/payment/initiate]
        Connect[GET /hotspot/connect]
        QuickConn[POST /hotspot/quick-connect]
        Callback[POST /payment/callback/mpesa]
        AuthReg[POST /register]
        Admin[Admin Controllers: /customers, /payments]
    end

    subgraph Databases & Network
        AppDB[(Laravel MySQL)]
        RadiusDB[(FreeRADIUS MySQL)]
        Mikrotik[MikroTik NAS Router]
    end

    Attacker -->|1. Initiates STK Push| Init
    Init -->|Leaked checkout_request_id| Attacker
    Attacker -->|2. Sends Forged Callback| Callback
    Callback -->|No Signature/IP Verification| AppDB
    Callback -->|Provisions Access| RadiusDB

    Attacker -->|Tampered Cookie| QuickConn
    QuickConn -->|Hijacks Session| AppDB

    Attacker -->|Requests ?access_id=1| Connect
    Connect -->|Exposes Cleartext RADIUS Password| Attacker

    Attacker -->|Registers Account| AuthReg
    AuthReg -->|Defaults to Tenant 1| AppDB
    Admin -->|Cross-Tenant Data Exposure| Attacker
```

### 1. Resilience
The platform relies on inline synchronous execution for external dependencies (Safaricom STK calls, TalkSasa SMS delivery, MikroTik socket communication, and FreeRADIUS writes). Transient outages in any third-party provider cascade into web-tier timeouts and hung worker pools. The scheduled reconciliation command `hotspot:reconcile` lacks the STK query verification loop needed to reconcile dropped callbacks.

### 2. Payment Security
The payment workflow is vulnerable to exploitation due to:
- Absence of webhook signatures or secret tokens on M-Pesa callback endpoints.
- Premature disclosure of correlation identifiers (`checkout_request_id`) to clients.
- Lack of authoritative verification queries back to Safaricom Daraja prior to settling transactions.
- Active demo payment endpoints on production routes allowing unverified invoice settlements.

### 3. Concurrency & Atomicity
`PaymentCallbackProcessor` and `SmsWalletService` implement `lockForUpdate()` for row-level concurrency control. However, cross-database operations across `mysql` and `radius` fail to synchronize transaction boundaries, leading to partial writes in FreeRADIUS during application failures.

### 4. Data Integrity & Multi-Tenancy
Multi-tenancy guarantees are compromised. Several core administrative endpoints execute global queries without tenant scoping, and user registration automatically grants access to Tenant 1. Model relations across different database drivers are joined in raw SQL, leading to runtime query crashes.

---

## Prioritized Remediation Roadmap

### Immediate Actions (Within 24–48 Hours)
1. **Lock Down Payment Webhook Endpoints:**
   - Configure a secret token in the callback URL path and validate it via middleware on `/payment/callback/mpesa` and `/api/outreach/topup/callback`.
   - Remove `checkout_request_id` from client-facing JSON responses in `PaymentController::initiate`.
   - Implement an automated status query back to Safaricom Daraja before marking transactions as completed.
2. **Disable Demo Payment Endpoints in Production:**
   - Restrict `payDemo` and `demo` payment parameters to local environments (`app()->isLocal()`).
3. **Fix Public Registration Privilege Escalation:**
   - Disable `/register` or ensure it creates an isolated tenant and assigns proper roles. Remove the fallback to `Tenant::first()` in `User.php`.
4. **Remediate Cleartext Credential Exposure:**
   - Enforce session validation in `ConnectController::connect` and remove the fallback that accepts arbitrary `access_id` parameters from external requests.
5. **Secure the Auto-Connect Cookie:**
   - Remove `alphaconnect_autoconnect` from the cookie encryption exemption list in `bootstrap/app.php` and eliminate the unencrypted JSON fallback in `QuickConnectController`.

### Short-Term Actions (Within 1–2 Weeks)
1. **Implement Universal Tenant Scoping:**
   - Introduce a global `TenantScope` across all tenant-owned models.
   - Audit and rewrite raw `DB::table()` queries in `PaymentSettlementController`, `CustomerRepository`, `InvoiceController`, `ExpenseController`, and `EquipmentController`.
2. **Implement Authorization Policies:**
   - Create and register `CustomerPolicy`, `InvoicePolicy`, `RouterPolicy`, and `PlanPolicy`.
3. **Fix Cross-Connection RADIUS Queries:**
   - Decouple the cross-database join in `PPPoESessionRepository` into separate queries.
   - Ensure `PPPoESyncService` manages transaction boundaries directly on `DB::connection('radius')`.
4. **Correct Voucher Expiration Logic:**
   - Separate batch shelf-life from service duration so vouchers remain redeemable after generation.
5. **Implement Rate Limiting:**
   - Apply rate-limiting middleware to `/hotspot/voucher/redeem` and `/hotspot/quick-connect`.

### Longer-Term Structural Improvements (Within 1 Month)
1. **Asynchronous Queue-Backed Worker Architecture:**
   - Offload TalkSasa SMS transmissions and MikroTik session queries to queued background jobs (`Queue::push`).
2. **Deterministic Sequence Numbering:**
   - Replace `rand()`-based invoice and account numbering with sequence generators to eliminate collision risks.
3. **Implement Full Daraja STK Query Reconciliation:**
   - Finalize the STK query loop in `hotspot:reconcile` to automatically resolve pending payments affected by dropped callbacks.
4. **Automated Integration & Security Testing:**
   - Add integration tests covering multi-tenant isolation, forged callback rejection, and concurrent payment processing.

---

## Detailed Engineering Implementation Blueprint & Phase-by-Phase Execution Guide

To resolve all confirmed defects without destabilizing active hotspot and PPPoE subscribers or breaking active production billing, execute the remediation across five strictly sequenced phases.

```
Phase 1: Financial & Perimeter Lockdown (Immediate)
   └── Disable demo payments, secure webhook secrets, mask checkout IDs, gate SMS awards
Phase 2: Multi-Tenant Scoping & Policy Framework (Core Security)
   └── Global TenantScope, fix registration fallback, create Eloquent policies
Phase 3: Captive Portal & Credential Hardening (Access Control)
   └── Auto-connect cookie encryption, eliminate cleartext passwords, fix voucher shelf life
Phase 4: Database Integrity & FreeRADIUS Decoupling (Data Layer)
   └── RADIUS transactions, cross-DB query decoupling, sequential numbering, DB unique constraints
Phase 5: Resilience, Queues & Out-of-Band Reconciliation (Scalability)
   └── Asynchronous SMS queue, chunked lifecycle cron, Daraja STK Query reconciliation daemon
```

---

### Phase 1: Perimeter Lockdown & Financial Protection
**Primary Target:** Prevent revenue loss, stop unpaid FreeRADIUS provisioning, and restrict wallet exploitation.

#### Step 1.1: Restrict Demo Payment Endpoints (SEC-06)
- **Files:**
  - `app/Http/Controllers/PlatformBillingController.php`
  - `app/Http/Controllers/PaymentSettlementController.php`
  - `app/Modules/Billing/Controllers/InvoiceController.php`
  - `routes/web.php`
- **Execution:**
  - In `PlatformBillingController::pay`, wrap `if ($method === 'demo')` with `abort_unless(app()->isLocal(), 403, 'Demo payment is only permitted in local environments.');`.
  - In `PaymentSettlementController::payDemo` and `InvoiceController::payDemo`, enforce `abort_unless(app()->isLocal(), 403);` or remove the routes from production routing tables.

#### Step 1.2: Authenticate and Sign Webhook Callbacks (SEC-01, SEC-02, FIN-01)
- **Files:**
  - `app/Http/Controllers/Payment/CallbackController.php`
  - `app/Modules/Outreach/Controllers/SmsApiController.php`
  - `app/Services/Payments/PaymentCallbackProcessor.php`
  - `app/Services/Licensing/PlatformLicensingService.php`
  - `app/Modules/Outreach/Services/SmsTopupService.php`
  - `routes/api.php`
  - `routes/web.php`
- **Execution:**
  - Register a cryptographically secure webhook secret token in `.env` (`MPESA_WEBHOOK_SECRET`).
  - Include the secret in the Safaricom callback URL: `/payment/callback/mpesa/{secretToken}`.
  - Add a callback verification middleware to check `hash_equals(config('services.mpesa.webhook_secret'), $secretToken)`.
  - In `PaymentController::initiate`, remove `checkout_request_id` from the public JSON response, returning an internal UUID or transaction token instead.
  - In `PlatformLicensingService::handleMpesaCallback` and `SmsTopupService::handleMpesaCallback`, mandate exact amount matching (`abs($paidAmount - $expectedAmount) < 0.01`) and reject callbacks missing `MpesaReceiptNumber` instead of generating fallback synthetic IDs (`MP_uniqid()`).

#### Step 1.3: Secure the SMS Unit Award Endpoint (SEC-09)
- **Files:**
  - `app/Modules/Outreach/Controllers/SmsApiController.php`
  - `routes/api.php`
- **Execution:**
  - Restrict `/api/outreach/award` with role-based authorization: `abort_unless($request->user()?->isSuperAdmin(), 403, 'Unauthorized.');`.

---

### Phase 2: Multi-Tenant Scoping & Policy Authorization
**Primary Target:** Enforce strict data isolation across competing ISPs and resolve broken Eloquent authorization checks.

#### Step 2.1: Remove Registration Privilege Escalation (SEC-03)
- **Files:**
  - `app/Models/User.php`
  - `app/Http/Controllers/Auth/RegisteredUserController.php`
  - `app/Http/Middleware/RequireActiveLicense.php`
- **Execution:**
  - In `User::getTenantIdAttribute()`, remove `$firstTenant = Tenant::first(); return $firstTenant ? (int) $firstTenant->id : null;`. If the user is unassociated with a tenant, return `null`.
  - In `RegisteredUserController::store()`, create an isolated tenant instance upon user registration, link the user in `tenant_users` with role `owner`, and assign initial permissions.
  - If the system is an invite-only ISP admin portal, disable the public `/register` route in `routes/auth.php`.

#### Step 2.2: Apply Global Tenant Scope (SEC-07)
- **Files:**
  - `app/Models/Scopes/TenantScope.php` (new)
  - `app/Models/Customer.php`
  - `app/Models/Payment.php`
  - `app/Models/Invoice.php`
  - `app/Models/Expense.php`
  - `app/Models/EquipmentInventory.php`
  - `app/Models/HotspotSite.php`
  - `app/Http/Controllers/PaymentSettlementController.php`
  - `app/Modules/Customers/Repositories/CustomerRepository.php`
- **Execution:**
  - Create `TenantScope` applying `$builder->where('tenant_id', auth()->user()?->tenant_id)`.
  - Attach `TenantScope` to all tenant-owned models using `static::addGlobalScope(new TenantScope);` via a reusable `BelongsToTenant` trait.
  - In `PaymentSettlementController`, replace raw un-scoped `DB::table('payments')` queries with scoped model queries or add explicit `where('p.tenant_id', auth()->user()->tenant_id)` clauses.
  - Replace hardcoded `$data['tenant_id'] = 1;` in `ExpenseController` and `EquipmentController` with `$data['tenant_id'] = auth()->user()->tenant_id;`.

#### Step 2.3: Create Customer and Resource Policies (REL-01)
- **Files:**
  - `app/Policies/CustomerPolicy.php` (new)
  - `app/Providers/AppServiceProvider.php`
- **Execution:**
  - Implement `CustomerPolicy` defining the `manage(User $user, Customer $customer)` method:
    ```php
    public function manage(User $user, Customer $customer): bool {
        return (int) $user->tenant_id === (int) $customer->tenant_id;
    }
    ```
  - Register `CustomerPolicy` in `AppServiceProvider` or rely on Laravel model-policy auto-discovery.

#### Step 2.4: Scope Bulk Compensation (BUS-02)
- **Files:**
  - `app/Modules/Customers/Controllers/CustomerController.php`
- **Execution:**
  - Scope `compensate()` queries strictly to `Customer::where('tenant_id', auth()->user()->tenant_id)`.

---

### Phase 3: Captive Portal Authentication & Credential Hardening
**Primary Target:** Prevent Wi-Fi subscriber impersonation, cleartext password harvesting, and voucher brute-forcing.

#### Step 3.1: Enforce Cookie Encryption & MAC Verification (SEC-04)
- **Files:**
  - `bootstrap/app.php`
  - `app/Http/Controllers/Hotspot/QuickConnectController.php`
- **Execution:**
  - Remove `'alphaconnect_autoconnect'` from the `encryptCookies(except: [...])` array in `bootstrap/app.php`.
  - In `QuickConnectController::checkAutoConnect`, remove the unencrypted JSON fallback.
  - Validate client MAC address from MikroTik captive portal query parameters (`mac` / `client_mac`) against `hotspot_access.mac_address`.

#### Step 3.2: Secure Hotspot Connect Handoff (SEC-05)
- **Files:**
  - `app/Http/Controllers/Hotspot/ConnectController.php`
  - `resources/views/hotspot/portal/connect_handoff.blade.php`
- **Execution:**
  - Remove `$accessId = $sessionAccessId ?? $request->input('access_id');`. Authorize strictly via `session('hotspot_access_id')`.
  - Never render decrypted FreeRADIUS cleartext passwords into public Blade views. If RouterOS HTTP-PAP/CHAP is required, trigger server-to-router session activation or submit dynamic one-time tokens.

#### Step 3.3: Protect Phone-Based Quick Connect (SEC-08)
- **Files:**
  - `app/Http/Controllers/Hotspot/QuickConnectController.php`
- **Execution:**
  - Disallow activating Wi-Fi access merely by providing a customer's phone number. Require an SMS one-time password (OTP) or device MAC address validation before binding the session.

#### Step 3.4: Fix Voucher Expiration & Enforce Rate Limiting (BUS-01, SEC-10)
- **Files:**
  - `app/Modules/Network/Controllers/VoucherController.php`
  - `routes/web.php`
- **Execution:**
  - In `VoucherController::generate`, set `expires_at` to a long-term shelf life (e.g., `now()->addDays(90)`). Only upon redemption should `hotspot_access.expires_at` be set to `now()->addMinutes($voucher->duration_minutes)`.
  - Increase voucher entropy from 5 characters to 8–10 characters.
  - Add `middleware('throttle:5,1')` to `/hotspot/voucher/redeem` and `/hotspot/quick-connect` in `routes/web.php`.

---

### Phase 4: Database Transactions & FreeRADIUS Decoupling
**Primary Target:** Maintain cross-database transaction atomicity, fix query builder connection exceptions, and enforce unique constraints.

#### Step 4.1: Synchronize FreeRADIUS Database Transactions (DAT-01)
- **Files:**
  - `app/Services/PPPoE/PPPoESyncService.php`
- **Execution:**
  - Bind transaction lifecycle directly to the `radius` connection:
    ```php
    DB::connection(self::RADIUS_CONNECTION)->beginTransaction();
    try {
        // radcheck, radreply, radusergroup updates
        DB::connection(self::RADIUS_CONNECTION)->commit();
    } catch (\Throwable $e) {
        DB::connection(self::RADIUS_CONNECTION)->rollBack();
        throw $e;
    }
    ```

#### Step 4.2: Decouple Cross-Database SQL Joins (DAT-02)
- **Files:**
  - `app/Repositories/PPPoESessionRepository.php`
- **Execution:**
  - In `getSessionsByCustomerId`, retrieve usernames on the default connection first:
    ```php
    $usernames = RadiusIdentity::where('customer_id', $customerId)->pluck('username')->all();
    if (empty($usernames)) return [];
    return DB::connection(self::RADIUS_CONNECTION)
        ->table('radacct')
        ->whereIn('username', $usernames)
        ->whereNull('acctstoptime')
        ->get();
    ```

#### Step 4.3: Implement Sequential Numbering & Unique DB Constraints (DAT-03, DAT-04)
- **Files:**
  - `app/Modules/Customers/Services/CustomerService.php`
  - `database/migrations/2026_10_23_000001_add_unique_constraint_to_payments_table.php` (new)
- **Execution:**
  - Replace `rand(1000, 9999)` with sequential generation: `sprintf('INV-%s-%06d', date('Y'), $nextSeq)`.
  - Add a migration creating a compound unique index on payments: `$table->unique(['tenant_id', 'mpesa_receipt_number'], 'uk_payments_tenant_receipt');`.

#### Step 4.4: Remove Production Mock Data (DAT-05)
- **Files:**
  - `app/Modules/Customers/Repositories/CustomerRepository.php`
- **Execution:**
  - Remove hardcoded mock sessions (`SES-90123-1`, `ALPHA1`) and fallback spend calculations (`1185`) from `enrichSubscriberProfile()`.

---

### Phase 5: Resilience, Queues & Out-of-Band Reconciliation
**Primary Target:** Guard against gateway timeouts, memory exhaustion, and lost webhook transactions.

#### Step 5.1: Asynchronous Queue-Backed SMS Dispatch & Polling (PER-01)
- **Files:**
  - `app/Jobs/SendOutreachSmsJob.php` (new)
  - `app/Modules/Outreach/Services/SmsSendService.php`
  - `app/Http/Controllers/ActiveSessionsController.php`
- **Execution:**
  - Refactor `SmsSendService::sendBulk` to dispatch queued jobs (`SendOutreachSmsJob::dispatch(...)`) rather than executing synchronous HTTP loops inside the web request lifecycle.
  - Cache MikroTik active session snapshots via a background polling worker rather than opening raw sockets during client HTTP polling.

#### Step 5.2: Memory-Safe Query Chunking in Cron Jobs (PER-02)
- **Files:**
  - `app/Console/Commands/PppoeLifecycleTick.php`
- **Execution:**
  - Replace `Customer::where(...)->get()` with `Customer::where(...)->chunkById(100, function ($customers) { ... });` to protect PHP memory limits.

#### Step 5.3: Active Daraja STK Query Reconciliation (FIN-02)
- **Files:**
  - `app/Console/Commands/ReconcileHotspotAccess.php`
  - `app/Services/Payments/DarajaClient.php`
- **Execution:**
  - Implement the STK query reconciliation loop in `ReconcileHotspotAccess::handle()`:
    ```php
    $stale = TransActionKe::where('status', 'pending')
        ->where('created_at', '<=', now()->subMinutes(2))
        ->where('created_at', '>=', now()->subHours(2))
        ->whereNotNull('checkout_request_id')
        ->get();
    foreach ($stale as $txn) {
        $response = $this->darajaClient->queryStkPush($txn->checkout_request_id);
        if (($response['ResultCode'] ?? null) === '0') {
            $this->callbackProcessor->processSyntheticSuccess($txn, $response);
        }
    }
    ```

---

## Verification and Automated Regression Suite

| Phase | Verification Command / Target | Success Criteria |
| :--- | :--- | :--- |
| **Phase 1** | `curl -X POST /payment/callback/mpesa -d '{"fake":"payload"}'` | Returns HTTP 401/403 Unauthorized |
| **Phase 1** | `curl -X POST /payments/1/pay -d '{"payment_method":"demo"}'` | Returns HTTP 403 Forbidden in production |
| **Phase 2** | `curl -H "Auth: Tenant_B" /api/customers` | Returns strictly Tenant B subscribers |
| **Phase 2** | `php artisan test --filter=CustomerPolicyTest` | Policy authorizes identical tenant; blocks cross-tenant |
| **Phase 3** | `curl /hotspot/autoconnect/check -H "Cookie: alphaconnect_autoconnect=raw_json"` | Rejected with HTTP 400/403; unencrypted cookies ignored |
| **Phase 3** | `curl /hotspot/connect?access_id=1` | Does not render cleartext FreeRADIUS passwords |
| **Phase 4** | `PPPoESessionRepository::getSessionsByCustomerId(1)` | Executes cleanly without cross-database join SQL exception |
| **Phase 4** | `php artisan migrate` | Adds unique index on `(tenant_id, mpesa_receipt_number)` |
| **Phase 5** | `php artisan pppoe:lifecycle-tick` | Memory usage remains constant via `chunkById()` |
| **Phase 5** | `php artisan hotspot:reconcile` | Successfully resolves dropped callbacks via Daraja STK Query |

