# Hotspot Cumulative Time Packages — Review Remediation Plan

**Date:** 2026-12-22  
**Status:** Implementation in progress; cumulative package sales are disabled by default and must remain disabled until all implementation and deployment gates below pass.  
**Authority:** The read-only review snapshot supplied for this task is authoritative for findings REVIEW-001–REVIEW-009. The plan was updated against the current repository; implementation and verification status is recorded below.

## Summary

Complete the cumulative Hotspot path without replacing existing services or changing fixed-package behavior: scope package mutations to the authenticated tenant; snapshot each purchase's cumulative terms; use a globally unique RADIUS username per access; authorize each login from that access's current state; make scheduled `radacct` ingestion fair, bounded by page size, and identity-safe; reconcile time and byte high-water marks idempotently; and disconnect only the access's live RouterOS sessions with durable retry. Add the missing package/portal controls and focused regression tests. For the first release, cumulative packages have **one concurrent session (`shared_users = 1`)** and a **24-hour maximum hard-validity window**. The one-session limit must be enforced by the deployed authorization/NAS path, not merely displayed or assumed from a reply attribute. If the deployed stack cannot prevent simultaneous authorizations, cumulative sales remain disabled until an atomic enforcement gate exists. Accounting-based data-cap enforcement is delayed by accounting/interim polling; its measured overshoot must be disclosed and accepted before enabling capped packages.

## Verified status and disposition

| Finding | Current evidence | Classification and disposition |
|---|---|---|
| REVIEW-001 — poller starvation and ambiguous mapping | `ReconcileCumulativeAccounting` selects only the first limited set of active accesses, reads all matching usernames' rows, and does not scope by verified NAS/site. | **Required implementation + deployment verification.** Fair keyset paging over all eligible accesses and `radacct`; exact tenant/site/NAS/username binding; bounded record pages, per-row failures, and visible RADIUS-unavailable alerting. |
| REVIEW-002 — authorization, shared quota, disconnect | No per-login balance lookup is present; static replies are written by `sync()`. Reconciler calls nonexistent `disconnectUser()` with a Router. Failures are caught but not retried durably. | **Required implementation + deployment verification.** Current-state authorization, one-session enforcement, exact-site/session disconnect, and retry state. |
| REVIEW-003 — data cap | Reconciler has a cap transition and a direct test, but scheduled ingestion and deployed `radacct` counter semantics are not verified. | **Required end-to-end implementation verification + deployment verification.** Reconcile exact cumulative input/output bytes, including deployed counter width/high words; validate at the cap boundary through scheduled ingestion. |
| REVIEW-004 — mutable plan fallback | Paid and voucher accesses copy quota, validity, cap, and shared-user values; activation still falls back to live plan values, and RADIUS sync reads `shared_users` from the plan. | **Required implementation.** Cumulative enforcement uses complete access/voucher purchase snapshots only; missing required cumulative snapshots fail closed. Keep existing fixed-policy fallback unchanged. |
| REVIEW-005 — package UI/validation | `Packages.vue` has form state but no cumulative selector/fields; portal output lacks cumulative wording. Controller does not enforce hotspot-only policy or final effective policy on partial update. | **Required implementation.** Add controls and clear connected-time/validity display; validate the effective package state, supported access type, quota, validity, and one-session rule server-side. |
| REVIEW-006 — accounting ownership | Reconciler checks bound access and tenant IDs, but not stored username or access-to-NAS/site correspondence; poller initially binds by username only. | **Required implementation + deployment verification.** Bind each session once to the verified access/tenant/username/NAS identity and reject/alert on mismatch. |
| REVIEW-007 — sibling/global username isolation | `deactivateAccess()` re-syncs only the latest active same-tenant sibling; RADIUS tables are globally keyed by username and customer purchases reuse usernames. | **Required implementation.** Use a unique RADIUS identity for each access (not a shared wallet); revoke and disconnect only that access. Resolve or hold legacy cumulative collisions before launch. |
| REVIEW-008 — broken `deactivate(string)` | The method references undefined `$access`/`$meta`; no internal application caller was found. | **Required implementation.** Remove this unused method; retain the access-scoped revocation API and cover its cleanup behavior. |
| REVIEW-009 — package tenant scope | Package write routes accept route-bound plans without visible ownership checks; tenant resolution falls back to the first tenant. | **Required implementation.** Resolve tenant from authenticated membership/context with no first-tenant fallback and scope every route-bound mutation to that tenant. |

