I’ll review the implemented Phase 2 slice as a code review, prioritizing correctness and security over the summary claims. I’ll inspect the payment correlation, callback idempotency, voucher locking, RADIUS synchronization, RouterOS handoff, routes/CSRF, and the new tests, then report findings by severity with exact file references.

The review has uncovered several correctness issues despite the implementation summary claiming completion. The most serious are not cosmetic: untrusted site/transaction selection, callback processing before amount/receipt validation, public polling disclosure, and activation being marked successful even when RADIUS synchronization fails. I’m checking the remaining route and payment-client details to ensure the final findings cover the full request path and do not overstate anything.



## Findings

### Critical: Payment amount is not verified

`PaymentCallbackProcessor.php` accepts the callback’s `Amount` and overwrites `trans_amount` without comparing it with the original plan amount.

A forged or incorrect successful callback could activate a KES 800 package after paying KES 1, or even activate access when the callback omits the amount because it falls back to the stored amount.

**Required fix:** compare callback amount against the original transaction amount and the authoritative plan price before marking the transaction completed. Reject missing receipt and missing amount instead of generating a fake receipt with `uniqid()`.

---

### Critical: Public polling exposes transaction and access data

`PaymentController.php` allows anyone to query another transaction using either `transaction_id` or `checkout_id`.

It returns:

- Payment amount
- M-Pesa receipt
- Access ID
- RADIUS username
- Expiry time

There is no signed purchase token, session binding, phone verification, or authorization check.

**Required fix:** polling must require a short-lived signed token tied to the original hotspot session and transaction. Never allow bare transaction IDs to authorize polling.

---

### Critical: Site and plan ownership are not enforced

`PaymentController.php` loads any plan by ID and any site by `site_code`. It does not verify:

- Plan belongs to the site tenant
- Plan is active and hotspot-compatible
- Site is active
- Router belongs to the same tenant

If no site is provided, it silently selects the first active site.

`PortalController.php` has the same unsafe fallback behavior.

**Required fix:** resolve site from the signed hotspot context, require an active site, and query the plan using tenant ownership plus `active`, `public`, and hotspot visibility conditions.

---

### Critical: RADIUS failure still produces active access

`AccessActivationService.php` marks access as `active` before RADIUS synchronization. `HotspotRadiusSyncService.php` catches RADIUS errors and returns `success: false` instead of throwing.

As a result:

- Payment may be marked completed.
- Voucher may be marked used.
- Access may be marked active.
- RADIUS may contain no usable authorization.

This is especially dangerous in `VoucherRedemptionService.php`, where activation occurs inside the voucher database transaction but RADIUS is an external database.

**Required fix:** use explicit states such as `pending`, `provisioning`, `active`, and `failed`. Commit the AlphaConnect transaction first, then queue RADIUS synchronization. Mark access active only after successful RADIUS synchronization.

---




### High: Payment initiation leaves transactions pending after provider failure

`PaymentController.php` returns an error when STK initiation fails but does not update the transaction or access status.

The result is a permanently pending transaction and pending access record.

**Required fix:** mark the transaction and access as failed, or use a clear retryable state. Also avoid keeping a database transaction open while making the external Daraja request.

---

### High: Existing unsafe RADIUS synchronization remains active

`HotspotAccess.php` still contains the old synchronization implementation. `SyncHotspotAccessToFreeradius.php` can synchronize every `pending` access.

This can authorize unconfirmed purchases independently of the new callback flow.

The old implementation also:

- Generates a new random password on every sync.
- Calculates timeout from `starts_at`, not remaining time.
- Writes per-user timeout data into shared `radgroupreply`.
- Uses its own application transaction while writing to the separate RADIUS database.

**Required fix:** remove, disable, or redirect this legacy path to the new activation service before production use.

---

### Medium: Voucher redemption is not fully site-scoped

`VoucherRedemptionService.php` searches vouchers only by code. It checks tenant mismatch only after finding the voucher.

It does not verify that:

- Voucher belongs to the requested site.
- Voucher router matches the site router.
- Voucher plan belongs to the voucher tenant.
- Voucher plan is still valid.

**Required fix:** include tenant/site/router constraints in the locked query and validate the plan relationship before redemption.

---

### Medium: Voucher phone number is stored unnormalized

`VoucherRedemptionService.php` stores the raw phone value. Payment flow normalizes phones, but voucher flow does not.

This can create duplicate customers for:

```text
0712345678
+254712345678
254712345678
```

**Required fix:** use the same strict phone normalization and validation service for both payment and voucher flows.

---

### Medium: Native API session listing is not site-specific

`HotspotSessionService.php` lists every active HotSpot session on the router, even when the router serves multiple configured sites or HotSpot servers.

The service does not filter by the site’s `hotspot_server_name`.

**Required fix:** filter or validate the RouterOS `server` field against the site’s configured HotSpot server before returning or disconnecting a session.

---

### Medium: RouterOS credentials are returned to browser responses

`AccessActivationService.php` returns the RADIUS password in the activation result. This can become part of the JSON response from payment or voucher endpoints.

The password should only be delivered through a one-time, server-rendered RouterOS login handoff.

**Required fix:** never return credentials in API JSON. Store them securely and consume them once through the controlled handoff flow.

---

### Medium: Broad CSRF exemption

`bootstrap/app.php` exempts all `api/*` routes from CSRF protection, even though the application’s API routes are not necessarily all authenticated API endpoints.

**Required fix:** exempt only the Daraja callback route, and protect public browser routes using signed hotspot context, rate limits, and origin/session validation.

---

### Medium: Migration adds redundant circular relationships

`2026_09_03_000002_extend_hotspot_payment_correlation.php` adds `trans_actions_ke.hotspot_access_id`, while `hotspot_accesses.transaction_id` already links back to the transaction.

This creates two sources of truth for the same relationship and can cause inconsistent records.

**Required fix:** use one canonical relationship, preferably `hotspot_accesses.transaction_id`, unless there is a strong reason to retain the reverse pointer. If both remain, enforce consistency in application services.

## Test Gaps

The tests do not currently cover the most important failure paths:

- Wrong callback amount
- Missing receipt
- Duplicate receipt
- Unknown checkout ID
- Callback replay
- Cross-tenant plan/site access
- Polling another transaction
- Daraja initiation failure
- RADIUS synchronization failure
- Concurrent voucher redemption
- Credential exposure
- RouterOS session scoping

The existing tests mainly verify successful happy paths, so their passing result does not establish that the implementation is production-safe.

## Summary

The package usage itself is broadly correct for Native RouterOS API operations such as active HotSpot session reads and disconnects. However, the Phase 2 implementation is not yet correct end to end. Payment validation, polling authorization, tenant isolation, callback handling, and RADIUS failure state management must be fixed before enabling real payments or voucher access.