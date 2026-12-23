# Hotspot Cumulative Metering — Problem Resolution & Architecture

**Date:** 2026-12-23
**Status:** PARTIALLY IMPLEMENTED — application authorization and accounting logic exist; FreeRADIUS/RouterOS release integration is not verified. `HOTSPOT_CUMULATIVE_PACKAGES_ENABLED` remains `false`.

::: warning Release gate
Do not enable cumulative package sales until the deployed FreeRADIUS mapping, RADIUS accounting schema, RouterOS limits, and disconnect behavior pass controlled end-to-end checks. This page documents application behavior; it does not claim that the live RADIUS/NAS path is configured.
:::

---

## 1. Earlier Problem Statement & How the Codebase Handles It

### Earlier Problem Statement
Cumulative hotspot packages promise customers a fixed amount of **connected time**, usable across reconnects, subject to a separate hard-validity deadline and optional data cap. Previously:
- Reconnects could be authorized from stale package balances because `HotspotRadiusSyncService` did not enforce per-login remaining balances.
- Periodic accounting (`hotspot:reconcile-accounting`) could lag behind a disconnect/reconnect, allowing customers to receive more time or data than purchased, or reconnect after exhaustion.
- Concurrent `Access-Request`s could race before `Accounting-Start` arrived, allowing multiple simultaneous sessions to consume one entitlement.
- Exhaustion relied on best-effort credential deletion without verifying router tenant ownership or active-session identity.

### How the Application Handles Each Risk
| Risk | Current application behavior | Status and main source paths |
|---|---|---|
| **Stale balance on reconnect** | `POST /api/internal/radius/authorize` checks entitlement status, remaining connected time, hard validity, remaining bytes, and access/site/router ownership. It returns JSON fields `session_timeout`, `remaining_bytes`, and `radius_class`; it does not itself emit RADIUS attributes. | **Implemented in application; FreeRADIUS mapping unverified.** `app/Http/Controllers/Internal/HotspotRadiusAuthorizationController.php`, `app/Services/Hotspot/HotspotRadiusAuthorizationService.php`, `app/Http/Middleware/VerifyHotspotRadiusAuthorizationToken.php` |
| **Open or unreconciled accounting** | Rejects an open `radacct` row and a stopped row when its stop time or final session-seconds/octet counters are ahead of the application's high-water values. Gigaword columns are included when present. The lookup fetches at most 501 rows (rejecting when more than 500 qualifying rows exist), requires a MySQL RADIUS connection, enforces a 1–3000 ms timeout with `max_execution_time` / optimizer hint, and fails closed on query errors. | **Implemented in application; actual database timeout behavior unverified.** `app/Services/Hotspot/RadiusActiveSessionLookup.php` |
| **Concurrent authorization** | Locks the `hotspot_accesses` row and stores a unique reservation ID, timestamps, and NAS IP in reservation columns on `hotspot_accesses` (`authorization_reservation_id`, `authorization_reserved_at`, `authorization_reservation_expires_at`, `authorization_reservation_nas_ip`). Both active and expired reservations block new authorization; a stale/ambiguous reservation is not automatically reclaimed after its TTL. Only the correlated release endpoint or matching `radacct.class` during accounting clears it. | **Implemented in application; FreeRADIUS Class propagation unverified.** `database/migrations/2026_12_23_000001_add_hotspot_authorization_reservations.php`, `app/Services/Hotspot/HotspotRadiusAuthorizationService.php`, `app/Services/Hotspot/CumulativeAccountingReconciler.php` |
| **Missing Class correlation** | `hotspot:reconcile-accounting` checks that the `radacct` table exists and requires columns `radacctid`, `acctuniqueid`, `nasipaddress`, `username`, `acctstarttime`, `acctsessiontime`, `acctinputoctets`, `acctoutputoctets`, `acctstoptime`, `acctupdatetime`, and `class`; it exits with failure if `radacct` or any required column is missing. | **Schema prerequisite implemented; deployed schema and Class persistence unverified.** `app/Console/Commands/ReconcileCumulativeAccounting.php` |
| **Exhaustion and disconnects** | Accounting or expiry processing marks access terminal, revokes RADIUS credentials, and attempts a session-specific RouterOS removal. The callers validate router tenant ownership and expected username; failures leave `router_disconnect_pending` for retry. | **Application behavior implemented; RouterOS semantics unverified.** `app/Services/Hotspot/CumulativeAccountingReconciler.php`, `app/Services/Hotspot/AccessExpiryService.php`, `app/Services/RouterOs/HotspotSessionService.php` |