## Ordered implementation plan and dependencies

### 1. Lock first-release policy and tenant ownership (REVIEW-005, REVIEW-009)

- Keep cumulative policy available only for `access_type = hotspot`; reject `both`, PPPoE, and TV for this release. Preserve `fixed` as the default and preserve its current behavior.
- Enforce `shared_users = 1` for cumulative packages and purchases. Do not silently clamp a larger value. Retain the existing configurable `shared_users` behavior for fixed packages.
- Set the first-release hard-validity maximum to **86,400 seconds**. Validate it in create, update, and UI constraints; product owner must approve this limit before release. Do not add a configurable maximum.
- Resolve tenant only from authenticated tenant membership/context. Remove fallback to the first tenant. Scope update, delete, duplicate, and visibility-toggle plans to the resolved tenant; return the repository's normal not-found/forbidden response for cross-tenant IDs.
- For partial updates, validate the *effective* combination of submitted and stored `time_policy`, `access_type`, `shared_users`, quota, and validity. This must catch switching an existing plan to unsupported access type or cumulative policy without supplying required values.

**Acceptance:** Non-hotspot/both cumulative submissions, `shared_users > 1`, missing/invalid quota or validity, validity above 86,400 seconds, and partial-update combinations are rejected. An authenticated user without resolvable membership cannot create or mutate plans. Cross-tenant update/delete/duplicate/visibility requests cannot read or alter another tenant's plan.

### 2. Snapshot purchase terms and isolate each RADIUS identity (REVIEW-004, REVIEW-007)

- Continue using the existing plan/voucher/access fields and migration patterns; do not add another entitlement or accounting service/table.
- At paid purchase initiation and voucher issuance/redemption, preserve the effective time policy, cumulative quota, validity duration, `data_limit_mb`, and `shared_users` on the sold record. For cumulative access, activation must use those snapshots and fail closed if a required snapshot is absent. Do not silently use a current `Plan` value. Fixed legacy access retains current plan-based behavior.
- Assign cumulative access a unique, globally collision-safe RADIUS username per entitlement (e.g. using the globally unique access ID); do not reuse the customer's stable username for separate entitlements. Return/display the credential identity through the existing purchase/voucher flow. RADIUS rows and all session operations must use this access identity.
- Make cumulative RADIUS policy read `shared_users` and quota/cap terms from the access snapshot. Leave unrelated fixed-package speed/group policy behavior unchanged.
- Do not arbitrarily select or re-sync a sibling entitlement. Existing active cumulative accesses with ambiguous/shared usernames must be resolved to a unique identity and re-provisioned, or cumulative sales remain disabled for them until resolved.

**Acceptance:** Editing a plan after purchase does not change that access's quota, hard validity, data cap, or session limit. Two access records and two tenants never share a cumulative RADIUS username. Expiring one access cannot remove another access's check/reply/group rows or sessions.

### 3. Add per-login authorization and enforce the single-session rule (REVIEW-002, REVIEW-004, REVIEW-007)

