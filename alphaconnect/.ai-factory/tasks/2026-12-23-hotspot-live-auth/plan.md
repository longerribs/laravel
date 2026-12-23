# Planner output — implementation plan

## Current-code findings

- `config/hotspot.php` defaults the cumulative sales gate off; preserve this.
- Cumulative purchase snapshots exist on `hotspot_accesses`, with monotonic session usage in `hotspot_accounting_sessions`.
- The scheduled `hotspot:reconcile-accounting` path performs full reconciliation and can trigger RADIUS/router effects; never invoke it in Access-Request authorization.
- The internal authorize route and an atomic access reservation are absent.
- `HotspotRadiusSyncService` synchronizes credentials/replies but does not calculate current live remaining time or bytes.
- The reconciler and expiry service already perform exact-session disconnect and retry via the pending flag; do not duplicate or use `disconnectUser()` wording.
- Existing user changes are present in `roadmap_next_steps.md`, `HotspotCumulativeTimePackageTest.php`, the supplied plan, and `HotspotCustomerDataCapAndQuotaTest.php`; they are not to be edited.

## Safe implementation sequence

1. Keep cumulative sales disabled and add no deployment configuration.
2. Add a protected, bounded internal authorization endpoint. Validate identity/NAS mapping and reject on unknown state or dependency failure. Do not call the reconciler.
3. Use current access snapshots plus `hotspot_accounting_sessions` high-water marks; reject inactive, expired, exhausted, stale-accounting, and already-active access. Bound `Session-Timeout` by remaining time and validity.
4. Add nullable reservation metadata to the existing access row, not a usage ledger. Acquire atomically under a row lock. Use a hard-bounded lease; after expiry, mark the reservation stale by retaining it and reject new authorization until a validated Accounting-Start consumes it or a correlated, authenticated rejection outcome releases it. A negative `radacct`/local-session read cannot prove that a previous Access-Accept was not delivered.
5. Return remaining byte allowance only with an implementation-level attribute mapping. Do not claim NAS/RouterOS enforcement without deployment verification.
6. Preserve exact-session disconnect/retry and add focused tests only where coverage is absent; do not modify pre-existing user-edited tests.
7. Test allow/reject, errors/timeouts, staleness, session timeout, remaining bytes, reservation lifecycle, and concurrent requests against verified `alphaconnect_testing`; block external RADIUS/router connections.
8. Run adversarial testing and read-only Reviewer. Keep deployment and live-data behavior BLOCKED.

## Explicit constraint

A stale committed reservation is ambiguous if an Access-Accept may have reached the NAS but Accounting-Start is delayed. Never reclaim it solely from a timeout or negative session snapshot. Until the deployment's correlated rejection/release behavior is verified, an expired reservation intentionally remains fail-closed and may block reconnects; resolve this operational blocker before enabling sales. Do not claim a concurrency guarantee without a real atomic database test.
