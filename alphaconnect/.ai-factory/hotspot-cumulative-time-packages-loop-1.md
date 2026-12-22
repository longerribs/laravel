# AI Factory Run — Hotspot Cumulative Time Packages (Loop 1)

**Date:** 2026-12-22
**Status:** VERDICT: APPROVED (Loop 1/1)

## Summary of Changes
1. **Migration (`database/migrations/2026_12_22_000001_add_cumulative_time_package_support.php`)**:
   - Added `time_policy` (default `'fixed'`), `cumulative_quota_seconds`, `validity_seconds` to `plans` and `hotspot_vouchers`.
   - Added `time_policy`, `quota_seconds`, `used_seconds`, `valid_until`, `shared_users`, `terminal_reason` and composite index `hotspot_accesses_tenant_status_valid_until_idx` to `hotspot_accesses`.
   - Created `hotspot_accounting_sessions` with unique key `has_nas_acctuniqueid_unique` on `(nas_identity, acctuniqueid)` and lookup indexes `has_access_stopped_idx` and `has_tenant_username_idx`.
   - Executed on both real database (`php artisan migrate --force`) and test database (`alphaconnect_testing` via `RefreshDatabase`).
2. **Models & Services**:
   - `Plan`, `HotspotAccess`, `HotspotVoucher`, `HotspotAccountingSession` updated with fillable/casts/relations/helpers (`isCumulative()`, `remainingSeconds()`).
   - `AccessActivationService::activate()` initializes cumulative `quota_seconds`, `used_seconds`, `valid_until`, and `expires_at`.
   - `HotspotRadiusSyncService::buildReplyAttributes()` computes `Session-Timeout` from `remainingSeconds()` bounded by `valid_until`.
   - `CumulativeAccountingReconciler::reconcile()` performs transactional, row-locked, monotonic high-water mark accounting reconciliation and revokes RADIUS on `quota_exhausted` or `validity_expired`.
   - `AccessExpiryService::expireDueAccesses()` expires cumulative accesses past `valid_until` or with `used_seconds >= quota_seconds`.
   - `PaymentController::initiate()`, `VoucherController::generate()`, and `VoucherRedemptionService` snapshot `time_policy`, `quota_seconds`, `validity_seconds`, and `shared_users`.
   - `PackageController` validates `time_policy`, `cumulative_quota_seconds`, `validity_seconds`; `HotspotSite::resolvePortalConfig()` exposes them; `Packages.vue` hydrates and submits them.

## Test Results
- `php artisan test tests/Feature/HotspotCumulativeTimePackageTest.php tests/Feature/HotspotAccessExpiryTest.php`
  - **10 passed (57 assertions)** in 18.45s.