- Use the deployed FreeRADIUS SQL authorization path to look up the exact cumulative access by its unique username and read its current status, validity deadline, remaining cumulative time, and remaining data. Return only authorization values derived from this live state; a `Session-Timeout` written once by Laravel sync is not the cumulative balance authority.
- Reject terminal, invalid, expired, missing-snapshot, or unavailable/stale cumulative entitlement state (fail closed). Fixed-policy authorization remains unchanged.
- Enforce the selected first-release rule: at most one live session per cumulative access, with `shared_users = 1`. Configure and verify the corresponding FreeRADIUS/NAS session check against active accounting state. The concurrent Access-Request test is a release gate: if two simultaneous requests can both be accepted, do not enable cumulative packages until a serialized/atomic authorization gate is implemented. Do not claim shared-balance safety from `Simultaneous-Use` or `Session-Timeout` alone.
- The authorized session timeout must not exceed the current remaining time or hard-validity remainder. Deny when the access is already at its data cap; while connected, enforce the cap through the accounting reconciler and exact-session disconnect, with the measured polling overshoot accepted as a release condition.

**Acceptance:** Each login sees current balance; expired/terminal or unavailable state denies access; a plan edit cannot change a sold access. A pair of racing logins cannot create two live sessions. Reconnect after a stopped session receives only the remaining balance. An unavailable authorization lookup fails closed.

### 4. Make accounting polling fair and bind records unambiguously (REVIEW-001, REVIEW-006)

- Keep the scheduled `hotspot:reconcile-accounting` entry and reconcile the existing `radius.radacct` source; do not copy/alter FreeRADIUS-owned tables.
- Replace first-N access selection with stable keyset paging through **all** eligible cumulative accesses, and page their `radacct` rows by the stable `radacctid` key in bounded chunks. No fixed first page may permanently starve later access IDs. If a hard per-run processing budget is required, persist and advance a resumable cursor using an existing repository state pattern; do not restart at the first page each minute.
- Map only when tenant, access, unique username, site/router, and normalized NAS identity all agree. Resolve NAS identity using the deployed router/site configuration; never use a generic `"default-nas"` or username-only match. If zero or multiple active candidates match, skip that record, log/alert with identifiers, and continue the batch rather than selecting arbitrarily or aborting the whole poll.
- On first event, bind `(normalized NAS identity, acctuniqueid)` to one access, tenant, username, and site/router identity. On every subsequent event verify all bound identity fields before applying usage. Reject and alert cross-access/tenant/username/NAS reuse. Handle concurrent first inserts by re-reading the unique-key winner and rejecting a conflicting binding.
- Handle missing `radius` connection/table and query failures as observable poll failures, not silent success. Per-record failures must not block later records.

**Acceptance:** Multiple access and accounting pages are processed over repeated scheduled invocations with no starvation; duplicate/out-of-order updates are safe. Same-username legacy ambiguity, unknown NAS, mismatched tenant/site, and conflicting session IDs are rejected and observable. Poller can continue after an individual bad record and alerts when accounting is unavailable.

### 5. Reconcile time and bytes atomically and idempotently (REVIEW-003, REVIEW-006)

- Use the existing application-owned `hotspot_accounting_sessions` high-water marks and `HotspotAccess` lock/transaction pattern. Apply only positive per-session deltas; update session high-water marks and entitlement `used_seconds` in the same application-database transaction. Replays, concurrent workers, late stops, and out-of-order events must not double-charge or refund.
- Normalize byte counters from the actual deployed FreeRADIUS schema, including `Acct-*-Gigawords`/wrap handling if present. Apply monotonic input and output deltas exactly once across all sessions bound to the access; sum the resulting per-session byte totals and compare to `data_limit_mb * 1024 * 1024`. Transition once at `total >= cap` to terminal `data_cap_exhausted`. Preserve a durable high-water mark if an accounting counter resets; do not interpret a reset as a negative delta.
- Keep time quota, hard validity, and data cap terminal transitions idempotent. Verify stopped records and duplicate records do not change balances after terminal state, while allowing them to complete/confirm session accounting safely.
- Do not claim exact real-time data caps from periodic accounting. Measure cap overshoot under the deployed interim interval, poll schedule, processing delay, and traffic rate. Capped cumulative sales are gated on product acceptance of that measured bound.

