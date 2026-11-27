# Phase 2 Implementation Review

## Review Scope

This review re-checks the claimed Phase 2 fixes against the current AlphaConnect implementation. It covers Daraja payment initiation and callbacks, polling, voucher redemption, access activation, FreeRADIUS synchronization, RouterOS session handling, CSRF configuration, migrations, and feature tests.

## Verdict

The implementation is improved but is **not yet production-ready**. Several important findings from the previous review remain unresolved, and one new database-state defect prevents the advertised provisioning flow from working against the supplied schema.

## Findings

### Critical: `provisioning` is not a valid database status

`AccessActivationService` writes `provisioning` to `hotspot_accesses.status`, but the table enum only allows `pending`, `active`, `expired`, `cancelled`, and `failed`.

Affected files:

- `app/Services/Hotspot/AccessActivationService.php`
- `database/migrations/2026_08_14_000011_create_hotspot_accesses_table.php`

With the supplied MariaDB schema and strict SQL mode, the update to `provisioning` can fail before the RADIUS call. The catch block then attempts to write `failed`, so successful payment or voucher activation can become a failure without ever attempting authorization.

**Required action:** either add `provisioning` to the application enum through a migration, or use only existing statuses and introduce a separate synchronization state. The migration and model/service vocabulary must agree.

---

### Critical: Payment is marked completed before access activation succeeds

`PaymentCallbackProcessor` changes the transaction to `completed` and creates a completed `Payment` before calling `AccessActivationService`.

Affected file:

- `app/Services/Payments/PaymentCallbackProcessor.php`

If RADIUS synchronization fails, the access becomes `failed`, but the transaction and payment remain completed. A later retry sees the transaction as no longer pending and will not retry activation. The customer has paid, but the system has lost the automatic recovery path.

**Required action:** separate payment confirmation from access provisioning. Mark payment completed, leave access in a retryable provisioning state, and dispatch an activation job after commit. Do not use a callback retry as the only activation retry mechanism.

---

### Critical: Callback amount is not checked against the authoritative plan price

The callback validates the provider amount only against `trans_actions_ke.trans_amount`.

Affected file:

- `app/Services/Payments/PaymentCallbackProcessor.php`

The original transaction amount could be incorrect because payment initiation currently casts the plan price to a float and stores it without an independent plan check in the callback. The callback also accepts overpayment because it checks only `amountPaid < expectedAmount`.

**Required action:** reload the linked active hotspot plan inside the locked callback transaction and require the callback amount to equal the authoritative amount according to the chosen overpayment policy. Missing `Amount` must fail closed.

---

### Critical: Public polling is still not cryptographically bound to a purchase

`PaymentController::checkStatus` uses session keys such as `hotspot_auth_purchase_{checkoutId}`. It is not a signed, short-lived token. It also contains an explicit `app()->environment('testing')` bypass.

Affected file:

- `app/Http/Controllers/Hotspot/PaymentController.php`

The testing bypass is dangerous if configuration is misclassified or if the endpoint is exercised in a non-production environment containing real data. The session entry has no expiry check and is not bound to the site, browser device, or transaction checkout ID after lookup.

**Required action:** issue a signed, expiring polling token tied to transaction ID, tenant/site, normalized phone hash, and session ID. Remove the environment bypass and use a test-only authentication fixture or mocked authorization.

---

### Critical: Site resolution still trusts browser input

Payment and portal controllers still accept `site_code`, `site_id`, or `site` from the request and use the first active site when the portal request has no site.

Affected files:

- `app/Http/Controllers/Hotspot/PortalController.php`
- `app/Http/Controllers/Hotspot/PaymentController.php`

A site code in a browser query is a lookup hint, not proof that the request came through that router. This permits cross-site presentation and can select a different tenant's site if site codes or request context are manipulated.

**Required action:** establish the site through a signed deployment context or a controlled router/NAS mapping. Reject missing context for purchase operations. Do not default to the first active site for a public captive flow.

---

### Critical: Callback exception handling acknowledges failures as accepted