---

## 2. Reconnection & Guardrail Enforcement Components

### What Handles Reconnection with an Active Package
- **`HotspotRadiusAuthorizationController` & `HotspotRadiusAuthorizationService`:**
  1. Verifies the internal shared token (`VerifyHotspotRadiusAuthorizationToken`).
  2. Validates the unique per-access identity (`hotspot_access_{id}` with `shared_users = 1`), tenant/router ownership, `status === 'active'`, `valid_until`, remaining connected seconds, and remaining data bytes.
  3. Calls `RadiusActiveSessionLookup::hasUnreconciledSession()` to fail closed on an open or unreconciled stopped `radacct` row, including final-counter mismatches.
  4. Locks the `hotspot_accesses` row and records a unique reservation ID, timestamps, and NAS IP in reservation columns on `hotspot_accesses` (`authorization_reservation_id`, `authorization_reserved_at`, `authorization_reservation_expires_at`, `authorization_reservation_nas_ip`) — not a separate reservation table or model. The TTL must be 1–120 seconds (config default 120). Both active and expired reservations reject new authorization; the TTL does not release an ambiguous reservation by itself. A reservation is cleared only by the correlated release endpoint or validated accounting matching `radacct.class`.
  5. Returns JSON `decision=accept` plus `reservation_id`, `radius_class`, `session_timeout` (capped by remaining quota and `valid_until`), and `remaining_bytes`. `radius_class` equals the reservation ID. FreeRADIUS must map these values to the appropriate RADIUS reply attributes and echo/persist `Class` in accounting; that configuration is not in this repository.

### Internal API contract (fail-closed)

Routes are defined in `routes/api.php` and protected by `VerifyHotspotRadiusAuthorizationToken`; an unset `HOTSPOT_RADIUS_AUTHORIZATION_TOKEN` rejects every request.

| Endpoint | Success | Failure behavior |
|---|---|---|
| `POST /api/internal/radius/authorize` | `200` with `decision=accept`, `reservation_id`, `radius_class`, `session_timeout`, `remaining_bytes` | Missing or mismatched bearer token → `401 {"decision":"reject"}`; invalid payload → `422`; entitlement/identity/accounting/reservation denial (`HotspotAuthorizationDenied`) → `200 {"decision":"reject"}`; unexpected failure (including lookup timeout/schema errors) → `503 {"decision":"reject"}`. |
| `POST /api/internal/radius/reservations/release` | `200 {"released":true}` when `reservation_id`, `username`, and `nas_ip` match a cumulative, uniquely named access; otherwise `{"released":false}` | Missing or mismatched bearer token → `401 {"decision":"reject"}`; invalid payload → `422 {"released":false}`; unexpected failure → `503 {"released":false}`. Release does not require an active status check beyond cumulative/unique-username eligibility; it clears only the matching reservation fields. |

### What Enforces Disconnection When Guardrails Are Reached
1. **Connected-Time Quota (`quota_exhausted`) & Data Cap (`data_cap_exhausted`):**
   - `ReconcileCumulativeAccounting` (`hotspot:reconcile-accounting`, scheduled `everyMinute()`) polls `radius.radacct` and passes each row to `CumulativeAccountingReconciler::reconcile()`.
   - `CumulativeAccountingReconciler` locks the `HotspotAccess` and `HotspotAccountingSession`, applies monotonic high-water deltas (`observed_session_seconds`, `observed_input_octets`, `observed_output_octets`), and transitions `status` to `expired` with `terminal_reason` (`quota_exhausted`, `validity_expired`, or `data_cap_exhausted`) when a guardrail is crossed.
   - It clears a reservation only when the reservation NAS matches `nas_identity` and `radacct.class` is non-empty and equals the reservation ID; the rest of reconciliation still applies high-water deltas and may expire the access.
   - Upon exhaustion, it calls `HotspotRadiusSyncService::deactivateAccess()` to revoke the access credentials and invokes `HotspotSessionService::disconnect()` for the expected username and each matching session ID, after validating router tenant ownership; it records `router_disconnect_pending` in `meta` if the router disconnect fails.
   - The service re-reads the session by ID and checks its username before a separate remove-by-ID request. This reduces risk but does not prove atomic identity-safe removal; verify deployed RouterOS behavior before calling this exact-session enforcement.