**Acceptance:** Unit/feature tests cover exact cap, one byte below/above, simultaneous sessions (although first-release package limit is one), duplicate and regressing counters, gigaword rollover/reset behavior according to deployed schema, duplicate Stop, late Interim, and concurrent reconciliation. Scheduled-poller integration demonstrates data exhaustion and terminal reason end to end.

### 6. Disconnect only this access's active sessions and retry failures (REVIEW-002, REVIEW-007)

- Remove the invalid `disconnectUser(Router, username)` call. Reuse the repository's `HotspotSessionService::findByUsername(HotspotSite, username)` and `disconnect(HotspotSite, sessionId)` pattern from `AccessExpiryService`; obtain each `.id` from a live read for that same site/router and disconnect each matching active session.
- Because cumulative identities are per-access, the lookup cannot target another purchase or tenant. Do not disconnect all sessions for a customer's shared username.
- Persist a separate router-disconnect-pending marker/error/attempt timestamp before or when a disconnect fails. Extend the existing expiry/reconciliation retry path to re-list and disconnect only sessions still active for that access; clearing RADIUS rows is not evidence that the RouterOS session ended. Keep retries idempotent and clear the marker only after no matching live session remains or an explicit terminal/manual-failure policy is reached.
- Keep RADIUS credential revocation and live-session eviction as separate observable outcomes.

**Acceptance:** Quota, validity, or data exhaustion targets only the access's site/session IDs. A failed RouterOS call leaves retry state and is retried by scheduled lifecycle work; later success clears it. Another entitlement's active session remains connected.

### 7. Remove the broken username-only API (REVIEW-008)

- Remove unused `HotspotRadiusSyncService::deactivate(string $username)`; current repository search found no caller, and its sibling logic references undefined variables. Keep cleanup access-scoped through `deactivateAccess(HotspotAccess)`, now protected by per-entitlement unique usernames.
- Remove stale sibling-selection behavior from that access-scoped cleanup if it is no longer meaningful with unique entitlement identities. Do not restore an ambiguous username-only sibling policy.

**Acceptance:** A focused RADIUS sync feature test proves deactivating one access deletes only that access's rows and leaves another unique identity intact; static search/review confirms no remaining calls to the removed method.

### 8. Complete package and portal UI without changing fixed behavior (REVIEW-005)

- Add a fixed-vs-cumulative selector and connected-time quota/hard-validity fields to `resources/js/Pages/Network/Packages.vue` for hotspot packages only. Show `shared_users` as fixed to one for cumulative packages, with an explanation that concurrent devices are not available in v1. Preserve existing fixed controls, defaults, edit/duplicate hydration, and validation display.
- Explain cumulative time as connected/online usage and validity as a separate “use by” deadline. Show the data cap and one-session rule separately. Do not label cumulative quota as uninterrupted package duration.
- Apply consistent fields/wording to the live hotspot portal and payment/preview surfaces that present package terms (including dynamic/classic/badge/aurora templates and preview/simulation views). Fixed-package wording and output stay unchanged.

**Acceptance:** Browser/feature coverage verifies create/edit/duplicate, policy switching, unsupported access types, field visibility/errors, fixed defaults, and matching live/preview summaries. No cumulative package is advertised before the authorization and accounting release gates pass.

### 9. Verify deployment and release gates (all findings)

