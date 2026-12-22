# AI Factory — Cumulative Time Packages Remediation & Test Findings

**Date:** 2026-12-22
**Status:** VERDICT: APPROVED

## Remediation Implemented
1. **Sale-time `validity_seconds` snapshot (`REVIEW-004`):** Added `2026_12_22_000002_add_validity_seconds_to_hotspot_accesses.php` (run on real DB `alphaconnect` and test DB `alphaconnect_testing`), snapshotted in `PaymentController::initiate()` and `VoucherRedemptionService`, and prioritized in `AccessActivationService::activate()`.
2. **Reconciler hardening & active-session disconnect (`REVIEW-002`, `REVIEW-003`, `REVIEW-006`):** `CumulativeAccountingReconciler` now verifies `(hotspot_access_id, tenant_id)` ownership, handles concurrent first-insert unique-constraint races, enforces `data_limit_mb` (`data_cap_exhausted`), and triggers `HotspotSessionService::disconnectUser()` on exhaustion.
3. **Production `radacct` reconciliation (`REVIEW-001`):** Added `hotspot:reconcile-accounting` (`ReconcileCumulativeAccounting`) and scheduled it every minute in `routes/console.php`.
4. **Sibling username protection (`REVIEW-007`):** `HotspotRadiusSyncService::deactivateAccess()` checks for active sibling accesses sharing `(tenant_id, username)` and re-syncs the sibling instead of deleting credentials.
5. **Validation (`REVIEW-005`):** `PackageController::store()` and `update()` require `cumulative_quota_seconds` and `validity_seconds` when `time_policy === 'cumulative'`.

## Test Findings
- `php artisan test tests/Feature/HotspotCumulativeTimePackageTest.php tests/Feature/HotspotAccessExpiryTest.php`
  - **12 passed (60 assertions)** in 18.60s.
  - Defect caught & fixed during run: `HotspotRadiusSyncService::sync()` (`: void`) had an accidental `return true;` from sibling-check edit; removed from `sync()` and kept in `deactivateAccess()` (`: bool`).
