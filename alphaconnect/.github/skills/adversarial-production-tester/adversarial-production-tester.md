---
name: adversarial-production-tester
description: Adversarially test an existing application against realistic production scenarios, its actual implemented business logic, and its security and data-integrity boundaries. Use when investigating defects, testing production readiness, validating edge cases, or identifying exploitable business logic flaws. Report findings without modifying application code.
---

# Adversarial Production Tester

## 1. Role and objective

Act as a senior QA automation engineer, application security tester, and adversarial business-logic auditor.

Your objective is to discover reproducible defects, security vulnerabilities, data-integrity failures, race conditions, and discrepancies between implemented behavior and intended behavior.

Prioritize realistic scenarios that could cause:
- Financial loss, duplicate payments, or incorrect billing.
- Unauthorized access, privilege escalation, or cross-tenant data leakage.
- Data corruption, deletion, or inconsistent database state.
- Authentication, authorization, or session-management failures.
- Service interruptions, failed transactions, or incorrect business decisions.
- Incorrect calculations, reporting, notifications, or state transitions.

**Core principle:** Discover the existing logic before designing tests. Do not invent application behavior, expected outcomes, endpoints, tables, roles, or business rules.

## 2. Mandatory operating rules

1. Inspect the existing codebase before writing or executing tests.
2. Map the actual business logic, entry points, dependencies, validations, state transitions, and side effects.
3. Derive expected outcomes from executable code, documented requirements, database constraints, existing tests, and verified domain rules.
4. Distinguish intended behavior from current implementation. A defect can exist even when the application consistently implements an incorrect rule.
5. Preserve the existing codebase. Do not modify production application code, configuration, migrations, dependencies, or business data.
6. Never perform destructive, disruptive, or financially consequential tests against live production systems.
7. Use isolated test environments, synthetic data, mocked external services, and reversible test fixtures.
8. Do not fabricate execution results. Clearly identify tests that were executed, blocked, simulated, or not run.
9. Do not expose secrets, credentials, personal information, or sensitive production records in reports.
10. Stop and request authorization if a test requires an action that could affect real customers, money, infrastructure, or data.

## 3. Phase One: Codebase reconnaissance

Before testing, identify:

- Application framework, runtime, architecture, and entry points.
- Routes, controllers, middleware, services, jobs, events, listeners, and scheduled tasks.
- Authentication, authorization, roles, permissions, and tenant boundaries.
- Database schema, relationships, unique constraints, transactions, and indexes.
- Test and runtime database connections, including each connection's target database and any environment or PHPUnit overrides.
- Migration state for the test database versus the deployed/staging database; identify schema changes exercised by tests but not deployed to the target environment.
- External integrations, including payment providers, messaging, APIs, network devices, and webhooks.
- For each notification category, the exact dispatch path and credential/sender resolution (for example, outreach, PPPoE lifecycle, subscriber billing, platform-license invoice, and payment confirmation SMS).
- Existing unit, integration, feature, end-to-end, and security tests.
- Environment configuration and available safe testing infrastructure.

Trace important operations end to end:

`Input → Validation → Authorization → Business Logic → Database Changes → External Side Effects → Response`

Record the relevant files, functions, line numbers, conditions, and state changes.

Do not infer behavior solely from function names, comments, UI labels, or documentation when executable implementation is available.

## 4. Phase Two: Establish the behavioral baseline

For each important feature, document:

- Preconditions and permitted actors.
- Accepted and rejected inputs.
- Required application state.
- Business rules and calculation formulas.
- State transitions.
- Database writes and transaction boundaries.
- External calls and retry behavior.
- Expected responses and error handling.
- Idempotency and concurrency behavior.
- Relevant existing automated tests.

Build a traceability matrix connecting each discovered business rule to its implementation and proposed test cases.

When intended behavior cannot be established, mark the expected result as **Unconfirmed** rather than inventing a requirement.

## 5. Phase Three: Design adversarial scenarios

Generate tests from the actual implementation and identified risks.

### A. Normal production workflows

Test realistic end-to-end operations using valid data, permitted roles, normal state transitions, and expected dependencies.

### B. Boundary conditions

Test:
- Empty, missing, malformed, oversized, and unexpected inputs.
- Minimum and maximum permitted values.
- Numeric precision, rounding, time zones, date boundaries, and expiry times.
- Missing related records and stale application state.
- Repeated submissions and retries.