2. **Hard Validity Deadline (`validity_expired`) & Pending Retries:**
   - `AccessExpiryService::expireDueAccesses()` (run every minute via `hotspot:reconcile`) expires cumulative accesses past `valid_until` or with `used_seconds >= quota_seconds`, sets `terminal_reason` to `quota_exhausted` or `validity_expired`, revokes RADIUS rows, evicts verified tenant/site/router RouterOS sessions, and retries pending RADIUS revocations, pending RouterOS disconnects, and failed expiry SMS.

---

## 3. How Cumulative Metering Is Intended to Work (End-to-End)

1. **Package Configuration:** An admin creates a `hotspot` package in `/packages` (`Packages.vue` → `PackageController`) with `time_policy = 'cumulative'`, `cumulative_quota_seconds` (entered in decimal hours, e.g. `1.5h` = `5400s`), `validity_seconds` (up to `24h` / `86400s`), and optional `data_limit_mb` (FUP cap).
2. **Immutable Purchase Snapshot:** At M-Pesa STK initiation (`PaymentController::initiate()`) or voucher issuance/redemption (`VoucherController::generate()`, `VoucherRedemptionService`), `time_policy`, `quota_seconds`, `validity_seconds`, `data_limit_mb`, and `shared_users = 1` are snapshotted onto `hotspot_accesses`.
3. **Activation:** `AccessActivationService::activate()` sets `starts_at`, `valid_until = starts_at + validity_seconds`, initializes `used_seconds = 0`, and provisions `hotspot_access_{id}` in `radius_db` with cumulative activation gated by `config('hotspot.cumulative_packages_enabled')`. `HotspotRadiusSyncService::sync()` requires the cumulative username and `Simultaneous-Use=1`, omits static `Session-Timeout` for cumulative accesses, and writes `Cleartext-Password`, `Simultaneous-Use`, rate/Port-Limit replies, and `radusergroup`.
4. **Login & Reconnect — deployment integration unverified:** The application endpoint can return the current time/data allowance and reservation `Class`. FreeRADIUS must call it, fail closed on reject/error, map the JSON values to supported RADIUS attributes, and return `Class` to the NAS. This mapping is not present or tested here.
5. **Active Usage & Pause — deployment behavior unverified:** When configured, RouterOS sends interim and stop accounting to `radius.radacct`; the scheduled application poll reads those rows every minute and updates app high-water marks. Disconnecting should pause cumulative connected-time usage; reconnecting should use the remaining balance. Actual router accounting cadence, enforcement delay, and time/data overshoot have not been measured.

---

## 4. Console & Scheduled Commands

| File | Command / Schedule | Role in Cumulative Updates |
|---|---|---|
| `routes/console.php` | `Schedule::command('hotspot:reconcile')->everyMinute()` & `Schedule::command('hotspot:reconcile-accounting')->everyMinute()` | Triggers both expiry/retry enforcement and accounting reconciliation every minute. |
| `app/Console/Commands/ReconcileCumulativeAccounting.php` | `hotspot:reconcile-accounting` (`--limit=100`) | Requires `radius.radacct` and the listed required columns including `class` (optional gigawords columns are added when present). Validates a unique per-access username (`hotspot_access_{id}`) and tenant/site/router NAS mapping, skips unmatched rows with warnings, normalizes octets and gigawords, polls active cumulative accesses in bounded chunks, and calls `CumulativeAccountingReconciler::reconcile()`. Logs `Reconciled N accounting record(s); skipped N; failed N.` and returns failure if any rows were skipped or failed. |
| `app/Console/Commands/ReconcileHotspotAccess.php` | `hotspot:reconcile` | Runs `AccessExpiryService::expireDueAccesses()` to expire accesses past `valid_until` or `quota_seconds`, revoke RADIUS rows, and retry `radius_revocation_pending` / `router_disconnect_pending`. |

---

## 5. Logic Flow Diagrams

### Reconnect & Live Authorization Flow
```mermaid
sequenceDiagram
    participant U as Customer Device
    participant R as RouterOS (NAS)
    participant F as FreeRADIUS
    participant A as Laravel (/api/internal/radius/authorize)
    participant DB as alphaconnect + radius_db

    U->>R: Connect / Reconnect
    R->>F: RADIUS Access-Request (hotspot_access_{id})
    F->>A: POST /api/internal/radius/authorize (Bearer Token)
    A->>DB: Check status, valid_until, remaining_seconds, remaining_bytes
    A->>DB: Read radacct and compare final counters with app high-water marks
    alt Stale accounting / Expired / Exhausted / Existing reservation
        A-->>F: JSON decision=reject (HTTP status depends on failure)
    else Valid & Available
        A->>DB: Reserve on hotspot_accesses row
        A-->>F: JSON decision=accept, session_timeout, remaining_bytes, radius_class
        Note over F,R: JSON-to-RADIUS attribute mapping and Class echo are not configured/verified here
    end
```