- Inspect the actual deployed FreeRADIUS version/configuration, SQL driver and authorization/accounting queries, database/schema access, `radacct` columns and counter width, NAS client identity, accounting delivery/interim interval, and RouterOS versions/API permissions. Confirm the application can safely query current entitlement state on each authorization with acceptable latency and a fail-closed outage path.
- On each supported RouterOS version, verify the deployed HotSpot profile's accounting/interim behavior, `Session-Timeout` enforcement, one-session enforcement under concurrent logins, and exact-session removal via the existing Native API call. Verify actual `radacct` Start/Interim/Stop sequencing and `acctuniqueid` reuse/uniqueness on that installation.
- Record observed polling delay/data-cap overshoot and authorization lookup latency. Do not advertise or enable cumulative packages on a deployment that cannot enforce one live session, bind accounting reliably, or satisfy the accepted cap bound.
- Tests described above are acceptance criteria; their results are recorded in the execution status below. Deployment-specific gates remain unverified.

## Execution status (2026-12-22)

Implemented in the application:

- Added authenticated-tenant package scoping, removed the first-tenant fallback, and validated the effective cumulative policy on partial updates.
- Enforced hotspot-only cumulative packages, one shared user, and a 24-hour validity maximum; cumulative purchases require quota/validity snapshots and receive `hotspot_access_{id}` usernames.
- Added the default-off `HOTSPOT_CUMULATIVE_PACKAGES_ENABLED` gate to activation, payment, voucher issuance/redemption, and portal package listings. Cumulative RADIUS sync no longer writes a stale static `Session-Timeout`.
- Reworked the accounting poller to process keyset-paged access and `radacct` records, require an exact configured router NAS IP, support available gigaword counters, log/skip mismatches, and fail visibly on unavailable or incompatible accounting schemas.
- Added accounting identity checks, avoided charging after terminal state, corrected access-specific RouterOS disconnect calls, and persisted retry state for failed disconnects.
- Added cumulative controls/wording to package management, portal templates, and payment preview; fixed-policy labels remain separate.
- Made migration rollback refuse to discard cumulative package, voucher, or access data.

Application tests run: `HotspotCumulativeTimePackageTest` (**7 passed, 41 assertions**); cumulative portal-config test (**1 passed, 5 assertions**); package visibility test (**1 passed, 3 assertions**); cumulative payment snapshot test (**1 passed, 2 assertions**). `npm run build` passed; `git diff --check` passed. The build reports the existing large-chunk warning.

**Not release-ready / not overall PASS:** The deployed FreeRADIUS per-login live-balance authorization and atomic concurrent-login gate are not configured or verified from this repository. The actual `radacct` schema/cadence, RouterOS session-removal behavior, race behavior, and measured data-cap overshoot were not tested on deployment hardware. Legacy-schema migration/rollback scenarios were not independently exercised. Keep `HOTSPOT_CUMULATIVE_PACKAGES_ENABLED=false` until those deployment and migration gates pass; do not enable capped offers without an approved numeric overshoot bound.

## Focused test coverage and PASS criteria

Follow current Laravel feature-test, RADIUS connection fake/test schema, RouterOS service mocking, and tenant authorization patterns. Keep tests focused; do not add a second implementation service or duplicate persistence model. A section passes only when its listed behavior is asserted and observed; a test that merely constructs cumulative records or mocks a successful service call is not sufficient.