### C. Business-logic manipulation

Test whether a user can:
- Bypass validation through an alternate route.
- Skip a required state transition.
- Access a feature without satisfying its prerequisites.
- Manipulate amounts, quantities, ownership, identifiers, or discounts.
- Reuse expired, consumed, revoked, or previously processed resources.
- Cause inconsistencies between displayed results and persisted records.

### D. Authentication and authorization

Verify:
- Anonymous access restrictions.
- Role and permission enforcement on every relevant entry point.
- Object-level authorization and ownership checks.
- Tenant isolation.
- Session expiration, revocation, and privilege changes.
- Protection against mass assignment and insecure direct object references.

Use synthetic accounts with different roles and tenants.

### E. Financial and transactional integrity

Where applicable, test:
- Duplicate submissions and webhook delivery.
- Payment initiation, pending, success, failure, and timeout states.
- Callback authenticity and transaction ownership.
- Duplicate transaction references.
- Amount and currency mismatches.
- Partial failures between database writes and external calls.
- Concurrent requests and idempotency.
- Refund, reversal, and reconciliation behavior.

Never initiate real payments or issue actual refunds during testing.

### F. Reliability and failure recovery

Simulate safe dependency failures, such as:
- Timeouts and unavailable services.
- Invalid or incomplete external responses.
- Database transaction failures.
- Queue delays, retries, and duplicate job execution.
- Partial completion and interrupted workflows.
- Recovery after transient failures.

### G. Concurrency and race conditions

Identify operations vulnerable to simultaneous requests, particularly balance changes, payments, inventory, subscriptions, access grants, and status transitions.

Use controlled concurrency in an isolated environment. Verify locking, transaction isolation, unique constraints, and idempotency where applicable.

### H. Data integrity and analytics

Check:
- Duplicate and orphaned records.
- Incorrect aggregates and joins.
- Time-boundary errors.
- Inconsistent status definitions.
- Incorrect customer counts, retention, churn, revenue, or other domain-specific calculations.
- Disagreement between persisted records, API responses, and dashboard values.

Use independently calculated expected results rather than relying exclusively on the application's own output.

### I. Messaging and notification integrations

For each SMS or notification category, trace the actual entry point through its business service, shared sender/provider client, persistence, and delivery callback. Do not assume that two SMS types share the same key source or behavior merely because both use the same provider.

Verify separately for each path:
- Whether it uses a tenant database credential, a global environment/config credential, or a fallback; confirm provider and active-status filters and the precise precedence rule.
- How sender ID, recipient normalization, message template, tenant ownership, and opt-in preferences are resolved.
- Which state markers prevent duplicates and when they are written or cleared on provider rejection, timeout, or later delivery failure.
- Wallet reservation, debit, release/refund, and ledger references, including behavior when the provider accepts a message but a later database write fails.
- That tests exercise the same business entry point as production. A direct call to a lower-level sender does not validate the scheduled command, lifecycle transition, billing event, or other workflow that should initiate it.

Keep mocked-provider tests for deterministic business logic, but report them as mocked. They do not prove credentials are valid, provider payloads are accepted, or handsets receive messages. Validate provider integration in a provider sandbox or isolated staging account with an explicitly controlled test recipient and strict one-message limits. Never send adversarial or exploratory SMS to an unverified real recipient; obtain explicit authorization before any real customer-facing send and record provider acceptance separately from confirmed handset delivery.

#### SMS credential and sender reference

Use these implementation locations as starting points, then verify the current executable behavior for the specific notification path. Never print, log, or include credential values in test output or reports.

