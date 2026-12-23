# Adversarial review — pre-repair findings

The adversarial-production-tester reviewed repository source and the 16-test/84-assertion run without making changes or contacting live systems.

## Findings

1. **AUTH-01 — router tenant was not verified.** `matchesNas()` verified the site tenant and NAS IP but not router ownership. **Classification:** CODE_DEFECT, likely Medium tenant-isolation risk. Corrected by requiring router tenant to match both access and site; regression test `test_router_from_another_tenant_fails_closed`.
2. **AUTH-02 — ambiguous Access-Accept could be followed by a second authorization after lease expiry.** Time elapsed plus negative current RADIUS/local session reads did not prove the previous accept was not delivered. **Classification:** INTENT/SAFETY mismatch, potential Medium risk. Corrected to retain expired reservations and reject until a correlated authenticated release or validated Accounting-Start; fresh verification pending. Automatic reclamation is intentionally blocked pending deployment protocol evidence.
3. **AUTH-03 — exact RouterOS session ID was re-read without rechecking username.** A stale/reused ID could refer to another user. **Classification:** potential code defect, Low confidence/impact. Corrected by optional expected-username verification in `HotspotSessionService::disconnect()` and passed expected username from expiry/reconciler paths; regression unit tests added.

## Scope/evidence limitations

- Review was static; no automated tests were rerun by the adversarial tester.
- No live DB, real customer identity, RADIUS, router, CoA, or Disconnect request was touched.
- RouterOS byte/time enforcement, observed accounting delay/overshoot, and FreeRADIUS fail-closed mapping remain unverified and BLOCKED.
