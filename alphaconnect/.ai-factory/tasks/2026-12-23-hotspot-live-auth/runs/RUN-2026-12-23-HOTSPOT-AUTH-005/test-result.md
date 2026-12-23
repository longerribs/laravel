# Run 005 — isolated concurrency test

- **Command:** `php artisan test tests/Feature/HotspotAuthorizationConcurrencyTest.php`
- **Environment:** Explicit `alphaconnect_testing` MySQL overrides on loopback; the race workers replace the active-RADIUS lookup with a fake; RADIUS DB configured to invalid `0.0.0.0:1`; no router calls.
- **Exit code:** 0
- **Observed result:** 1 passed, 7 assertions. Two independent worker processes were released from a barrier; exactly one authorization reserved the access and the competing request rejected.
- **Classification:** PASS for the test-database row-lock race scenario only. This does not prove deployment database/FreeRADIUS behavior.