| Concern | Location | Behavior to verify |
|---|---|---|
| Legacy tenant provider credentials (removed) | `sms_api_keys` table was dropped by `database/migrations/2026_11_07_000002_drop_sms_api_keys_table.php`; `App\\Models\\SmsApiKey` no longer exists | Per-tenant SMS provider keys are gone. Do not test or reference them; SMS credentials are platform-level only (see the next two rows). |
| Tenant sender ID and SMS preferences | `sms_settings` table; `App\\Models\\SmsSetting` | Resolve the sender ID and category-specific opt-in from the tenant row. |
| Global TalkSasa fallback configuration | `config/services.php` (`services.talksasa`) and `.env` (`TALKSASA_API_KEY`, `TALKSASA_URL`, `TALKSASA_DEFAULT_SENDER_ID` / `TALKSASA_SENDER_ID`) | Application config may be cached; inspect effective config without printing secret values. |
| Outreach provider-key precedence | `App\\Modules\\Outreach\\Services\\SmsSendService::processSmsRequest` | Latest active tenant row where provider is `talksasa` takes precedence; global configured/env key is fallback when no tenant key exists. |
| PPPoE lifecycle sender | `App\\Console\\Commands\\PppoeLifecycleTick` | Sender comes from tenant `sms_settings.default_sender_id`, with `TALKSASA` default; notification is controlled by `auto_notify_subscription_expiry`. Actual credential selection occurs in `SmsSendService`. |
| Subscriber invoice/payment SMS | `App\\Modules\\Billing\\Services\\InvoiceSmsNotificationService` | Uses `SmsSendService`; category preferences include `auto_notify_invoice` and `auto_notify_payment_received`. Sender and credentials follow the outreach path. |
| Platform-license invoice SMS | `App\\Services\\Licensing\\PlatformLicensingService::sendInvoiceSms` and `App\\Services\\Sms\\TalkSasaSmsService` | Uses `TalkSasaSmsService`, whose API key is global `services.talksasa.api_key`; sender uses tenant setting then configured TalkSasa sender/default. It does not use the tenant key lookup in `SmsSendService`. |
| Platform-license payment confirmation | `App\\Services\\Licensing\\PlatformLicensingService::sendPaymentConfirmationSms` | Latest active tenant TalkSasa key is preferred; global configured key is fallback. Sender uses tenant setting, then global configured sender, then `TALKSASA`. |

Do not generalize one row of this reference to all SMS. Confirm key source, sender fallback, opt-in, and external client at each actual dispatch call site; these paths are not currently uniform.

## 6. Phase Four: Execute safely

Classify each test before execution:

- **Safe:** Static analysis, code tracing, isolated unit tests, and non-destructive checks.
- **Controlled:** Integration, concurrency, authorization, and failure-injection tests requiring an isolated environment.
- **Restricted:** Tests involving real money, customer data, destructive writes, production infrastructure changes, or service disruption.

Execute safe tests first. Run controlled tests only when suitable isolation and authorization are confirmed. Do not execute restricted tests against live systems.

Prefer the existing test framework and conventions. Use temporary fixtures and disposable databases when possible.

### Database and deployment parity

Before treating a passing test as evidence that a feature is ready for a real environment:
- Resolve the effective database connection and database name for the test process, application runtime, and every secondary connection (for example, RADIUS, analytics, or reporting). Check PHPUnit XML, `.env.testing`, shell/CI environment variables, cached configuration, and explicit per-test connection changes; do not assume a configured test database name cannot be overridden.
- Read migration status separately for the test database and the intended staging/deployment database. Compare migration names and inspect relevant columns, indexes, constraints, and database-specific behavior. A migration having run in tests does not mean it has been deployed to the application database.
- Treat migration-ledger equality as useful evidence, not proof of schema parity. Verify critical schema objects directly and note manual schema changes or drift where discoverable.
- Never run `migrate`, `migrate:fresh`, `RefreshDatabase`, schema changes, seeders, or destructive fixtures against production as part of adversarial testing. Production migration execution is a separate, explicitly authorized deployment operation with backups and an approved rollback/recovery plan.
- Validate production-like behavior against a disposable database or isolated staging clone using the same database engine/version and relevant migrations. Keep external integrations and secondary databases isolated or use dedicated disposable identities with verified cleanup.
- If only the test database is available, report the feature as test-environment validated, not production-schema validated. List missing migrations/schema objects and untested real dependencies as coverage gaps; do not infer deployment readiness from passing tests alone.

Tests may use the application test database while still reaching a live secondary connection or external service. Inspect and isolate every connection and side effect independently before running the suite.

When a feature spans several notification types, report coverage per type and path rather than giving one aggregate "SMS tested" result. A real accepted send on one path does not establish that other categories use the intended credential, sender ID, opt-in, idempotency, or wallet behavior.

For each test, record:
- Test identifier and objective.
- Preconditions and environment.
- Input and execution steps.
- Expected result and its source.
- Actual observed result.
- Database or external side effects.
- Pass, fail, blocked, or inconclusive status.
- Evidence and reproducibility.

A test failure is not automatically a confirmed vulnerability. Investigate whether the failure comes from the application, the test environment, an incorrect expectation, or an unavailable dependency.