`CallbackController` returns `ResultCode: 0` for invalid payloads, unknown transactions, validation failures, and internal exceptions.

Affected file:

- `app/Http/Controllers/Payment/CallbackController.php`

This makes invalid or failed processing appear successfully received and can prevent useful provider retry behavior. It also hides operational failure from the provider contract.

**Required action:** validate the payload at the boundary, return the provider-required acknowledgement only for a validly accepted callback, and queue heavy activation work after a fast acknowledgement. Record invalid/unknown callbacks separately without activating access.

---

### High: Sensitive payment payloads are still written to logs

The full callback payload is logged before validation, and the full payload is also included in exception logging.

Affected files:

- `app/Services/Payments/PaymentCallbackProcessor.php`
- `app/Http/Controllers/Payment/CallbackController.php`

Callback data contains phone numbers, receipt numbers, merchant identifiers, and payment details.

**Required action:** remove raw payloads from logs. Log only internal transaction ID, checkout ID, result code, and a sanitized failure reason. Keep protected audit storage separate from application logs.

---

### High: `PaymentController` still uses `uniqid()` for payment correlation

Payment initiation creates `trans_id` using `uniqid()`.

Affected file:

- `app/Http/Controllers/Hotspot/PaymentController.php`

`uniqid()` is predictable and is not a suitable payment or idempotency identifier.

**Required action:** use `Str::uuid()` or `random_bytes()` with a documented format. Add an idempotency key for repeated customer submissions.

---

### High: Missing checkout ID can still be treated as successful STK initiation

`DarajaClient` reports success based on `ResponseCode === 0`, while `PaymentController` stores a nullable checkout ID and still returns success.

Affected files:

- `app/Services/Payments/DarajaClient.php`
- `app/Http/Controllers/Hotspot/PaymentController.php`

Without `CheckoutRequestID`, the callback cannot correlate the payment and polling cannot reliably work.

**Required action:** require both `CheckoutRequestID` and `MerchantRequestID` for an accepted initiation response; otherwise mark the local attempt failed or retryable.

---

### High: Customer fallback to ID `1` can assign money to the wrong customer

The callback uses `customer_id ?: 1` when creating `Payment`.

Affected file:

- `app/Services/Payments/PaymentCallbackProcessor.php`

This can create a payment against an unrelated customer and masks broken transaction data.

**Required action:** require a valid tenant-scoped customer before creating the payment. If the customer cannot be resolved, fail the application transaction and send the case to reconciliation.

---

### High: Voucher redemption performs external RADIUS writes inside the application transaction

`VoucherRedemptionService` marks the voucher used and creates access, then calls activation before the application transaction commits. The RADIUS database is a separate connection and is not part of the same transaction.

Affected file:

- `app/Services/Hotspot/VoucherRedemptionService.php`

If RADIUS writes partially succeed and the application transaction later rolls back, RADIUS rows remain while the voucher may become available again. A retry can then reuse the same username with inconsistent state.

**Required action:** commit voucher and access state first, dispatch activation after commit, and make RADIUS synchronization idempotent with cleanup/reconciliation.

---

### High: Access activation exposes a password through service/model results

`HotspotRadiusSyncService::sync()` returns the RADIUS password, and the model delegates directly to that service.

Affected files:

- `app/Services/Radius/HotspotRadiusSyncService.php`
- `app/Models/HotspotAccess.php`

Even if the current controller does not always serialize it, this result is available to callers and is easy to leak through future JSON responses or logs.

**Required action:** use a dedicated, one-time credential handoff object or server-side session. Do not return passwords from general synchronization methods.

---

### High: Stable credentials are derived from the application key and access identity

The RADIUS password is deterministically derived from username, tenant ID, and `APP_KEY`.

Affected file:

- `app/Services/Radius/HotspotRadiusSyncService.php`

If the application key or username is exposed, credentials for active users can be reproduced. This also prevents deliberate credential rotation and complicates secret management.

