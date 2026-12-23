# Run 004 — test isolation retry

- **Command:** `php artisan test tests/Feature/HotspotLiveAuthorizationTest.php tests/Feature/HotspotAuthorizationConcurrencyTest.php`
- **Environment:** Explicit `alphaconnect_testing` MySQL overrides on loopback; RADIUS DB blocked at `0.0.0.0:1`; lookup mocked; no router calls.
- **Exit code:** 2
- **Observed result:** Nine feature tests passed (56 assertions); concurrency test command failed during `DatabaseMigrations` rollback with MySQL error 1553 while dropping an existing `sms_wallet_ledger` index required by a foreign key. The failure arose in test database teardown; the test's authorization body result was not counted as a pass.
- **Classification:** ENVIRONMENT / TEST-HARNESS teardown failure, not a product-code failure.
- **Action:** Replaced destructive migration teardown in the concurrent test with `RefreshDatabase` and created its synthetic fixture through a separate committed connection to the same verified testing database. The test uses two independent PHP processes and the application's MySQL row lock.