### Accounting Reconciliation & Guardrail Enforcement
```mermaid
flowchart TD
    Cron["Scheduler (everyMinute)"] --> Poll["hotspot:reconcile-accounting"]
    Cron --> Exp["hotspot:reconcile"]

    Poll --> Schema{"radacct.class exists?"}
    Schema -- No --> Fail["Log error & exit FAILURE"]
    Schema -- Yes --> Reconcile["CumulativeAccountingReconciler::reconcile()"]
    Reconcile --> Lock["Lock HotspotAccess & HotspotAccountingSession"]
    Lock --> Delta["Apply monotonic time & byte deltas"]
    Delta --> ClassCheck{"Class matches reservation?"}
    ClassCheck -- Yes --> ClearRes["Consume & clear reservation"]
    ClassCheck -- No --> KeepRes["Preserve reservation"]
    Delta --> Guard{"used_seconds >= quota OR bytes >= cap OR valid_until past?"}
    Guard -- No --> Active["Remain active"]
    Guard -- Yes --> Expire["Mark expired + terminal_reason"]
    Expire --> Revoke["Delete radcheck/radreply + disconnect RouterOS session"]
    Revoke -- Router fails --> Retry["Set router_disconnect_pending -> retried by hotspot:reconcile"]

    Exp --> ExpirySvc["AccessExpiryService::expireDueAccesses()"]
    ExpirySvc --> Retry
```

## 6. Deployment and Test Readiness Gaps

- **FreeRADIUS integration:** No repository configuration calls the internal authorize/release endpoints or maps `session_timeout`, `remaining_bytes`, and `radius_class` into RADIUS attributes. The NAS's enforcement of the selected byte-limit attribute is not verified.
- **RADIUS Class contract:** The poller now requires `radacct.class`, but the deployed FreeRADIUS setup must return the `Class` value in accounting and persist it unchanged. Missing Class would prevent reservation consumption; the poller exits with failure rather than silently proceeding.
- **RouterOS disconnect:** The application checks expected username then removes by ID in a separate request. Atomic remove-by-ID-and-username behavior is unverified.
- **Overshoot and latency:** Both polling commands run every minute, but actual accounting delay, request timeout, data/time overshoot, and router disconnect latency have not been measured on the deployed setup.
- **Sales gate scope:** `HOTSPOT_CUMULATIVE_PACKAGES_ENABLED=false` blocks cumulative sales/activation, but the authorization service can still accept an already-active cumulative access when its internal token is configured. Do not treat the sales gate alone as a runtime authorization kill switch.
- **Test isolation:** `tests/Feature/HotspotLiveAuthorizationTest.php` directly deletes and inserts `radius.radacct` rows. The Laravel app test database setting alone does not isolate the separate `radius` connection. Run this test only with an explicitly isolated RADIUS test database and clean up its fixture; never point it at customer or production RADIUS data.

The focused feature tests exercise the application logic and a direct `radacct` lookup, but they do not prove FreeRADIUS-to-Laravel mapping or live RouterOS behavior:

- `tests/Feature/HotspotLiveAuthorizationTest.php` — token fail-closed behavior, active/expired reservations, correlated release, TTL bound, lookup timeout/final-counter/Class-column failures, foreign-tenant router rejection, and activation snapshots/gating.
- `tests/Feature/HotspotCumulativeTimePackageTest.php` — package validation, idempotent accounting, quota/validity expiry, data-cap expiry, late accounting, and RADIUS lifecycle.
- `tests/Feature/HotspotCustomerDataCapAndQuotaTest.php` — connected-time quota and data-cap exhaustion across reconnects.
- `tests/Feature/HotspotAuthorizationConcurrencyTest.php` — concurrent requests allow only one reservation.
- `tests/Feature/HotspotAccessExpiryTest.php` and `tests/Feature/HotspotPortalConfigTest.php` — expiry retries/scoping and portal exposure of cumulative package fields.

Recorded application-layer verification in `.ai-factory/hotspot-cumulative-live-auth-review-fixes.md` reports 37 passing tests across the focused hotspot/session tests, but this is not deployment verification. Keep `HOTSPOT_CUMULATIVE_PACKAGES_ENABLED=false` until the deployment checks above pass.