**Required action:** generate a random credential once, encrypt it in application storage if the login handoff requires it, and reuse it during idempotent synchronization. Rotate only through an explicit operation.

---

### Medium: Voucher plan validation is incomplete

Voucher redemption checks that the linked plan is active but does not fully enforce hotspot compatibility, plan tenant ownership, site activity, or a required site/router association.

Affected file:

- `app/Services/Hotspot/VoucherRedemptionService.php`

A voucher with a null router can be redeemed on any site in the same tenant, and a missing site can create an entitlement with no site or router.

**Required action:** validate active site, tenant, hotspot-compatible plan, and explicit router rules in the locked query. Reject ambiguous public redemption context.

---

### Medium: Voucher status compatibility remains unresolved

The supplied SQL dump uses `available|used|expired|disabled`, while older migrations and some code paths still refer to `unused|errored`.

Affected files:

- `database/migrations/2026_08_13_132039_create_hotspot_vouchers_table.php`
- `app/Modules/Network/Controllers/VoucherController.php`
- `app/Services/Hotspot/VoucherRedemptionService.php`

The new service accepts both vocabularies, but the admin controller still queries and validates the old values. This leaves inconsistent counts, filters, and redemption behavior.

**Required action:** run a guarded data migration and standardize every model scope, controller validation rule, seeder, and test on one vocabulary.

---

### Medium: Payment and access relationship has two sources of truth

The schema contains both `hotspot_accesses.transaction_id` and `trans_actions_ke.hotspot_access_id`.

Affected files:

- `database/migrations/2026_09_03_000002_extend_hotspot_payment_correlation.php`
- `app/Models/TransActionKe.php`
- `app/Models/HotspotAccess.php`

The relationship on `TransActionKe` is declared as `belongsTo`, although the transaction-side reverse pointer is logically a `hasOne` relationship. Both pointers can diverge.

**Required action:** choose one canonical foreign key, preferably `hotspot_accesses.transaction_id`, and remove or strictly synchronize the reverse pointer.

---

### Medium: `HotspotSessionService` scopes only when configured

The RouterOS Native API session service filters by `hotspot_server_name` only when the field is present.

Affected file:

- `app/Services/RouterOs/HotspotSessionService.php`

For a router serving multiple HotSpot servers, a site without this field receives all router sessions. The disconnect method is safer because it verifies the returned session, but it still cannot prove site ownership when no server name is configured.

**Required action:** require `hotspot_server_name` for multi-server routers or fail closed for site-specific session operations.

---

### Medium: FreeRADIUS synchronization is not transactionally consistent or cleanup-complete

`HotspotRadiusSyncService` performs multiple writes across `radcheck`, `radreply`, and `radusergroup` without a RADIUS transaction and does not remove stale per-user attributes when plans or access states change.

Affected file:

- `app/Services/Radius/HotspotRadiusSyncService.php`

The application database and RADIUS database cannot share one transaction, but the service still needs a retry-safe operation, reconciliation status, and cleanup strategy.

**Required action:** add an explicit sync state/job, use a RADIUS connection transaction where supported, make writes idempotent, and remove authorization when access expires or is cancelled.

---

### Medium: Tests cover happy paths but not the dangerous paths

The current tests cover successful payment, immediate STK failure, one tenant mismatch, one underpayment, duplicate receipt, successful voucher redemption, used voucher, and router mismatch. They do not prove:

- `provisioning` works against the real status enum.
- Callback replay after payment completion.
- Overpayment policy and authoritative plan-price verification.
- Missing receipt or missing amount.
- Unknown callback acknowledgement behavior.
- Polling from another session or another transaction.
- Expired polling token.
- Duplicate payment submission/idempotency.
- RADIUS partial failure and retry.
- Voucher concurrency with two simultaneous redemptions.
- Missing site/router rejection.
- Stable credential reuse and no password exposure.
- RouterOS session behavior with multiple HotSpot servers.

## What Is Correct