1. **Migration/legacy-data tests:** Run migrations against both a fresh database and a representative pre-feature schema. **PASS when** existing plans/accesses remain fixed with their previous duration and expiry unchanged; new cumulative fields default safely; required indexes and foreign keys exist; rerunning the migration is safe; rollback behavior is explicit and does not silently discard sold usage.
2. **Package/tenant tests:** Exercise create, edit, duplicate, and partial update. **PASS when** valid hotspot cumulative packages are accepted; fixed packages retain current behavior; non-hotspot cumulative policy, `shared_users > 1`, missing/invalid quota or validity, validity above 86,400 seconds, and invalid effective partial updates are rejected. Users without tenant membership cannot create or mutate plans, and cross-tenant update/delete/duplicate/visibility requests cannot read or alter another tenant's plan.
3. **Snapshot/identity tests:** Cover paid purchase and voucher issue/redemption. **PASS when** the sold access keeps its original policy, quota, validity, cap, and session limit after the plan changes; activation denies missing required cumulative snapshots; separate purchases and tenants receive distinct RADIUS usernames; revoking one access leaves another access's credentials and sessions intact.
4. **Authorization tests:** Exercise actual authorization decisions for current remaining time/data and validity. **PASS when** a reconnect gets only the current remaining balance; terminal, expired, missing-snapshot, stale, or unavailable entitlement state is denied; fixed-policy behavior is unchanged; two simultaneous Access-Requests cannot create more than one live cumulative session.
5. **Poller/binding tests:** Seed more records than one page and include valid, duplicate, and ambiguous accounting identities. **PASS when** repeated scheduled runs process every eligible page without starving later IDs; each query is bounded; only exact tenant/access/username/NAS/site matches are charged; ambiguous or mismatched records are reported and skipped; a bad row does not prevent later rows from processing; unavailable RADIUS accounting produces a visible failed/alerted run, not a success result.
6. **Accounting/data-cap tests:** Cover monotonic session seconds and bytes, upload plus download, exact cap boundaries, deployed counter width/gigawords, duplicate/out-of-order/reset/Stop events, late records, and concurrent workers. **PASS when** replayed events never double-charge or refund; time, hard validity, and data exhaustion each transition once to the correct terminal reason; scheduled ingestion enforces the cap end to end; observed data-cap overshoot stays within a numeric bound approved by the product owner for that deployment.
7. **Disconnect/revocation tests:** Include multiple access records, routers/sites, and simulated API failures. **PASS when** exhaustion disconnects only the matching access's live session IDs; a sibling/other-tenant session stays connected; failed disconnects persist retry state; a later successful retry clears it; RADIUS credential cleanup and live-session eviction are independently verified; no caller depends on the removed username-only `deactivate()` method.
8. **UI/portal tests:** Use browser or feature coverage for package create/edit/duplicate, policy switching, validation errors, previews, and live portal templates. **PASS when** cumulative connected-time quota and hard “use by” validity are clearly distinct, the one-session rule and data cap are shown, fixed-package wording/output remains unchanged, and unsupported access types cannot select cumulative mode.
9. **Deployment integration/release gate:** Run against every supported deployed FreeRADIUS/RouterOS combination using real authorization, accounting, and session-removal paths. **PASS when** the one-session race test, current-balance authorization, Start/Interim/Stop accounting, `acctuniqueid`/NAS mapping, exact-session disconnect, fail-closed outage behavior, and measured data-cap overshoot all meet the approved release bounds. If any behavior is unsupported or unverified, cumulative sales remain disabled.

**Overall test PASS:** All applicable focused and regression tests pass, no fixed-package regression is observed, and every deployment gate above is satisfied. Report tests as “not run” or “blocked” when applicable; do not describe the feature as passed based only on unit tests or mocked RADIUS/RouterOS calls.

## Edge cases and operational constraints

- Pending duplicate purchases, old active cumulative rows, or legacy users with colliding usernames: do not bind accounting arbitrarily; migrate/re-provision uniquely or hold those entitlements out of cumulative service.
- Same `acctuniqueid` reused on different NASes, NAS IP changes, router replacement, empty `nasipaddress`, and site/router reassignment: normalize only using a verified stable NAS identity; mismatch requires an operator-visible reject, not a fallback identity.
- Duplicate, delayed, missing, or out-of-order Interim/Stop records; zero session time; counter wrap/gigaword values; concurrent row creation and concurrent reconciliation.
- Access reaches quota/validity/data terminal state while connected; NAS/API unavailable; authorization database unavailable; repeat retries after partial RADIUS cleanup or successful disconnect.
- Poller SQL/runtime backlog and many active accesses: page with stable cursors and ensure later pages continue. Do not report a run as successful when rows were skipped due to unresolved identities or connection failure.
- No independent multi-session cumulative balance guarantee exists in v1. `shared_users > 1` is rejected; even `shared_users = 1` is not safe under concurrent logins unless the deployed FreeRADIUS/NAS path enforces the limit. This is a hard release constraint.
- Byte-cap enforcement from accounting is delayed. `radacct` interim cadence and scheduler delay mean some overshoot can occur; document the measured maximum and disable capped cumulative offerings if the accepted bound is exceeded.

