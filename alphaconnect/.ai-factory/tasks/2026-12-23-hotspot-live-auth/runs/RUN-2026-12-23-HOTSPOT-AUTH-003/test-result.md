# Run 003 — initial focused feature test

- **Command:** `php artisan test tests/Feature/HotspotLiveAuthorizationTest.php`
- **Environment:** `APP_ENV=testing`; `APP_CONFIG_CACHE` redirected to a nonexistent local file; explicit `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=alphaconnect_testing`, `DB_URL=`; RADIUS DB pointed to `0.0.0.0:1`; router-facing behavior not contacted.
- **Exit code:** 2
- **Observed result:** 10 tests failed, 57 assertions; each failure was the same teardown exception from `2026_12_22_000002_add_validity_seconds_to_hotspot_accesses.php::down()`: it refuses to remove cumulative validity snapshots while cumulative test rows exist.
- **Classification:** TEST_DEFECT / test-harness cleanup mismatch. `DatabaseMigrations` invoked rollback after tests created cumulative fixtures, triggering an intentional migration safety guard. This is not evidence of a production-code defect.
- **Action:** Switched standard feature tests to `RefreshDatabase`; isolated the real concurrency test and explicitly removed only its synthetic test fixture before cleanup. No live database was used.
