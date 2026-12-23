# Run 001 — isolated database target verification

- **Timestamp:** 2026-12-23T20:00:07+03:00
- **Command purpose:** Verify the automated-test connection target before any test execution.
- **Explicit overrides:** `APP_ENV=testing`, `APP_CONFIG_CACHE` set to a nonexistent local cache path, `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=alphaconnect_testing`, `DB_URL=`; `RADIUS_DB_HOST=0.0.0.0`, `RADIUS_DB_PORT=1`, `RADIUS_DB_DATABASE=blocked_radius_test`, `RADIUS_DB_URL=`.
- **Observed safe output:** configured driver `mysql`, host `127.0.0.1`, port `3307`, configured database `alphaconnect_testing`; read-only `SELECT DATABASE()` returned `alphaconnect_testing`.
- **Result:** PASS — the connection target is the isolated test database. No live identity lookup or write was performed.
- **External integrations:** RADIUS database was explicitly directed to `0.0.0.0:1`; router interactions must be mocked or blocked for test runs.
- **Failures during command setup:** Three initial PHP CLI invocation attempts failed before a database connection (shell quoting / missing autoloader). Classified as command-invocation/environment setup, not application defects; corrected invocation then passed the target check. No database changes occurred.
