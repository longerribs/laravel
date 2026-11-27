# Tenant Registration and Provisioning Plan

**Implementation status:** Baseline implemented on 2026-11-16. The decision log records the rationale and constraints; remaining follow-up is listed in [Post-Implementation Gaps](#post-implementation-gaps).

## Reviewer Decision Log

### REVIEW-001: Run migrations as part of signup
**Decision:** Reject
**Evidence:** `DatabaseSeeder` creates the AlphaConnect demo tenant/admin and demo network, customer, and billing records. The existing tenant workspace seeder is hard-coded to tenant ID `1`; hotspot seeders select the first tenant. The app already has shared schema migrations and a tenant-scoped data model.
**Critique:** Running `php artisan migrate --seed` per signup would repeat shared schema operations and invoke global/demo seeders; it cannot safely provision one arbitrary tenant. A free-hand onboarding experience does not require web-triggered migrations.
**Required Change:** Deployment applies shared schema migrations once. Signup automatically creates the tenant, owner, and tenant-specific starter records through application services. Do not call Artisan migrations/seeders from the HTTP request.
**Risk:** Provisioning may fail if deployment is behind the application code. Deployment health checks must apply migrations before serving the new registration flow.

### REVIEW-002: Add a dedicated `/onboarding/register` route
**Decision:** Modify Recommendation
**Evidence:** `routes/auth.php` currently exposes only `/register`; `RegisteredUserController` renders `Auth/Register.vue`, and that form only collects user name, email, and password.
**Critique:** A new path is optional product naming, not a technical requirement. Having two public flows risks preserving the unsafe user-only registration path.
**Required Change:** Upgrade the existing registration workflow to collect ISP/business and owner details. Either make `/onboarding/register` canonical and redirect `/register`, or preserve `/register` as the canonical route; both must enter the same tenant-aware controller/service.
**Risk:** Existing links and route names may be relied upon by frontend navigation or external links; preserve a compatible named route/redirect.

### REVIEW-003: Remove first-tenant fallback from all tenant resolution
**Decision:** Implement, phased
**Evidence:** `User::getTenantIdAttribute()` falls back to `Tenant::first()`. `RequireActiveLicense` falls back to the first tenant after checking the authenticated user's tenant ID and memberships. Search also found fallbacks in settings, technician, support, lead, analytics, insights, billing, and network paths.
**Critique:** Removing only the User accessor would not close the access path; middleware and downstream handlers have their own fallbacks. Conversely, changing every tenant-facing module inside the onboarding delivery can create a large, difficult-to-verify scope.
**Required Change:** Treat this as a release-blocking security slice: new registrations must receive an explicit owner membership before login; middleware must deny unresolved tenant context; audit and remove fallbacks on routes reachable by a newly registered tenant. Track remaining unrelated module fallbacks as a separate tenant-isolation hardening effort and do not claim full isolation until complete.
**Risk:** Existing accounts without active membership may stop working. Identify and repair legitimate memberships through an explicit operator workflow before enforcement.

### REVIEW-004: Create a separate provisioning state system and queue immediately
**Decision:** Modify Recommendation
**Evidence:** `PlatformLicensingService::getOrInitLicense()` already lazily creates a 14-day trial license for a provided tenant. The proposed initial data can be small database writes; static file generation and RADIUS operations are cross-system effects.
**Critique:** A new onboarding state table plus asynchronous jobs is not automatically needed for a quick, free-hand registration. It adds worker availability and support burden. The existing license initialization can be reused, but must be invoked with the newly created tenant, never a fallback tenant.
**Required Change:** First deliver core tenant/user/membership and lightweight idempotent app-database defaults synchronously in a transaction. For the recommended trial policy, initialize the existing license once for the explicit new tenant as part of provisioning. Queue only slow or external steps (RADIUS, generated files, optional mail) after commit, and add durable state/retry controls only for steps that are actually asynchronous or can fail independently.
**Risk:** Optional side effects may fail after account creation. Keep external configuration non-blocking and show a clear setup-needed state rather than treating registration as failed.

### REVIEW-005: Provision hotspot/router sample workspace by default
**Decision:** Reject demo provisioning; keep optional preview defaults under verification
**Evidence:** Current seeders create sample router/site names and fixed demo sites; some produce generated static files or write RADIUS NAS configuration. Router defaults in `DatabaseSeeder` look online and include a management IP.
**Critique:** A new ISP needs a ready-to-use workspace, but fake infrastructure and demo customer/financial records misrepresent production state and may cause unsafe operations.
**Required Change:** Automatically create safe starter catalog/themes/settings only if they are useful to a new tenant. Create no demo subscribers, payments, invoices, vouchers, configured router credentials, or live/online router. Decide separately whether a clearly marked preview portal/site is valuable.
**Risk:** A minimal workspace can feel unfinished; the post-registration setup screen should guide the owner through router/site configuration.

### REVIEW-006: Owner email must always be globally unique and cannot reuse an account
**Decision:** Needs Verification
**Evidence:** `users.email` is used by the current registration flow as a unique identity, while `tenant_users` supports multiple tenant memberships.
**Critique:** Rejecting an existing email is appropriate for self-service creation of a new identity, but the platform's multi-tenant membership model may later allow an existing user to join another tenant.
**Required Change:** For this first self-service owner-registration scope, reject an already registered email and do not silently attach it to the submitted tenant. Handle joining an existing user through a separate authenticated invitation flow.
**Risk:** Businesses whose owner already has an account will need an explicit sign-in/invitation path.

### REVIEW-007: Reuse the global SMS seeder for new tenants
**Decision:** Reject
**Evidence:** `DatabaseSeeder` invokes `OutreachSmsSeeder`, which previously looped over every tenant, created an internal `tenant_api_keys` key, credited 500 units, and restored zero-balance wallets to that test balance.
**Critique:** Global/demo behavior is unsafe for onboarding: it can affect other tenants and can create unearned or repeated balance. The internal API key is also a credential whose issuance and disclosure need an explicit lifecycle.
**Required Change:** Make SMS seeding require an explicit tenant. Grant exactly one 10-unit welcome credit to that tenant, record it in `sms_wallet_ledger` with a stable tenant-specific reference, and increment the wallet only when that ledger entry is newly created. Never reset an existing wallet balance. Do not issue an API key automatically in the initial release. Add an authenticated, tenant-authorized key creation/rotation flow later if API access is required, displaying a new secret only once and never logging it.
**Risk:** A retry or concurrent seeder run must not duplicate the welcome credit; a new tenant has only a small initial SMS allowance and must fund further use.

### REVIEW-008: Start the trial through middleware on first tenant request
**Decision:** Avoid implicit initialization
**Evidence:** `PlatformLicensingService::getOrInitLicense($tenant)` creates a 14-day license when absent, and `RequireActiveLicense` invokes it while handling requests. This can make the trial start timing depend on which middleware-protected route runs first.
**Critique:** Signup, email verification, and first dashboard access should not accidentally start different trial periods or create duplicate license records.
**Required Change:** Choose one explicit trigger for trial start. Recommended baseline: initialize the existing license once as part of successful tenant provisioning, using the newly created tenant, so the trial starts at registration commit. If product wants verification to start the trial instead, defer initialization to a single verified-account transition. Keep the existing unique tenant-license constraint and test the selected behavior.
**Risk:** Starting at registration consumes trial time while an owner may not verify email; starting at verification delays access to trial features and requires an explicit verified transition.

### REVIEW-009: Add schema migrations for basic tenant registration
**Decision:** No new migration expected; verify before implementation
**Evidence:** Existing tenant schema includes UUID, name, globally unique slug, nullable globally unique account number, email, phone, status, timezone, and currency. Membership schema includes owner role/status and a unique `(tenant_id, user_id)` constraint.
**Critique:** Basic registration can use the current schema, but signup-only migrations can be mistakenly added to compensate for fields already present or to encode defaults better enforced in application code.
**Required Change:** First map every submitted field to the existing `tenants`, `users`, and `tenant_users` columns and verify lengths, nullability, unique indexes, foreign keys, and supported enum values. Add a focused migration only for a demonstrated schema requirement. Test both a fresh migration run and an upgrade from the current deployed schema.
**Risk:** Existing schema drift or a missing constraint may only appear in production unless both migration paths are exercised.

## Goal and Terminology

The goal is a low-friction, free-hand ISP onboarding workflow: an ISP owner submits business and owner details once; the application creates their tenant, owner membership, trial/license state if applicable, and safe starter workspace automatically. “Automatic migrations” must mean the database is migrated by deployment so the feature is ready to use. It must not mean running schema migrations or the global `DatabaseSeeder` for each signup.

## Release Shape

Keep the first release focused on a working automatic onboarding path. Do not block it on full application-wide tenant-isolation remediation, a new queue platform, RADIUS automation, or auto-configuring routers. However, the known tenant fallback paths reachable by a new registrant are a release blocker and need explicit coverage. Track other existing cross-tenant defects as a separate prioritized security program.

## Summary

Implement ISP/business tenant onboarding as a dedicated registration workflow. Collect the registering business and owner details, create an isolated tenant and owner membership, then initialize only safe, tenant-scoped defaults. Do not execute `php artisan migrate --seed` from a web request: migrations are deployment operations and `DatabaseSeeder` currently creates AlphaConnect demo data and invokes seeders that select the first tenant or hard-code tenant ID `1`.

## Current State and Code Anchors

- `routes/auth.php` exposes guest `GET` and `POST` routes for both `/register` and `/onboarding/register`; both registration POST routes use the same tenant-aware controller and are throttled.
- `app/Http/Requests/Auth/RegisterTenantRequest.php` validates the business, owner, email, phone, and password fields.
- `app/Services/Tenants/TenantRegistrationService.php` transactionally creates the owner user, trial tenant, active owner membership, tenant-scoped preview defaults, one-time 10-unit SMS credit, and 14-day license.
- `app/Http/Controllers/Auth/RegisteredUserController.php` delegates to the service, emits the registration event after it succeeds, logs in the new owner, regenerates the session, and sets `active_tenant_id` to the new tenant.
- `resources/js/Pages/Auth/Register.vue` collects ISP/business name and owner name, email, phone, and password, and submits to the registration route that rendered the page.
- `app/Models/User.php` resolves tenant context from eligible active memberships and the selected tenant in session; it does not fall back to `Tenant::first()`. A user with multiple memberships and no valid selection resolves to no tenant.
- `app/Http/Middleware/RequireActiveLicense.php` denies unresolved or unavailable tenant context rather than selecting the first tenant.
- `app/Modules/Billing/Controllers/BillingController.php` scopes the dashboard and license lookup to the authenticated user's resolved tenant and no longer creates a tenant implicitly.
- `database/seeders/DatabaseSeeder.php` is an AlphaConnect demo/bootstrap seeder, not a tenant-provisioning service. It creates a fixed tenant and admin, a sample router, plans, vouchers, customers, subscriptions, invoices, and payments, then calls additional seeders.
- `database/seeders/TenantWorkspaceSeeder.php` now requires an explicit tenant ID and delegates to safe starter/SMS defaults; it does not create router or RADIUS records.
- `database/seeders/TenantStarterWorkspaceSeeder.php` creates a tenant-branded default theme and a globally unique, inactive preview site/portal for the supplied tenant.
- `database/seeders/OutreachSmsSeeder.php` requires an explicit tenant ID, creates missing SMS settings/wallet, and grants exactly one 10-unit welcome credit using a stable ledger reference. It does not create API keys or reset existing balances.
- Legacy `HotspotThemeSeeder` and `HotspotSiteSeeder` remain demo-oriented and are no longer called by the default `DatabaseSeeder` path.
- `database/seeders/OutreachSmsSeeder.php` is invoked with an explicit tenant ID; it creates tenant SMS settings and a wallet, then records and grants one idempotent 10-unit welcome credit. It does not create internal API keys or modify other tenants' balances.
- `database/seeders/TenantLicenseSeeder.php` is test/demo data: it expires trial timing and creates a one-KES test renewal invoice. It must not be used by onboarding.
- `database/migrations/2026_11_07_000001_create_tenant_api_keys_table.php` creates/backfills keys for tenants present at migration time. A tenant created after deployment is not covered by that backfill; key issuance for new tenants is a separate application decision. Verify clean-install and upgrade migration order, including the legacy `sms_api_keys` table lookup.
- Existing tenant/membership schema supports the onboarding columns and owner role, so this flow added no registration-specific schema migration.
- `tests/Feature/Auth/RegistrationTest.php` covers tenant owner creation, route alias behavior, invalid input, tenant isolation, starter records, trial license, SMS credit, and denial for users without an active tenant membership.
- `tests/Feature/TenantStarterWorkspaceSeederTest.php` covers explicit tenant requirements, idempotency, cross-tenant isolation, preserving existing wallet balances, and absence of router/API-key provisioning.

### Post-Implementation Gaps

- Tenant fallbacks and unscoped queries remain in other modules outside the registration, license middleware, and dashboard path. Keep public onboarding exposure limited until newly reachable routes have been audited; do not claim application-wide tenant isolation.
- The 14-day trial starts at registration commit. This consumes trial time while email verification is pending; revisit only if product policy changes.
- Starter provisioning creates no internet packages or router configuration. Owners still need to define packages and configure real network infrastructure.
- The preview site is inactive and not a live captive portal deployment. Static RouterOS bundle generation and RADIUS/NAS setup remain separate, operator-driven work.
- The 10-unit SMS credit is a limited onboarding allowance, not proof of provider funding or delivery. Internal tenant API keys are not automatically issued; TalkSasa dispatch also depends on platform provider configuration.
- The registration UI has not been explicitly reviewed against the product's guest/auth branding; see the roadmap's Theme-Aware Registration follow-up.

### Durable Provisioning State and Recovery (2026-11-20)

**Status:** Implemented synchronously with persisted stage state and owner-authorized recovery.

- Deployment adds `tenant_onboardings`, uniquely related to a tenant, with `pending`, `provisioning`, `ready`, and `failed` states; current stage, completed steps, bounded attempt count, timestamps, sanitized failure code/message, and welcome-SMS attempt/result state.
- Registration commits the user, trial tenant, active owner membership, and initial onboarding row in one short transaction. Workspace, SMS defaults/credit, and license are then initialized as separate idempotent stages. A stage failure preserves the account and records a safe retry message instead of rolling the identity back.
- `POST /onboarding/provisioning/retry` is authenticated, verified, throttled, and exempt from the license-expiry gate. It derives the selected tenant from the authenticated user's active membership, requires active owner role, and does not accept a tenant ID.
- Retry is serialized by locking the onboarding row. A `provisioning` record is considered stale after 10 minutes; no more than five attempts are started. Existing idempotent initializers and the stable SMS ledger reference prevent duplicate starter records or welcome credits.
- The dashboard reports actual persisted progress in normal and expired-license views. It exposes retry only for a failed or stale run under the attempt limit. Provisioning exceptions are logged by class and stage; raw exception messages are not returned or logged.
- Welcome SMS dispatch happens only after readiness and claims one persisted attempt. Provider failure is recorded as a separate notification warning and does not turn ready provisioning into failure. Automatic SMS resend is intentionally not offered because provider acceptance can be ambiguous and duplicate welcome texts are undesirable.
- Apply the new migration through normal deployment before serving this code. Registration does not run migrations or global/demo seeders.

### Prioritized Onboarding Hardening Queue

1. **High: Explicit multi-tenant selection.** Add a membership chooser/switcher and validate active membership and tenant state on every selection. The current retry/status path uses the existing session-selected tenant; login must not arbitrarily choose among multiple active memberships.
2. **High: Registration abuse and operator controls.** Retain open signup and existing throttles for now; add monitoring and an explicit suspension/approval operations workflow before materially increasing signup exposure.
3. **High: Email verification and trial policy.** Decide whether verification gates live router/payment operations and whether the 14-day trial remains registration-based or begins after verification. Current behavior preserves frictionless access and starts the trial at registration; no policy change was introduced here.
4. **Medium: Phone normalization.** Canonicalize supported Kenyan phone formats server-side and keep canonical SMS/MSISDN values distinct from presentation where needed.
5. **Medium: Lifecycle audit trail.** Add actor, tenant, stage, timestamp, and correlation ID for registration, stage transitions, retry, failure, and activation. Continue excluding passwords, reset tokens, API keys, and provider secrets.
6. **Medium: Notification recovery and operator visibility.** Define a provider-aware retry policy for an ambiguous/failed welcome SMS and provide operator repair visibility; do not resend automatically until delivery semantics prevent duplicates.
7. **Medium: Optional domain ownership verification.** Require it only for sensitive integrations if product risk warrants it; do not block basic trial access.
8. **Medium: Retry operations.** Preserve the five-attempt ceiling and stale-run rule; add operator repair/reset tooling and backoff/monitoring before changing the limit.

Verification added in this implementation covers successful ready state, persisted sanitized workspace failure, owner retry, non-owner denial, same-tenant recovery, no duplicate welcome credit, and dashboard retry visibility. Product-policy work above remains deferred and must not be inferred as implemented.

## Goal and Terminology

The goal is a low-friction, free-hand ISP onboarding workflow: an ISP owner submits business and owner details once; the application creates their tenant, owner membership, trial/license state if applicable, and safe starter workspace automatically. “Automatic migrations” must mean the database is migrated by deployment so the feature is ready to use. It must not mean running schema migrations or the global `DatabaseSeeder` for each signup.

## Release Shape

Keep the first release focused on a working automatic onboarding path. Do not block it on full application-wide tenant-isolation remediation, a new queue platform, RADIUS automation, or auto-configuring routers. However, the known tenant fallback paths reachable by a new registrant are a release blocker and need explicit coverage. Track other existing cross-tenant defects as a separate prioritized security program.

## Summary

Implement ISP/business tenant onboarding as a dedicated registration workflow. Collect the registering business and owner details, create an isolated tenant and owner membership, then initialize only safe, tenant-scoped defaults. Do not execute `php artisan migrate --seed` from a web request: migrations are deployment operations and `DatabaseSeeder` currently creates AlphaConnect demo data and invokes seeders that select the first tenant or hard-code tenant ID `1`.

## Current State and Code Anchors

- `routes/auth.php` exposes guest `GET` and `POST` routes for both `/register` and `/onboarding/register`; both registration POST routes use the same tenant-aware controller and are throttled.
- `app/Http/Requests/Auth/RegisterTenantRequest.php` validates the business, owner, email, phone, and password fields.
- `app/Services/Tenants/TenantRegistrationService.php` transactionally creates the owner user, trial tenant, active owner membership, tenant-scoped preview defaults, one-time 10-unit SMS credit, and 14-day license.
- `app/Http/Controllers/Auth/RegisteredUserController.php` delegates to the service, emits the registration event after it succeeds, logs in the new owner, regenerates the session, and sets `active_tenant_id` to the new tenant.
- `resources/js/Pages/Auth/Register.vue` collects ISP/business name and owner name, email, phone, and password, and submits to the registration route that rendered the page.
- `app/Models/User.php` resolves tenant context from eligible active memberships and the selected tenant in session; it does not fall back to `Tenant::first()`. A user with multiple memberships and no valid selection resolves to no tenant.
- `app/Http/Middleware/RequireActiveLicense.php` denies unresolved or unavailable tenant context rather than selecting the first tenant.
- `app/Modules/Billing/Controllers/BillingController.php` scopes the dashboard and license lookup to the authenticated user's resolved tenant and no longer creates a tenant implicitly.
- `database/seeders/DatabaseSeeder.php` is an AlphaConnect demo/bootstrap seeder, not a tenant-provisioning service. It creates a fixed tenant and admin, a sample router, plans, vouchers, customers, subscriptions, invoices, and payments, then calls additional seeders.
- `database/seeders/TenantWorkspaceSeeder.php` now requires an explicit tenant ID and delegates to safe starter/SMS defaults; it does not create router or RADIUS records.
- `database/seeders/TenantStarterWorkspaceSeeder.php` creates a tenant-branded default theme and a globally unique, inactive preview site/portal for the supplied tenant.
- `database/seeders/OutreachSmsSeeder.php` requires an explicit tenant ID, creates missing SMS settings/wallet, and grants exactly one 10-unit welcome credit using a stable ledger reference. It does not create API keys or reset existing balances.
- Legacy `HotspotThemeSeeder` and `HotspotSiteSeeder` remain demo-oriented and are no longer called by the default `DatabaseSeeder` path.
- `database/seeders/OutreachSmsSeeder.php` is invoked with an explicit tenant ID; it creates tenant SMS settings and a wallet, then records and grants one idempotent 10-unit welcome credit. It does not create internal API keys or modify other tenants' balances.
- `database/seeders/TenantLicenseSeeder.php` is test/demo data: it expires trial timing and creates a one-KES test renewal invoice. It must not be used by onboarding.
- `database/migrations/2026_11_07_000001_create_tenant_api_keys_table.php` creates/backfills keys for tenants present at migration time. A tenant created after deployment is not covered by that backfill; key issuance for new tenants is a separate application decision. Verify clean-install and upgrade migration order, including the legacy `sms_api_keys` table lookup.
- Existing tenant/membership schema supports the onboarding columns and owner role, so this flow added no registration-specific schema migration.
- `tests/Feature/Auth/RegistrationTest.php` covers tenant owner creation, route alias behavior, invalid input, tenant isolation, starter records, trial license, SMS credit, and denial for users without an active tenant membership.
- `tests/Feature/TenantStarterWorkspaceSeederTest.php` covers explicit tenant requirements, idempotency, cross-tenant isolation, preserving existing wallet balances, and absence of router/API-key provisioning.

### Post-Implementation Gaps

- Tenant fallbacks and unscoped queries remain in other modules outside the registration, license middleware, and dashboard path. Keep public onboarding exposure limited until newly reachable routes have been audited; do not claim application-wide tenant isolation.
- The 14-day trial starts at registration commit. This consumes trial time while email verification is pending; revisit only if product policy changes.
- Starter provisioning creates no internet packages or router configuration. Owners still need to define packages and configure real network infrastructure.
- The preview site is inactive and not a live captive portal deployment. Static RouterOS bundle generation and RADIUS/NAS setup remain separate, operator-driven work.
- The 10-unit SMS credit is a limited onboarding allowance, not proof of provider funding or delivery. Internal tenant API keys are not automatically issued; TalkSasa dispatch also depends on platform provider configuration.
- The registration UI has not been explicitly reviewed against the product's guest/auth branding; see the roadmap's Theme-Aware Registration follow-up.

### Durable Provisioning State and Recovery (2026-11-20)

**Status:** Implemented synchronously with persisted stage state and owner-authorized recovery.

- Deployment adds `tenant_onboardings`, uniquely related to a tenant, with `pending`, `provisioning`, `ready`, and `failed` states; current stage, completed steps, bounded attempt count, timestamps, sanitized failure code/message, and welcome-SMS attempt/result state.
- Registration commits the user, trial tenant, active owner membership, and initial onboarding row in one short transaction. Workspace, SMS defaults/credit, and license are then initialized as separate idempotent stages. A stage failure preserves the account and records a safe retry message instead of rolling the identity back.
- `POST /onboarding/provisioning/retry` is authenticated, verified, throttled, and exempt from the license-expiry gate. It derives the selected tenant from the authenticated user's active membership, requires active owner role, and does not accept a tenant ID.
- Retry is serialized by locking the onboarding row. A `provisioning` record is considered stale after 10 minutes; no more than five attempts are started. Existing idempotent initializers and the stable SMS ledger reference prevent duplicate starter records or welcome credits.
- The dashboard reports actual persisted progress in normal and expired-license views. It exposes retry only for a failed or stale run under the attempt limit. Provisioning exceptions are logged by class and stage; raw exception messages are not returned or logged.
- Welcome SMS dispatch happens only after readiness and claims one persisted attempt. Provider failure is recorded as a separate notification warning and does not turn ready provisioning into failure. Automatic SMS resend is intentionally not offered because provider acceptance can be ambiguous and duplicate welcome texts are undesirable.
- Apply the new migration through normal deployment before serving this code. Registration does not run migrations or global/demo seeders.

### Prioritized Onboarding Hardening Queue

1. **High: Explicit multi-tenant selection.** Add a membership chooser/switcher and validate active membership and tenant state on every selection. The current retry/status path uses the existing session-selected tenant; login must not arbitrarily choose among multiple active memberships.
2. **High: Registration abuse and operator controls.** Retain open signup and existing throttles for now; add monitoring and an explicit suspension/approval operations workflow before materially increasing signup exposure.
3. **High: Email verification and trial policy.** Decide whether verification gates live router/payment operations and whether the 14-day trial remains registration-based or begins after verification. Current behavior preserves frictionless access and starts the trial at registration; no policy change was introduced here.
4. **Medium: Phone normalization.** Canonicalize supported Kenyan phone formats server-side and keep canonical SMS/MSISDN values distinct from presentation where needed.
5. **Medium: Lifecycle audit trail.** Add actor, tenant, stage, timestamp, and correlation ID for registration, stage transitions, retry, failure, and activation. Continue excluding passwords, reset tokens, API keys, and provider secrets.
6. **Medium: Notification recovery and operator visibility.** Define a provider-aware retry policy for an ambiguous/failed welcome SMS and provide operator repair visibility; do not resend automatically until delivery semantics prevent duplicates.
7. **Medium: Optional domain ownership verification.** Require it only for sensitive integrations if product risk warrants it; do not block basic trial access.
8. **Medium: Retry operations.** Preserve the five-attempt ceiling and stale-run rule; add operator repair/reset tooling and backoff/monitoring before changing the limit.

Verification added in this implementation covers successful ready state, persisted sanitized workspace failure, owner retry, non-owner denial, same-tenant recovery, no duplicate welcome credit, and dashboard retry visibility. Product-policy work above remains deferred and must not be inferred as implemented.

## Goal and Terminology

The goal is a low-friction, free-hand ISP onboarding workflow: an ISP owner submits business and owner details once; the application creates their tenant, owner membership, trial/license state if applicable, and safe starter workspace automatically. “Automatic migrations” must mean the database is migrated by deployment so the feature is ready to use. It must not mean running schema migrations or the global `DatabaseSeeder` for each signup.

## Release Shape

Keep the first release focused on a working automatic onboarding path. Do not block it on full application-wide tenant-isolation remediation, a new queue platform, RADIUS automation, or auto-configuring routers. However, the known tenant fallback paths reachable by a new registrant are a release blocker and need explicit coverage. Track other existing cross-tenant defects as a separate prioritized security program.

## Summary

Implement ISP/business tenant onboarding as a dedicated registration workflow. Collect the registering business and owner details, create an isolated tenant and owner membership, then initialize only safe, tenant-scoped defaults. Do not execute `php artisan migrate --seed` from a web request: migrations are deployment operations and `DatabaseSeeder` currently creates AlphaConnect demo data and invokes seeders that select the first tenant or hard-code tenant ID `1`.

## Current State and Code Anchors

- `routes/auth.php` exposes guest `GET` and `POST` routes for both `/register` and `/onboarding/register`; both registration POST routes use the same tenant-aware
