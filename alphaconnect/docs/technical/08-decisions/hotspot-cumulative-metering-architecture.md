# Hotspot Cumulative Metering — Problem Resolution & Architecture

**Date:** 2026-12-23
**Status:** Application Layer Complete & Tested (`HOTSPOT_CUMULATIVE_PACKAGES_ENABLED=false` until live NAS/FreeRADIUS checks pass)

---

## 1. Earlier Problem Statement & How the Codebase Handles It

### Earlier Problem Statement
Cumulative hotspot packages promise customers a fixed amount of **connected time**, usable across reconnects, subject to a separate hard-validity deadline and optional data cap. Previously:
- Reconnects could be authorized from stale package balances because `HotspotRadiusSyncService` did not enforce per-login remaining balances.
- Periodic accounting (`hotspot:reconcile-accounting`) could lag behind a disconnect/reconnect, allowing customers to receive more time or data than purchased, or reconnect after exhaustion.
- Concurrent `Access-Request`s could race before `Accounting-Start` arrived, allowing multiple simultaneous sessions to consume one entitlement.
- Exhaustion relied on best-effort credential deletion without verifying router tenant ownership or active-session identity.

### How the Codebase Now Handles Each Risk
| Risk | Codebase Solution | Primary Files |
|---|---|---|
| **Stale balance on reconnect** | Token-protected internal authorization endpoint (`POST /api/internal/radius/authorize`) computes `Session-Timeout := min(remainingSeconds(), secondsUntilValidUntil)` and remaining byte allowance (`max(0, cap_bytes - used_bytes)`). | `HotspotRadiusAuthorizationController.php`, `HotspotRadiusAuthorizationService.php`, `VerifyHotspotRadiusAuthorizationToken.php` |
| **Unreconciled / stale accounting** | Fails closed (`Access-Reject`) if `radius.radacct` has an open session, an unreconciled stopped session (including timestamp or final `acctsessiontime` / octet counter mismatches), or if the RADIUS DB query times out (`SET SESSION max_execution_time` + `MAX_EXECUTION_TIME`). | `RadiusActiveSessionLookup.php` |
| **Concurrent login races** | Database-backed per-access reservation (`hotspot_authorization_reservations`) serializes concurrent `Access-Request`s. Accounting only consumes/clears a reservation when `radacct.class` matches the reservation's `Class`. | `2026_12_23_000001_add_hotspot_authorization_reservations.php`, `CumulativeAccountingReconciler.php`, `ReconcileCumulativeAccounting.php` |
| **Exhaustion & disconnects** | Enforces router tenant ownership and rechecks the expected username before removing a RouterOS session ID, with durable `router_disconnect_pending` retries every minute. | `AccessExpiryService.php`, `HotspotSessionService.php`, `CumulativeAccountingReconciler.php` |
| **Missing `radacct.class` readiness** | `hotspot:reconcile-accounting` requires `radacct.class` in `$requiredColumns` and fails explicitly (`exit 1`) if missing. | `ReconcileCumulativeAccounting.php` |

---

## 2. Reconnection & Guardrail Enforcement Components

### What Handles Reconnection with an Active Package
- **`HotspotRadiusAuthorizationController` & `HotspotRadiusAuthorizationService`:**
  1. Verifies the internal shared token (`VerifyHotspotRadiusAuthorizationToken`).
  2. Validates the unique per-access identity (`hotspot_access_{id}` with `shared_users = 1`), tenant/router ownership, `status === 'active'`, `valid_until`, remaining connected seconds, and remaining data bytes.
  3. Calls `RadiusActiveSessionLookup::hasUnreconciledSession()` to fail closed if any open or unreconciled stopped `radacct` session exists.
  4. Acquires an atomic `HotspotAuthorizationReservation` row with a unique `Class` token and bounded TTL.
  5. Returns `Session-Timeout` (capped by both remaining quota and `valid_until`) and remaining byte allowance (`cap_bytes - used_bytes`).

