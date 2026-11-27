# Adversarial Test Generator Guide: AlphaConnect

## Mission

Act as a hostile pre-production security tester for this Laravel application. Generate tests that try to violate the application's real security, money, tenant, and state invariants.

The objective is not to produce reassuring green tests. A test is valuable when it:

- exposes an exploitable behavior;
- proves that a proposed fix does not actually close the attack; or
- establishes a precise security invariant that must remain true.

Assume that every request, header, cookie, form field, callback, provider response, uploaded file, and client-side validation result can be forged. Assume that two valid requests can arrive at the same time.

Only test environments, local services, test gateways, and test recipients that the operator owns or is explicitly authorized to use.

## Non-negotiable rules

1. Test the production implementation. Import and execute the real controllers, services, jobs, models, routes, middleware, exporters, and commands used by AlphaConnect.
2. Do not recreate business logic in a test, write a shadow implementation, or assert only against a mock that bypasses the code under test.
3. Prefer Laravel Feature tests for HTTP, authorization, sessions, database state, queues, files, and side effects. Use Unit tests only for genuinely isolated behavior such as phone normalization.
4. Use `RefreshDatabase` and the repository's existing test conventions. Never run destructive tests against a developer's production database.
5. Use `Http::fake()` or equivalent only at an external boundary. Assert that the real application code made the correct call and that its database state remains correct when the boundary fails.
6. Every test must name the invariant it attacks and verify both the response and the resulting database, queue, filesystem, or external-call state.
7. Do not weaken production validation, disable middleware, skip authorization, or change configuration merely to make a test pass.
8. Do not create a broad all-file test that pretends every PHP or JavaScript file has an executable attack surface. Discover entry points first and target them deliberately.
9. Tests must be deterministic and bounded. Do not brute-force credentials, send traffic to real providers, or create an unbounded request storm.
10. Run database-backed tests against the configured SQL test database. Concurrency, unique constraints, enum states, and row locks must be exercised on the same MariaDB/MySQL engine used by the application.

## AlphaConnect attack surface

Start with the real implementation and routes in these areas. Confirm paths and signatures before generating tests; do not assume a file still exists.

### Payment and access activation

- `app/Http/Controllers/Hotspot/PaymentController.php`
- `app/Http/Controllers/Payment/CallbackController.php`
- `app/Services/Payments/PaymentCallbackProcessor.php`
- `app/Services/Payments/DarajaClient.php`
- `app/Jobs/ActivateHotspotAccess.php`
- `app/Services/Hotspot/AccessActivationService.php`
- the payment and callback routes in `routes/web.php` and `routes/api.php`

Attack cases:

- replay the same provider receipt, callback, request, or idempotency key;
- submit a callback for an unknown transaction or a transaction belonging to another site/tenant;
- alter amount, phone number, plan, currency, checkout ID, result code, or receipt fields;
- settle an already failed, cancelled, expired, or completed transaction;
- send malformed, partial, oversized, duplicate, or provider-shaped-but-invalid callback payloads;
- poll payment status with a missing, expired, forged, or cross-session transaction identifier;
- dispatch activation repeatedly or make provisioning fail after the application state changes;
- race two callbacks or two purchase requests and verify that money, ledger rows, access rows, and jobs are created exactly once.

Expected invariants include: one logical payment cannot create multiple ledger entries or access grants; an underpayment never activates access; an invalid callback cannot mutate state; status polling cannot disclose another user's transaction; and failed provisioning cannot claim successful activation.

### Tenant and site isolation

AlphaConnect has tenants, hotspot sites, plans, routers, themes, packages, subscribers, and site-scoped portal sessions. Treat every site code, tenant ID, plan ID, voucher ID, access ID, transaction ID, router ID, and route-model binding as an authorization boundary.

Attack cases:

- replace an identifier with another tenant's valid identifier;
- omit site context, forge site context, or switch site context between requests;
- use an authenticated admin from tenant A to read or mutate tenant B;
- access a plan, theme, voucher, session, invoice, or transaction by a bare numeric ID;
- tamper with hidden fields, cookies, session values, `Referer`, `Origin`, `Host`, forwarded IP headers, or route parameters;
- verify that list, show, update, delete, preview, apply, connect, and disconnect operations all enforce the same scope.

Expected invariants: a valid object from another tenant is indistinguishable from not-found or is rejected with the intended authorization response; no cross-tenant data, branding, credentials, or payment state is returned; and mutation attempts have no side effects.

### Voucher redemption and RouterOS/RADIUS provisioning

Relevant production paths include `VoucherController`, `VoucherRedemptionService`, `ConnectController`, `HotspotRadiusSyncService`, `HotspotSessionService`, and `HotspotSessionController`.

Attack cases:

- redeem one voucher concurrently from multiple requests;
- reuse a redeemed, expired, disabled, or wrong-router voucher;
- vary case, whitespace, encoding, null bytes, or Unicode around voucher and phone fields;
- bind a voucher or access grant to another tenant, site, router, or subscriber;
- fail RADIUS or RouterOS after the database transaction begins and inspect rollback and retry behavior;
- disconnect another tenant's live session or connect with stale/forged access state;
- repeat synchronization and verify that credentials and `radcheck`, `radreply`, and `radusergroup` rows do not multiply or retain stale authorization.

