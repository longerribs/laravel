# Implementation Plan: SMS Top-Up Callback Security & Wallet Integrity

**Date:** 2026-12-07  
**Status:** Planned  
**Scope:** Fix critical M-Pesa SMS top-up callback forgery, lock down `/api/outreach/award`, enforce database-level idempotency, and add defense-in-depth caller verification.

---

## 1. Problem Summary & Verified Findings

1. **Forged Callback Credits Arbitrary Units (`SmsTopupService::handleMpesaCallback`)**
   - `initiateStkPush()` ([SmsTopupService.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsTopupService.php#L53-L88)) creates a `pending` `sms_topup_transactions` row with the requested `amount` and returns `checkout_request_id` to the authenticated tenant.
   - `POST /api/outreach/topup/callback` ([routes/api.php](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/api.php#L97)) is public, CSRF-exempt ([bootstrap/app.php](file:///c:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php#L39-L46)), and has no IP allowlist, secret token, or provider verification.
   - `handleMpesaCallback()` ([SmsTopupService.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsTopupService.php#L147-L167)) falls back to `'MP_' . uniqid()` when `MpesaReceiptNumber` is absent, reads `$paidAmount` from `CallbackMetadata`, overwrites `sms_topup_transactions.amount`, and computes/credits units from `$paidAmount`.
   - The same handler is also reachable via `POST /payment/callback/mpesa` when `CheckoutRequestID` is not a `TransActionKe` record ([PaymentCallbackProcessor.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Payments/PaymentCallbackProcessor.php#L61-L67)).

2. **Adjacent Arbitrary Credit Hole (`POST /api/outreach/award`)**
   - `SmsApiController::awardUnits()` ([SmsApiController.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Controllers/SmsApiController.php#L199-L219)) sits inside the `AuthenticateOutreachRequest` middleware group ([routes/api.php](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/api.php#L76-L92)), which authenticates any tenant session or tenant API key without any role or platform-operator check.
   - Any authenticated tenant can POST arbitrary `units` to credit their own wallet. Note: `User` currently has no `is_super_admin` or platform-operator role column, and no frontend Vue component calls `/api/outreach/award`.

3. **Missing Database & Service Idempotency**
   - In [2026_09_13_000001_create_outreach_sms_tables.php](file:///c:/xammp/htdocs/laravel/alphaconnect/database/migrations/2026_09_13_000001_create_outreach_sms_tables.php#L28-L133), `sms_topup_transactions.checkout_request_id` and `mpesa_receipt_number` have non-unique indexes, and `sms_wallet_ledger.reference` has a non-unique index.
   - `SmsWalletService::creditUnits()` ([SmsWalletService.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsWalletService.php#L201-L230)) does not check for prior credits with the same reference.

4. **Additional Codebase Observations**
   - `SmsTopupService::initiateStkPush()` reads `env('SMS_TOPUP_CALLBACK_URL')` directly ([SmsTopupService.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsTopupService.php#L68-L69)), which breaks when `php artisan config:cache` is enabled.
   - `SmsApiController::topupStatus()` ([SmsApiController.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Controllers/SmsApiController.php#L182-L193)) calls `checkStatus($checkoutId)` without scoping by `tenant_id`.
   - **External API constraint (Safaricom Daraja):** `/mpesa/stkpushquery/v1/query` (`DarajaClient::queryStkPush`) returns `ResponseCode`, `ResultCode` (`"0"` on success), and `ResultDesc`, **not** `Amount` or `MpesaReceiptNumber`. Therefore, `queryStkPush()` proves that Safaricom actually processed and succeeded the STK push, while amount integrity must be enforced against the stored `sms_topup_transactions.amount` set at initiation.

---

## 2. Ordered Implementation Steps

### Step 1: Database Migration for Audit Columns & Unique Constraints
Create a new migration (preflighted for existing duplicate non-null values before adding unique constraints):
1. On `sms_topup_transactions`:
   - Add `provider_amount` (`decimal(10, 2)`, nullable, after `amount`) to record the callback's reported amount without mutating `amount`.
   - Add `callback_source_ip` (`string(45)`, nullable) for forensic auditing.
   - Drop the existing non-unique indexes on `checkout_request_id` and `mpesa_receipt_number`, then add `unique` indexes on both columns (nullable unique allows multiple `NULL`s in MySQL/MariaDB).
2. On `sms_wallet_ledger`:
   - Preflight/deduplicate any existing duplicate `(tenant_id, entry_type, reference)` rows where `reference IS NOT NULL`.
   - Add a composite unique index on `['tenant_id', 'entry_type', 'reference']`.
3. Update `SmsTopupTransaction::$fillable` and `$casts` in [SmsTopupTransaction.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Models/SmsTopupTransaction.php) to include `provider_amount` and `callback_source_ip`.

### Step 2: Enforce Idempotency in `SmsWalletService::creditUnits()`
In [SmsWalletService.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsWalletService.php#L201-L230):
1. Inside the DB transaction, when a non-empty `$reference` is provided, check whether an `SmsWalletLedger` entry already exists for `['tenant_id' => $tenantId, 'entry_type' => 'credit', 'reference' => $reference]`. If it exists, return `true` (or `false` / idempotent no-op—align with callers) without incrementing `balance_units` or inserting a second ledger row.
2. Wrap the ledger insert + balance increment so a unique constraint violation (race condition) aborts cleanly without double-crediting.
3. Ensure `SmsTopupService` passes a deterministic, transaction-scoped reference (e.g., `"sms_topup:{$transaction->id}:{$mpesaReceipt}"`) rather than relying solely on the raw receipt string.

### Step 3: Harden `SmsTopupService` Validation, Immutability & Authoritative STK Query
In [SmsTopupService.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Outreach/Services/SmsTopupService.php) and [config/services.php](file:///c:/xammp/htdocs/laravel/alphaconnect/config/services.php):
1. **Configuration & Callback URL:**
   - Add `sms_topup_callback_url`, `sms_topup_callback_secret`, `callback_secret`, and `callback_ips` under `config('services.mpesa')` in `config/services.php`.
   - Replace `env('SMS_TOPUP_CALLBACK_URL')` in `initiateStkPush()` with `config('services.mpesa.sms_topup_callback_url')`, appending the configured secret token query parameter (`?k=<secret>`) if set.
2. **Authoritative STK Query Outside DB Locks:**
   - Before entering the `DB::transaction(... lockForUpdate())` block for a `ResultCode === 0` callback (or before crediting), call `$this->darajaClient->queryStkPush($checkoutRequestId)` **outside** any database transaction so row locks are never held across external HTTP calls.
   - Require the query response to confirm success (`(string) ($queryResult['ResultCode'] ?? '') === '0'`).
   - If the STK Query is transiently inconclusive (e.g. network error, missing `ResultCode`, or Safaricom "transaction still processing" code), do **not** credit immediately and do **not** permanently fail the transaction; leave it `pending` and dispatch a delayed reconciliation job (or rely on the scheduled reconciliation command) to re-query and settle.
   - If the STK Query returns a definitive non-zero failure `ResultCode` (e.g. `1032`, `1037`, `1`, `2001`), mark the transaction `failed` and reject the callback.
3. **Strict Callback Metadata Validation (Inside `DB::transaction` with `lockForUpdate()`):**
   - **Require `MpesaReceiptNumber`:** Remove `'MP_' . uniqid()`. Trim and require a non-empty alphanumeric receipt matching Safaricom format (e.g., `/^[A-Z0-9]{8,20}$/i`).
   - **Require & Compare `Amount`:** Reject if `CallbackMetadata` has no numeric `Amount`. Compare `(int) round((float) $metadata['Amount']) === (int) round((float) $transaction->amount)`. On mismatch, mark `status = 'failed'`, record `provider_amount` and `callback_payload`, log a security warning, and do not credit.
   - **Validate `TransactionDate`:** If provided, parse `YmdHis` (using `Africa/Nairobi` / app timezone) and reject timestamps earlier than `$transaction->created_at->subMinutes(5)` or more than 5 minutes in the future.
   - **Preserve `amount`:** Never overwrite `sms_topup_transactions.amount`. Store `$paidAmount` in `provider_amount` and the caller IP in `callback_source_ip`.
   - **Compute Units from Stored Amount:** Calculate `$unitsToCredit = $this->pricingService->calculateTopupUnits($transaction->tenant_id, (float) $transaction->amount)`.
4. **Fix `PaymentCallbackProcessor` Cross-Routing Transaction Boundary:**
   - In [PaymentCallbackProcessor.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Payments/PaymentCallbackProcessor.php#L61-L67), detect `SmsTopupTransaction` **before** opening the `TransActionKe` `DB::transaction` (or return a flag and invoke `SmsTopupService::handleMpesaCallback()` outside the outer transaction) so `queryStkPush()` runs outside DB locks and `SmsTopupService` owns its own transaction cleanly.
5. **Tenant-Scope `topupStatus()`:**
   - Pass `$tenantId` from `SmsApiController::topupStatus()` into `SmsTopupService::checkStatus(string $checkoutRequestId, int $tenantId)` and filter by `tenant_id` so tenants cannot query other tenants' transactions.

### Step 4: Caller-Authentication Middleware for M-Pesa Callback Routes
1. Create a middleware (e.g., `VerifyMpesaCallback`) that enforces:
   - **Secret Token Check:** Compare `$request->query('k')` (or configured query param) against `config('services.mpesa.sms_topup_callback_secret')` / `config('services.mpesa.callback_secret')` using `hash_equals()`. Reject with HTTP `403` when configured and missing/mismatched.
   - **Source IP Allowlist:** Check `$request->ip()` against `config('services.mpesa.callback_ips')` (populated from `MPESA_CALLBACK_IPS`, defaulting in production to Safaricom's official Daraja gateway IPv4 addresses) using Symfony `IpUtils::checkIp()`. Reject with HTTP `403` when non-empty and the IP is not allowlisted.
     - **Official Safaricom Callback IPs** ([Safaricom Getting Started guide](https://developer.safaricom.co.ke/apis/GettingStarted)):
       `196.201.214.200`, `196.201.214.206`, `196.201.214.207`, `196.201.214.208`, `196.201.213.114`, `196.201.213.44`, `196.201.212.127`, `196.201.212.129`, `196.201.212.136`, `196.201.212.138`, `196.201.212.69`, `196.201.212.74`
2. Attach this middleware to `POST /api/outreach/topup/callback` ([routes/api.php](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/api.php#L97)) and `POST /payment/callback/mpesa` ([routes/web.php](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/web.php#L88)), with separate or fallback secret config so hotspot/licensing callbacks are coordinated during rollout.
3. Pass `$request->ip()` into `SmsTopupService::handleMpesaCallback($payload, $request->ip())` so `callback_source_ip` is recorded.
4. Add rate limiting (`throttle:...`) to `POST /api/outreach/topup` to prevent pending-transaction flooding per tenant.

### Step 5: Lock Down `POST /api/outreach/award`
1. Remove `POST /api/outreach/award` from the tenant-authenticated `AuthenticateOutreachRequest` group in [routes/api.php](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/api.php#L87).
2. Gate it behind platform-operator-only authorization:
   - Add an `is_super_admin` boolean (default `false`) to `users` (or an explicit `EnsurePlatformOperator` middleware checking `auth:sanctum,web` + `$user->is_super_admin === true`), returning HTTP `403` for any regular tenant user and disallowing tenant API keys (`AuthenticateOutreachRequest`).
   - Require an explicit `tenant_id` in the validated payload (since an operator awards units to a target tenant rather than relying on `getTenantId()`).

### Step 6: Pending Top-Up Reconciliation Command & Schedule
1. Add an Artisan command (e.g., `sms:reconcile-topups`) following the pattern of `hotspot:reconcile` in [routes/console.php](file:///c:/xammp/htdocs/laravel/alphaconnect/routes/console.php):
   - Query `sms_topup_transactions` still in `pending` status older than a short grace window (e.g., 2 minutes).
   - Call `DarajaClient::queryStkPush()` for each; mark definitive failures (`1032`, `1037`, etc.) as `failed`, and expire stale pending rows older than a configured TTL (e.g., 24 hours).
   - For any transaction where Daraja reports `ResultCode === '0'` but the callback was missed, log an alert / settle only if authoritative receipt and amount can be verified (e.g., via Daraja Transaction Status API or operator review—never fabricate a receipt).

### Step 7: Automated Feature & Unit Test Suite
Create a dedicated feature test file (e.g., `tests/Feature/SmsTopupSecurityTest.php`) covering all required scenarios:
1. Forged callback with `Amount != requested` -> rejected, marked `failed`, zero wallet credit, `amount` unchanged.
2. Forged callback with huge `Amount` (e.g. `1000000`) -> rejected, zero wallet credit.
3. Missing or malformed `MpesaReceiptNumber` -> rejected, zero wallet credit.
4. Replayed completed callback (same `CheckoutRequestID` or same `MpesaReceiptNumber`) -> no double credit; ledger has single entry.
5. `queryStkPush()` returns failed/cancelled/unknown while callback claims `ResultCode: 0` -> rejected, no credit.
6. Valid callback + mocked `queryStkPush()` returning `ResultCode: "0"` -> credits `requested * clientRate` exactly once, stores `provider_amount` and `callback_source_ip`.
7. Same exploit attempted via `POST /payment/callback/mpesa` fallback -> equally blocked/validated.
8. Regular tenant user or tenant API key calling `POST /api/outreach/award` -> HTTP `403` (or `401` if API keys are excluded).
9. Invalid/missing callback URL secret token or non-allowlisted source IP -> HTTP `403`.
10. Tenant A calling `GET /api/outreach/topup/status` with Tenant B's `checkout_request_id` -> `not_found`.

---

## 3. Edge Cases to Handle

- **Daraja STK Query Lag:** Safaricom's callback occasionally arrives seconds before `stkpushquery` reflects `ResultCode: "0"`. Do not permanently fail a transaction on transient query lag; keep it `pending` for a short-delay retry job or `sms:reconcile-topups`.
- **Nested DB Transactions:** `PaymentCallbackProcessor::process()` currently wraps its logic in `DB::transaction()`. Calling `SmsTopupService::handleMpesaCallback()` from inside that transaction would hold locks during `queryStkPush()`. Route SMS top-ups out of `PaymentCallbackProcessor` *before* opening the `TransActionKe` transaction.
- **Reverse Proxies / Load Balancers:** `VerifyMpesaCallback` relies on `$request->ip()`. Ensure Laravel `TrustProxies` is configured in production so `$request->ip()` reflects Safaricom's egress IP rather than Nginx/Cloudflare/ngrok.
- **Integer vs. Decimal KES Amounts:** Daraja `initiateStkPush()` rounds `Amount` to `max(1, (int) round($amount))` ([DarajaClient.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Services/Payments/DarajaClient.php#L113)). Ensure top-up initiation either validates integer KES amounts or compares using `(int) round(...)` consistently.
- **Existing Test Fixtures & Data:** `AdversarialHotspotJourneyTest` uses hyphenated mock receipts (`ADV-RECEIPT-001`), and `OutreachSmsTest` calls `creditUnits($tenantId, 100, 'test_cred', ...)`. Ensure receipt regex and ledger unique index preflight do not break existing tests or production rows.
- **Config Caching:** Moving `SMS_TOPUP_CALLBACK_URL` and callback secrets into `config/services.php` prevents `env()` returning `null` under `php artisan config:cache`.

---

## 4. Open Questions & Recommended Decisions

1. **Platform Operator Identity Model:** There is currently no `is_super_admin` column or platform-admin middleware in `User` ([User.php](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Models/User.php)). Should `/api/outreach/award` be gated by a new `users.is_super_admin` flag (plus `EnsurePlatformOperator` middleware), an env-configured allowlist (`PLATFORM_ADMIN_EMAILS`), or removed from HTTP routes entirely in favor of an Artisan command?
   - **Recommended (Best Use Case):** Remove `POST /api/outreach/award` from the `AuthenticateOutreachRequest` group immediately, and gate it behind a new `users.is_super_admin` boolean column + `EnsurePlatformOperator` middleware (`auth:sanctum,web` only, disallowing tenant API keys). Since no frontend UI currently calls `/api/outreach/award`, also provide an Artisan command (e.g., `sms:award-units {tenant_id} {units} {--reason=}`) so operators have a safe CLI workflow immediately while keeping the HTTP endpoint locked down for future admin-panel use.
2. **Rollout Coordination on `/payment/callback/mpesa`:** Adding `VerifyMpesaCallback` (IP allowlist + secret token) to `/payment/callback/mpesa` will also affect hotspot and platform-license callbacks unless `MPESA_CALLBACK_URL` in `.env` and Safaricom's portal/callback configuration are updated simultaneously. Should Phase 1 ship service-layer validation + `/award` lockdown first while `MPESA_CALLBACK_IPS` and URL secrets are staged?
   - **Recommended (Best Approach):** Yes—use a two-phase rollout. **Phase 1 (Immediate):** deploy service-layer amount/receipt validation, immutable `amount`, database idempotency constraints, tenant-scoped `topupStatus()`, and `/api/outreach/award` lockdown. This closes the live free-credit exploit in hours without risking disruption to active hotspot/licensing callbacks. **Phase 2 (Coordinated):** stage `MPESA_CALLBACK_IPS` (Safaricom's 12 gateway IPs) and secret-token callback URLs (`SMS_TOPUP_CALLBACK_URL` / `MPESA_CALLBACK_URL`) alongside `VerifyMpesaCallback`, `DarajaClient::queryStkPush()` verification, and `sms:reconcile-topups`.
3. **Production Data Preflight:** Have any duplicate `checkout_request_id`, `mpesa_receipt_number`, or `(tenant_id, entry_type, reference)` rows already been recorded in production from past `MP_` fallbacks or retries? A read-only preflight query should be run before applying the unique index migration.
   - **Recommended (Best Approach):** Run a read-only `GROUP BY ... HAVING COUNT(*) > 1` preflight check on `sms_topup_transactions` (`checkout_request_id`, `mpesa_receipt_number`) and `sms_wallet_ledger` (`tenant_id, entry_type, reference`) before deploying. If any historical duplicates exist, deterministically suffix or archive the duplicate `reference`/`mpesa_receipt_number` values in a pre-index step so `php artisan migrate --force` succeeds cleanly without failing on unique-index creation.