- The application and FreeRADIUS databases remain separate.
- The RouterOS package is used through `RouterOS\\Client` and `RouterOS\\Query` for native HotSpot operations.
- Native API is correctly positioned for `/ip/hotspot/active` reads and removals.
- REST is correctly documented as a separate future configuration adapter.
- RouterOS static page generation is separated from Laravel portal rendering.
- The callback correlation columns and application-side relationships are directionally appropriate.
- The code uses parameterized Eloquent/query-builder operations rather than interpolated SQL.

## Required Completion Order

1. Fix the invalid `provisioning` status or remove it from the state machine.
2. Move activation/RADIUS work after the application transaction and add retryable jobs.
3. Remove public polling bypasses and use signed expiring purchase tokens.
4. Enforce server-established site context and tenant-safe plan/voucher queries.
5. Make callback verification fail closed and remove raw sensitive logs.
6. Replace `uniqid()` and the customer ID `1` fallback.
7. Standardize voucher statuses and remove duplicate relationship sources of truth.
8. Add the missing failure/concurrency/security tests.

## Verification Status

The review report was created from static inspection of the current files. The implementation summary's previous unit/build checks do not cover all findings above. A full test run, migration run against the current MariaDB database, and a lab RouterOS/FreeRADIUS integration test are still required before production enablement.

## Fix First: Payment And Connection Readiness

The following order is required for a smooth payment-to-internet flow. Do not enable real customer payments before the first five items are complete.

### 1. Align the access state machine with the live database

The current `alphaconnect.sql` dump defines `hotspot_accesses.status` as:

```text
pending | active | expired | cancelled | failed
```

The application writes `provisioning`. Add that state through a migration, or use a separate synchronization-status field. The code, migration, dump, tests, and admin display must use the same vocabulary.

### 2. Make payment correlation reliable

The dump contains `trans_actions_ke.checkout_request_id`, `merchant_request_id`, and the linked plan/site/router/access columns, but `checkout_request_id` is only indexed. Add a unique constraint for non-null checkout IDs where supported, replace `uniqid()` with a cryptographically random reference, and require Daraja to return a valid checkout ID before reporting initiation success.

Keep `hotspot_accesses.transaction_id` as the canonical payment relationship. The reverse `trans_actions_ke.hotspot_access_id` pointer should either be removed in a later migration or validated against the access record every time.

### 3. Separate callback acknowledgement from activation

The callback should quickly validate and record the Daraja result, mark the payment ledger correctly, and dispatch activation after the AlphaConnect transaction commits. RADIUS synchronization and RouterOS operations must not run inside the callback transaction.

The activation job must be retryable and idempotent. A temporary RADIUS outage must result in a retryable access state, not a permanently completed payment with failed access.

### 4. Verify the authoritative payment amount

On callback, reload the linked tenant-scoped hotspot plan from `plans` and compare its price with the originally stored transaction amount and the Daraja callback amount. Decide explicitly whether overpayment is accepted; underpayment must always fail. Missing amount, receipt, checkout ID, phone, or merchant correlation must fail closed.

The live dump stores plan price in `plans.price`, not `price_kes`, and duration in `plans.duration_hours`. Do not use the standalone template columns `price_kes`, `duration_minutes`, or `radius_group_name` for AlphaConnect purchases.

### 5. Secure portal context and status polling

`hotspot_sites` contains the authoritative `tenant_id`, `router_id`, `site_code`, `nas_identifier`, and `hotspot_server_name`. A public request must not select an arbitrary site by browser input or silently fall back to the first active site.

Create a short-lived signed context containing the site, tenant, router, MAC/IP, destination, and session identifier. Use a separate short-lived signed polling token tied to the transaction. Remove testing authentication bypasses from production code and return only status fields, never credentials, raw callback data, amounts, or internal IDs that are not required by the portal.

### 6. Complete RADIUS authorization safely

The FreeRADIUS schema remains external and unchanged. Use the existing `radius` connection only for parameterized data operations. Generate a random credential once, store it encrypted on the application side if a handoff needs it, and reuse it during retries.