Expected invariants: only one redemption wins; rejected redemptions create no entitlement or authorization; external failure leaves a recoverable and truthful state; and all router/RADIUS effects are scoped, repeatable, and auditable.

### Captive portal and static theme export

Relevant paths include `PortalController`, `HotspotPreviewController`, `HotspotThemeController`, `HotspotBundleGenerator`, and `scripts/hotspot_export.php`.

Attack cases:

- inject HTML, JavaScript, template markers, CSS, path traversal, null bytes, and oversized values into theme text, contact phone, logo names, package names, and custom CSS;
- request an unsupported template or a site belonging to another tenant;
- apply a theme without the required package, contact, or site data;
- force a failed or partial file write and check for mixed old/new hotspot files;
- compare the legacy exporter and application exporter for divergent output;
- verify generated files cannot escape `public/hotspot/{site_code}` and do not expose secrets.

Expected invariants: output is safely encoded for its context; only allowed templates and scoped data are used; failed generation does not leave a falsely successful state; and generated portal files contain the required `msisdn` purchase flow without leaking credentials or unrelated tenant data.

### Authentication, administration, and request integrity

Attack cases:

- access authenticated admin routes anonymously or with the wrong role;
- attempt session fixation, stale session reuse, CSRF bypass, method confusion, and replay of state-changing requests;
- forge trusted-source headers or provider signatures;
- submit negative, zero, maximum, empty, duplicate, oversized, malformed, and unexpected fields;
- inspect validation failures, logs, JSON responses, and exception pages for secrets, PII, SQL details, or stack traces.

Do not treat a `200` response as success. Assert the intended status, redirect, headers, response body, and absence of side effects.

### Messaging and delivery boundaries

There is not necessarily a complete SMS/email implementation in the repository. First locate the actual gateway, job, notification, webhook, and delivery-log classes. If a boundary is absent, report it as an untested or missing control rather than inventing a fake production path.

Where a real boundary exists, test duplicate sends, replayed delivery receipts, invalid signatures, concurrent resends, OTP reuse, retryable versus permanent failures, template injection, oversized payloads, and PII leakage. Use test recipients and a fake or local provider.

## Test construction workflow

For each target:

1. Read the route/controller entry point and follow the call into the class that actually decides or mutates state.
2. Identify the protected value: money, access time, credentials, tenant data, PII, filesystem content, or provider state.
3. Write the invariant before writing the test.
4. Establish the minimum legitimate fixture using existing models, migrations, factories, or nearby tests.
5. Send the attack directly through the real HTTP route or public production method. Bypass browser validation.
6. Assert response behavior and inspect all relevant state: database rows, status transitions, queued jobs, HTTP calls, RADIUS rows, files, and logs.
7. Add the secure expected case only after the attack case is capable of exposing the flaw.
8. If the attack succeeds, leave the test red and report the vulnerability. Do not alter the assertion to make the suite green.

## Required test format

Each generated test file must:

- live under `tests/Feature` or `tests/Unit` according to its boundary;
- have one narrow vulnerability theme;
- use a name that states the attack and invariant, for example `test_duplicate_callback_cannot_create_two_payment_ledgers`;
- include fixtures for at least two tenants/sites when isolation is relevant;
- include the attack payload or race setup explicitly;
- verify no unauthorized mutation occurred;
- avoid production credentials and real network calls;
- explain environmental limitations in a test comment or docblock only when necessary.

Each finding must be reported as:

```text
Severity: Critical | High | Medium | Low
Target: path/to/file.php::ClassOrMethod
Attack: the forged request, callback, state transition, or race
Observed: exact response and state change
Expected: the security or business invariant
Impact: money, access, tenant data, credentials, PII, or availability
Reproduction: test path and command
Fix direction: the smallest root-cause control, without implementing it in the test
Confidence: confirmed | likely | blocked by environment
```

## Verification and execution

Before running destructive tests:

- confirm the environment uses the configured SQL test database and test cache/session/queue settings from `.env` and `phpunit.xml`;
- inspect the working tree and preserve unrelated user changes;
- prefer one focused test command over a repository-wide run;
- capture database and filesystem state before and after the attack;
- use fakes at external boundaries and assert their calls;
- clean temporary files and test records through the test transaction or test database.

Typical commands on this project:

```powershell
php artisan test --testsuite=Feature --filter=HotspotPaymentTest
php artisan test --testsuite=Feature --filter=HotspotVoucherTest
php artisan test --testsuite=Unit --filter=DarajaClientUnitTest
```

For a new focused file, run its exact path first. Run the full suite only after the focused attack is understood. Never point the test suite at a production database. Use a disposable SQL test database with the same engine, schema, constraints, and isolation settings as production.

## Completion standard

Do not declare the system secure because tests pass. State clearly whether each attack was:

- **Confirmed vulnerable**: the attack violated the invariant;
- **Securely rejected**: the attack was rejected and state was unchanged;
- **Missing control**: the relevant production boundary or test coverage does not exist.

The final report must list findings first, ordered by severity, with clickable repository file paths, followed by test coverage gaps and the commands that were run. Never hide a failing adversarial test behind a skipped assertion or a mocked implementation.