### What Enforces Disconnection When Guardrails Are Reached
1. **Connected-Time Quota (`quota_exhausted`) & Data Cap (`data_cap_exhausted`):**
   - `ReconcileCumulativeAccounting` (`hotspot:reconcile-accounting`, scheduled `everyMinute()`) polls `radius.radacct` and passes each row to `CumulativeAccountingReconciler::reconcile()`.
   - `CumulativeAccountingReconciler` locks the `HotspotAccess` and `HotspotAccountingSession`, applies monotonic high-water deltas (`observed_session_seconds`, `observed_input_octets`, `observed_output_octets`), and transitions `status` to `expired` with `terminal_reason` (`quota_exhausted` or `data_cap_exhausted`) when a guardrail is crossed.
   - Upon exhaustion, it calls `HotspotRadiusSyncService::deactivateAccess()` to delete `radcheck`/`radreply`/`radusergroup` rows for `hotspot_access_{id}` and invokes `HotspotSessionService::disconnectSession()` (recording `router_disconnect_pending` in `meta` if the router disconnect fails).
2. **Hard Validity Deadline (`validity_expired`) & Pending Retries:**
   - `AccessExpiryService::expireDueAccesses()` (run every minute via `hotspot:reconcile`) expires cumulative accesses past `valid_until`, revokes RADIUS rows, and retries any `radius_revocation_pending` or `router_disconnect_pending` records.

---

## 3. How Cumulative Metering Is Intended to Work (End-to-End)

1. **Package Configuration:** An admin creates a `hotspot` package in `/packages` (`Packages.vue` → `PackageController`) with `time_policy = 'cumulative'`, `cumulative_quota_seconds` (entered in decimal hours, e.g. `1.5h` = `5400s`), `validity_seconds` (up to `24h` / `86400s`), and optional `data_limit_mb` (FUP cap).
2. **Immutable Purchase Snapshot:** At M-Pesa STK initiation (`PaymentController::initiate()`) or voucher issuance/redemption (`VoucherController::generate()`, `VoucherRedemptionService`), `time_policy`, `quota_seconds`, `validity_seconds`, `data_limit_mb`, and `shared_users = 1` are snapshotted onto `hotspot_accesses`.
3. **Activation:** `AccessActivationService::activate()` sets `starts_at`, `valid_until = starts_at + validity_seconds`, initializes `used_seconds = 0`, and provisions `hotspot_access_{id}` in `radius_db` (`radcheck` / `radreply` without a static `Session-Timeout`).
4. **Login & Reconnect:** On every login/reconnect, FreeRADIUS queries `POST /api/internal/radius/authorize`, receives the live remaining `Session-Timeout` and remaining byte allowance, and attaches the reservation `Class`.
5. **Active Usage & Pause:** While connected, RouterOS sends interim and stop accounting to `radius.radacct`. Disconnecting pauses `used_seconds`; reconnecting resumes from the remaining balance until `used_seconds >= quota_seconds`, total bytes `>= data_limit_mb * 1024 * 1024`, or `now() >= valid_until`—whichever comes first.

---

## 4. Console & Scheduled Commands

| File | Command / Schedule | Role in Cumulative Updates |
|---|---|---|
| `routes/console.php` | `Schedule::command('hotspot:reconcile')->everyMinute()` & `Schedule::command('hotspot:reconcile-accounting')->everyMinute()` | Triggers both expiry/retry enforcement and accounting reconciliation every minute. |
| `app/Console/Commands/ReconcileCumulativeAccounting.php` | `hotspot:reconcile-accounting` | Validates `radius.radacct` schema (including `class`), polls active cumulative accesses in bounded chunks, normalizes octets + gigawords, and calls `CumulativeAccountingReconciler::reconcile()`. |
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
    A->>DB: RadiusActiveSessionLookup (check open/unreconciled radacct)
    alt Stale accounting / Expired / Exhausted / Concurrent reservation
        A-->>F: 403 / 409 (Access-Reject)
        F-->>R: Access-Reject
    else Valid & Available
        A->>DB: Create HotspotAuthorizationReservation (Class token)
        A-->>F: 200 (Session-Timeout, Mikrotik-Total-Limit, Class)
        F-->>R: Access-Accept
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