Put per-user `Session-Timeout` and `Mikrotik-Rate-Limit` in `radreply`. Do not place per-user expiry in shared `radgroupreply`. Use a RADIUS connection transaction for the group/check/reply writes where supported, and add cleanup for expired, cancelled, or failed access.

### 7. Connect through the normal RouterOS/RADIUS path

`connect.php` should be implemented as a Laravel connection coordinator, not a second authentication database. It should reload a valid `HotspotAccess`, ensure RADIUS authorization is ready, and render a one-time POST to the validated RouterOS `login_link`.

The `evilfreelancer/routeros-api-php` package is appropriate for Native API operations such as `/ip/hotspot/active/print` and `/ip/hotspot/active/remove`. It is not the REST client and should not be used as an implicit file-upload mechanism. REST configuration, HTML bundle transfer, FreeRADIUS authorization, and RouterOS live-session control remain separate responsibilities.

### 8. Verify against the current dump before production

The supplied dump confirms:

- `hotspot_accesses` has no `provisioning` enum value.
- `routers.api_username` and `routers.secret_key` are null, so live RouterOS API calls cannot authenticate until credentials are configured.
- All three sites currently have `hotspot_server_name` set to null, so site-specific live-session filtering is incomplete for a multi-server router.
- `hotspot_vouchers` uses `available|used|expired|disabled`.
- `plans` uses `price`, `duration_hours`, `access_type`, and `is_hotspot_visible`.
- `payments` already contains `transaction_id`, but existing payment rows are legacy records with null transaction links.
- The application `radius_identities` table is not the FreeRADIUS `radcheck`/`radreply` schema.

Before launch, run the pending migrations against the same MariaDB schema represented by the dump, configure router API credentials and HotSpot server names, verify the separate RADIUS connection, and execute failure/replay/concurrency tests plus a lab RouterOS integration test.

## Readiness Gate

The payment-to-connection path is ready only when all of the following are true:

- [ ] Access state values match the database enum.
- [ ] Payment callbacks are idempotent and amount-verified.
- [ ] Payment activation is queued after commit and retryable.
- [ ] Public polling uses signed, expiring authorization.
- [ ] Site, tenant, plan, router, and voucher scope is enforced.
- [ ] RADIUS credentials are stable, protected, and cleaned up correctly.
- [ ] RouterOS API credentials are configured for the target router.
- [ ] Each multi-server site has a configured `hotspot_server_name`.
- [ ] Daraja sandbox callback and query flows pass.
- [ ] RouterOS/FreeRADIUS lab login, timeout, accounting, voucher, and disconnect flows pass.

## Follow-up Review: Claimed Fixes

The latest implementation addresses several earlier findings, but the payment-to-connection path is still **not ready for real customer payments**.

### Confirmed improvements

- `2026_09_03_000003_align_hotspot_access_state_machine.php` adds `provisioning` to the `hotspot_accesses.status` enum.
- The same migration adds `encrypted_radius_password` and a unique nullable `checkout_request_id` index.
- Payment correlation now uses `Str::uuid()` instead of `uniqid()`.
- Daraja initiation requires both `CheckoutRequestID` and `MerchantRequestID` before success is returned.
- Callback processing commits the payment ledger before dispatching `ActivateHotspotAccess`.
- RADIUS failures are retried by `ActivateHotspotAccess`, with terminal failure handled after retries are exhausted.
- RADIUS passwords are generated randomly once, encrypted in AlphaConnect, and no longer returned from `sync()`.
- Per-user `Session-Timeout` and `Mikrotik-Rate-Limit` are written to `radreply`, not shared `radgroupreply`.
- RouterOS active-session queries now use `hotspot_server_name` when configured.
- The current SQL dump contains `hotspot_accesses` status values compatible with the new migration after it is applied, and its payment correlation columns match the new model fields.

### Remaining blockers

#### 1. Callback exceptions still acknowledge the payment as accepted