## External references and version-specific verification

- [FreeRADIUS SQL module reference (4.0)](https://www.freeradius.org/documentation/freeradius-server/4.0.0/reference/raddb/mods-available/sql.html) — documents SQL authorization/accounting tables, query configuration, and driver/connection behavior. It does **not** establish the deployed server's version, schema, query, cross-database visibility, latency, or fail-closed behavior.
- [RFC 2865 — RADIUS](https://www.rfc-editor.org/rfc/rfc2865) — protocol basis for authentication/authorization replies; standards do not guarantee this deployment's NAS enforcement of a reply attribute.
- [RFC 2866 — RADIUS Accounting](https://www.rfc-editor.org/rfc/rfc2866) — Accounting-Request records and session time/octet attributes; actual `radacct` schema, delivery cadence, retries, counter width, and session-ID reuse remain deployment facts.
- [RFC 5176 — Dynamic Authorization Extensions](https://www.rfc-editor.org/rfc/rfc5176) — defines Disconnect and CoA messages. It does not prove that the deployed RouterOS version/configuration supports or accepts a particular dynamic-authorization path; this plan uses the existing RouterOS Native API session-removal pattern unless deployment evidence requires otherwise.
- [MikroTik RouterOS Manual](https://manual.mikrotik.com/) — official manual entry point. The relevant pages were not retrievable during this research, so no vendor-specific guarantee is claimed here.

**Must be verified on deployed versions before release:** exact RouterOS and FreeRADIUS versions; RADIUS authorization module/query and access to current application state; `Simultaneous-Use` behavior during racing requests; `Session-Timeout` enforcement; RouterOS accounting Start/Interim/Stop and octet/gigaword semantics; `acctuniqueid` uniqueness/reuse; normalized NAS-to-site mapping; Native API permission and active-session removal semantics; outage and measured overshoot behavior.

## V1 decisions

These are the recommended product defaults for this release. They do not waive the deployment and test gates above.

1. **Hard validity:** Recommend a maximum of **86,400 seconds (24 hours)**, starting at access activation and continuing while disconnected. Product-owner approval is still required before release; connected-time quota is separate and is consumed only while connected.
2. **Data caps:** Keep `data_limit_mb` optional. Treat it as a hard cap, but enable capped cumulative packages only on deployments where the NAS enforces the cap or the measured accounting overshoot is explicitly accepted and documented for that deployment. If the required guarantee/bound is unknown or unacceptable, hide capped cumulative offers there; uncapped cumulative packages may be considered separately after their own gates pass. Do not claim exact real-time enforcement from periodic accounting.
3. **Concurrency:** Set `shared_users = 1` for cumulative packages in v1. Reject larger values in server validation. If the deployed FreeRADIUS/RouterOS combination cannot prevent racing logins from creating two live sessions, keep all cumulative sales disabled on that deployment until the authorization gate is proven.
4. **Legacy shared usernames:** Do not silently rewrite credentials or reassign accounting for active legacy accesses. New cumulative purchases receive unique per-access RADIUS usernames. Existing shared-username accesses are ineligible for cumulative metering until they expire or are explicitly migrated with an audited, tested operator procedure.
5. **Authorization failure:** Fail closed for cumulative login when the current entitlement state cannot be read or verified. Do not grant provisional access by default.

The application flag `HOTSPOT_CUMULATIVE_PACKAGES_ENABLED` defaults to `false`. Keep it disabled until the per-login authorization, accounting, single-session enforcement, exact-session disconnect, and data-cap gates above have been verified for the deployed stack.
