# Original intent

Execute the current implementation plan in `docs/technical/08-decisions/hotspot-cumulative-live-auth-and-enforcement-plan.md` using the existing Planner → Coder → focused tests → adversarial-production-tester → Reviewer workflow.

Implement only repository-side behavior that can be proven safe: a fast fail-closed authorization path, tests, and necessary corrections to existing paths. Keep `HOTSPOT_CUMULATIVE_PACKAGES_ENABLED` false. Reuse existing purchase snapshots and monotonic accounting high-water marks; do not create a parallel usage ledger. Preserve unrelated worktree changes.

The current plan's `disconnectUser()` wording is stale: verify and reuse exact-session disconnect/retry behavior already present. The authorization path must be fast and read-only with respect to usage, must not call the full reconciler or cause external side effects, and must use an atomic per-access reservation that survives until Accounting-Start or a bounded expiry. `radacct` alone is not an atomic concurrency control. Return a bounded Session-Timeout and remaining bytes (not the original data cap); NAS byte-attribute semantics and RouterOS support remain unproven without deployment evidence.

The target customer's existing live cumulative access is strictly read-only/no-touch. User-provided confirmation says the identity matches and an existing access is present; no additional live identity query is needed. Never alter live package/access/payment/customer/accounting/RADIUS rows, activate/deactivate credentials, issue real RADIUS requests, disconnect/CoA, contact routers, run migrations, or use `RefreshDatabase` against the live database. Functional automated tests may run only against verified `alphaconnect_testing` with explicit env overrides and external RADIUS/router connections mocked or directed to a non-routable/invalid port.

Deployment/live testing that needs FreeRADIUS or RouterOS is blocked unless and until the deployment environment is explicitly approved. Do not invent FreeRADIUS configuration, claim RouterOS attribute support, enable the sales gate, or claim full live completion without fresh evidence.