`CallbackController` returns `ResultCode: 0` when `PaymentCallbackProcessor` throws. A malformed date, database failure, duplicate constraint, or activation-record error can therefore be acknowledged without recording the callback or scheduling activation.

**Fix first:** persist a lightweight callback receipt or queue a validated callback, then return the Daraja acknowledgement only after the callback has been safely accepted for processing. Do not log or return raw callback data.

#### 2. Callback verification is still incomplete

The processor validates receipt presence and rejects underpayment, but it does not consistently verify the callback phone against the transaction phone, merchant/shortcode against the configured tenant gateway, or the authoritative plan amount under an explicit exact-versus-overpayment policy. A malformed `TransactionDate` can also throw during processing.

**Fix first:** validate checkout ID, merchant ID, amount, normalized phone, receipt, transaction date, and tenant-scoped plan before settlement. Choose and document whether overpayment is accepted or routed to reconciliation.

#### 3. Activation job failure handling needs an explicit retry state

The job retries `pending` and `provisioning`, but `AccessActivationService` does not record attempt count, next retry time, or a structured provisioning status. RADIUS writes can partially succeed before a later write fails, and the retry may reuse the same credentials without a reconciliation record.

**Fix first:** add an application provisioning status/attempt record or structured metadata, wrap RADIUS writes in a RADIUS-side transaction where supported, and add reconciliation/cleanup for partial writes.

#### 4. Public portal site selection remains trust-sensitive

`PortalController` and `PaymentController` still accept `site`, `site_id`, or `site_code` from the browser. The current dump has three sites on one router and all three `hotspot_server_name` values are null. A browser can therefore choose another active site or tenant unless the portal context is established by a signed deployment token or a trusted router mapping.

**Fix first:** require a signed site context for payment and voucher operations, reject missing context, and populate `hotspot_server_name` for each multi-server site.

#### 5. The connection handoff must be independently authorized

`connect.php`/`ConnectController` must accept only a one-time activation token bound to the access, site, session, and expiry. An `access_id`, `username`, `password`, `link_login_only`, or `dst` from the request must never be sufficient. The RouterOS login URL must be validated against the server-side hotspot context to prevent credential forwarding or open redirects.

**Fix first:** remove all request-supplied credential and RouterOS URL fallbacks, consume a one-time server-side handoff, and verify the access belongs to the current hotspot session.

#### 6. The existing database snapshot requires operational configuration

The current dump shows:

- `routers.api_username` is null.
- `routers.secret_key` is null.
- All hotspot sites have `hotspot_server_name` set to null.
- Existing `payments` rows have `transaction_id` set to null because they are legacy records.
- FreeRADIUS remains a separate database and is not represented by AlphaConnect's `radius_identities` table.

**Fix first:** configure a least-privilege RouterOS API account, encrypt its password through the application model, map every site to its RouterOS HotSpot server, verify the separate RADIUS connection, and leave legacy payment rows unchanged unless a controlled reconciliation is required.

#### 7. Voucher state consistency still needs a complete migration

The live dump uses `available|used|expired|disabled`, while older migrations and the administrative `VoucherController` still reference `unused|errored`. The new redemption service accepting both values does not fix dashboard filters, counts, validation, or seeders.

**Fix first:** run one guarded enum/data migration and update every controller, scope, seeder, test, and UI label to the canonical dump vocabulary.

#### 8. Automated verification is still blocked in the current PHP environment

The focused feature tests previously failed before assertions because the active PHP CLI lacks the SQLite PDO driver. Passing syntax checks and a migration run do not prove the payment, callback, voucher, RADIUS, or RouterOS flows.

**Fix first:** enable `pdo_sqlite` for test execution or configure a disposable MariaDB test database, then run the failure, replay, concurrency, and RADIUS-isolation tests listed in this report.

## Updated Readiness Decision

The implementation is **partially complete**. The state-machine, deferred activation, credential storage, and retry scaffolding are in place. The system must remain disabled for real payment activation until callback failure handling, signed portal context, secure connection handoff, complete provider validation, voucher vocabulary migration, and executable integration tests are complete.