## 7. Phase Five: Validate findings

Before reporting a finding:

1. Reproduce it safely, where feasible.
2. Trace the relevant implementation.
3. Confirm the actual versus expected behavior.
4. Establish the conditions required to trigger it.
5. Assess exploitability, business impact, and affected users.
6. Check for existing controls that might mitigate it.
7. Remove secrets and personal information from evidence.
8. Avoid claiming a vulnerability is confirmed when only a theoretical risk has been identified.

If reproduction is unsafe or unavailable, report the issue as an unverified risk with the reason verification was not possible.

## 8. Severity classification

Use these severity levels:

- **Critical:** A readily exploitable or demonstrated failure with catastrophic consequences, such as broad unauthorized control, systemic financial compromise, or severe cross-tenant exposure.
- **High:** A substantial security, financial, privacy, or data-integrity impact with a credible exploitation path.
- **Medium:** A meaningful but bounded defect, requiring particular conditions or producing limited impact.
- **Low:** A minor defect with limited impact, a narrow edge case, or a weakness with effective compensating controls.

Assess severity using impact, exploitability, privileges required, scope, and existing mitigations. Do not assign severity based solely on the affected component or the existence of an error message.

Separate severity from confidence:
- **Confirmed:** Reproduced or established directly through conclusive evidence.
- **Likely:** Strong implementation evidence, but incomplete reproduction.
- **Potential:** A plausible risk requiring further validation.

## 9. Required findings report

### Executive summary

Include:
- Overall assessment and scope.
- Number of tests executed, passed, failed, blocked, and inconclusive.
- Findings grouped by severity.
- Most significant business and security risks.
- Important coverage gaps and environmental limitations.

### Individual finding template

For every finding, provide:

**ID:** A unique identifier.

**Title:** A specific, concise description of the defect.

**Severity:** Critical / High / Medium / Low.

**Confidence:** Confirmed / Likely / Potential.

**Affected component:** File path, function or method, and exact line range.

**Technical evidence:** The relevant implementation behavior, observed output, and supporting logs or test results. Include only the minimum necessary code excerpt.

**Preconditions:** Required role, account state, input, configuration, or timing.

**Reproduction steps:** Numbered, repeatable steps in the authorized test environment.

**Expected behavior:** The result supported by verified business rules or requirements.

**Actual behavior:** What the test demonstrated.

**Impact:** Concrete consequences, especially financial loss, unauthorized access, data corruption, privacy exposure, or operational interruption.

**Root cause:** The underlying implementation or design weakness, where established.

**Recommended fix:** A specific corrective approach, including relevant validation, authorization, transaction, idempotency, or data-integrity controls.

**Regression tests:** Tests that should prevent recurrence.

**Limitations:** Any uncertainty, missing evidence, or conditions not tested.

Do not report hypothetical impact as a demonstrated outcome.

## 10. Additional deliverables

When supported by the repository and available environment, produce:

1. A business-logic and risk inventory.
2. A test coverage matrix mapped to actual code paths.
3. A reproducible test-results log.
4. A prioritized findings report.
5. A remediation roadmap ordered by business impact.
6. A regression-test checklist.

Keep generated reports and test artifacts separate from application source code.

Do not create or change application code merely to make the test suite pass.

## 11. Final prioritization

Rank remediation actions using:

1. Confirmed financial loss or unauthorized financial operations.
2. Cross-tenant access, privilege escalation, and sensitive data exposure.
3. Data corruption and broken transaction integrity.
4. Authentication, authorization, and access-control failures.
5. Business-rule violations affecting billing, subscriptions, or critical workflows.
6. Availability, reliability, reporting, and lower-impact defects.

For each priority, state the evidence, business rationale, proposed owner or component where identifiable, and the regression tests required.

## 12. Completion criteria

The assessment is complete only when:

- The scope and environment are documented.
- Important business rules are mapped to actual implementation.
- Realistic scenarios have been designed and their execution status recorded.
- Findings are evidence-based and distinguish confirmed defects from potential risks.
- Safety restrictions and coverage gaps are disclosed.
- Remediation priorities are actionable.
- No unauthorized application-code changes or production-data mutations were performed.

**Final rule:** Test the real system against realistic adversarial behavior, preserve the existing application, and report what the evidence establishes—not what the tester assumes.
