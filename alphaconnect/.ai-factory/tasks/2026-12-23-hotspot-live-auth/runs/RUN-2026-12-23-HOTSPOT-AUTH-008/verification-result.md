# Focused verification — RUN-2026-12-23-HOTSPOT-AUTH-008

## Scope

Verified only the cumulative authorization, reservation concurrency, and exact-session disconnect identity changes. No unrelated cumulative-package/accounting tests were run.

## Test evidence

Command:

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='mysql'
$env:DB_HOST='127.0.0.1'
$env:DB_PORT='3307'
$env:DB_DATABASE='alphaconnect_testing'
$env:DB_URL=''
$env:RADIUS_DB_HOST='127.0.0.1'
$env:RADIUS_DB_PORT='1'
$env:RADIUS_DB_URL=''
$env:HOTSPOT_CUMULATIVE_PACKAGES_ENABLED='false'
php artisan test tests\Feature\HotspotLiveAuthorizationTest.php tests\Feature\HotspotAuthorizationConcurrencyTest.php tests\Unit\Services\HotspotSessionServiceTest.php
```

Result: **22 tests passed, 118 assertions**. The test database was explicitly `alphaconnect_testing`; the RADIUS connection was directed to an unusable local port and application test doubles covered the authorization lookup and router operations.

The focused cases include atomic authorization concurrency, bounded remaining time/bytes, matching versus stale RADIUS Class correlation, tenant-owned router checks on cumulative exhaustion and expiry retry, and expected-username verification before session removal.

`git diff --check` passed. Pint passed for the scoped changed PHP files; a broader `--test` invocation also reported formatting diagnostics in the existing `HotspotAccess.php` and `routes/api.php` files, which were not autoformatted to avoid unrelated file-wide churn.

## Safety and remaining blockers

- No live application, RADIUS, or router records were changed; no live RADIUS/router operation or migration was run.
- A prior read-only check found the requested customer 7 identity and one existing cumulative access; it was left unchanged.
- FreeRADIUS authorize/release and Class-to-accounting mapping, `radacct.class` schema support, NAS attribute semantics, live accounting cadence/overshoot, and real router disconnect/retry remain unverified. RouterOS atomic removal constrained by both session ID and username is also not established. Keep cumulative package sales disabled until those deployment checks pass.
- The independent Reviewer report is in `independent-review-report.md`; the later Class-correlation fix was not re-reviewed.
