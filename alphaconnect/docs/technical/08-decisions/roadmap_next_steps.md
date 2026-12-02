# AlphaConnect Implementation Roadmap

**Codebase review:** 2026-11-16
**Purpose:** Canonical list of verified completed milestones, unfinished work, partial implementations, test suite audit findings, and prioritized follow-up features.

## Operating Boundaries

- Keep subscriber, tenant, billing, and service state in AlphaConnect.
- Keep authentication and authorization synchronization in the Laravel observer/job/service flow. Do not use cross-database triggers as the primary synchronization mechanism.
- Treat FreeRADIUS `radacct` as accounting/history data and RouterOS Native API as the source for immediate live session state and disconnects. `acctuniqueid` and RouterOS `.id` are different identifiers and must not be substituted for each other.
- Keep all subscriber, site, router, and RADIUS identity lookups tenant-scoped. Do not infer online state solely from an active billing or access-record status.

## ELARA AI Monthly Quota and Message Retention (2026-11-16)

**Status:** Implemented; application and test databases verified with the required migration applied.

### Behavior

- Both `POST /api/ai/chat` and `POST /api/ai/chat/stream` enforce a configurable monthly allowance before storing a user message or calling the model.
- The default is 20 user messages per authenticated user per calendar month (`AI_MONTHLY_MESSAGE_LIMIT`, configured as `ai.monthly_message_limit`). Assistant replies do not consume quota.
- Usage is tracked by `(user_id, month_key)` in `ai_monthly_usage`. The unique key and transaction/row lock protect the counter from ordinary concurrent chat requests.
- When a user's monthly limit is reached, the endpoint responds with HTTP 429 and includes the limit and reset timestamp. A rejected message is not inserted.
- On first use of a month, existing user messages for that calendar month are counted into the quota row so deploying the feature does not grant users an extra allowance.
- `ai:prune-messages` deletes `ai_messages` older than the configured retention (`AI_MESSAGE_RETENTION_DAYS`, default 90 days), in batches of 500. It supports `--dry-run` and `--days=<n>`; the command runs daily at 03:15 through Laravel Scheduler.
- Pruning deletes message rows only. Conversation metadata and `ai_monthly_usage` rows remain.

### Code and Schema

- [AIController.php](../../../app/Http/Controllers/AIController.php) applies the quota to normal and streamed chat.
- [AiMessageQuotaService.php](../../../app/Services/AI/AiMessageQuotaService.php) reserves a message slot and persists the user message transactionally.
- [PruneAiMessages.php](../../../app/Console/Commands/PruneAiMessages.php) implements retention cleanup and dry-run reporting.
- [2026_11_15_000001_create_ai_monthly_usage_table.php](../../../database/migrations/2026_11_15_000001_create_ai_monthly_usage_table.php) creates the usage table and adds the `ai_messages.created_at` retention index.
- [ai.php](../../../config/ai.php) maps environment settings to quota and retention defaults.
- [console.php](../../../routes/console.php) schedules daily message cleanup.
- [AiAssistantTest.php](../../../tests/Feature/AiAssistantTest.php) covers both chat paths, existing-message counting, quota rejection, and message cleanup.

### Migration and Deployment Verification

- Checked `php artisan migrate:status`: `2026_11_15_000001_create_ai_monthly_usage_table` is recorded as `Ran`.
- Checked MariaDB `alphaconnect`: `ai_monthly_usage`, `ai_messages.created_at` index, and migration-ledger row are present.
- Checked `alphaconnect_testing`: the usage table and migration-ledger row are present.
- For a deployment where this migration is pending, apply the normal release migration once using `php artisan migrate --force`; do not run migrations from an AI request.
- The scheduler must be invoked by the host environment for automatic retention cleanup. On Windows/XAMPP, schedule `php artisan schedule:run` using Task Scheduler at the required cadence.

### Remaining Limits

- Quota is per user, not shared across a tenant, and is based on accepted user-message records rather than tokens, provider cost, or successful response completion. A provider failure after the user message is stored still consumes that message slot.
- There is no tenant-level quota configuration or admin quota UI in this change.
- Deleting old messages does not delete conversation rows or rebuild monthly usage. Review conversation metadata retention separately if policy requires full conversation deletion.
- Tests establish application behavior, not provider availability, model accuracy, or successful delivery of any external response.

## Tenant Owner Registration and Automatic Onboarding (2026-11-16)

**Status:** Implemented baseline; follow-up remains for registration-theme alignment and wider tenant-isolation audit.

### Durable Provisioning Recovery (2026-11-20)

**Status:** Implemented. Schema migration must be applied through deployment before application code is released.

- Identity creation now commits the owner, trial tenant, active owner membership, and `tenant_onboardings` row before running the tenant-scoped workspace, SMS, and license stages.
- Stage progress and sanitized failures persist independently. Owners can retry through a throttled, authenticated/verified route; the route resolves the selected active tenant from membership and requires the owner role.
- Concurrent retry is serialized; stale `provisioning` state can be resumed after 10 minutes, with a five-attempt ceiling. Existing starter initializers and the stable SMS ledger reference preserve idempotency.
- Dashboard shows persisted progress or failure in both regular and expired-license views. Welcome SMS is attempted only once after provisioning readiness and has a separate warning state.
- Focused verification: registration success, failure persistence, sanitized error, retry, owner-only authorization, no duplicate SMS credit, and dashboard visibility are covered by `RegistrationTest.php`.

### Next Onboarding Priorities

1. High: Explicit multi-tenant selection and validated tenant switching; never infer a user's active tenant from arbitrary membership ordering.
2. High: Signup abuse monitoring and operator suspension/approval controls while preserving current open signup and throttling policy.
3. High: Product decision on verification gates and whether trial begins at registration or verification. Current behavior remains trial-at-registration with frictionless dashboard/setup access.
4. Medium: Canonical Kenyan phone normalization; lifecycle audit events with actor, tenant, stage, timestamp, and correlation ID; operator repair visibility and a provider-aware welcome SMS retry policy.
5. Medium: Optional domain ownership verification for sensitive integrations only; keep it separate from basic trial signup.

See [Tenant Registration and Provisioning Plan](tenant-registration-provisioning-plan.md) for lifecycle details, retry constraints, and remaining gaps.

### Files Added

- [RegisterTenantRequest.php](../../../app/Http/Requests/Auth/RegisterTenantRequest.php): validates and normalizes business and owner details.
- [TenantRegistrationService.php](../../../app/Services/Tenants/TenantRegistrationService.php): creates the user, tenant, owner membership, starter records, SMS welcome credit, and trial license in the primary database transaction.

### Files Modified

- [RegisteredUserController.php](../../../app/Http/Controllers/Auth/RegisteredUserController.php): delegates signup to the registration service, emits registration only after service transaction success, logs in the new owner, and selects the new tenant in session.
- [User.php](../../../app/Models/User.php): resolves tenant only through an active eligible membership and explicit selected tenant; no first-tenant fallback.
- [RequireActiveLicense.php](../../../app/Http/Middleware/RequireActiveLicense.php): denies unresolved or unavailable tenant context rather than selecting the first tenant.
- [BillingController.php](../../../app/Modules/Billing/Controllers/BillingController.php): scopes the dashboard and license lookup to the authenticated user's resolved tenant; no implicit tenant creation.
- [auth.php](../../../routes/auth.php): keeps `/register`, adds `/onboarding/register`, sends both to the same tenant registration flow, and throttles both POST routes.
- [Register.vue](../../../resources/js/Pages/Auth/Register.vue): collects ISP/business name and owner name/email/phone/password; submits to the route that rendered the page.
- [RegistrationTest.php](../../../tests/Feature/Auth/RegistrationTest.php): covers the flow, route alias, invalid input, tenant setup, and unassigned-user denial.
- [PlatformLicensingAndBillingTest.php](../../../tests/Feature/PlatformLicensingAndBillingTest.php): creates an explicit owner membership and isolates license/billing state per test.

### Onboarding Steps

1. The owner opens `/onboarding/register` or the compatible `/register` route and enters ISP/business name, owner name, email, contact phone, and password.
2. Laravel validates the payload, normalizes the email and text fields, enforces unique owner email, and applies the configured password rules. Neither URL has a user-only registration path.
3. In a transaction on the main application database, the service creates the owner account, a trial tenant with a generated UUID and collision-checked slug, and an active `owner` membership. Generated slug insert attempts use nested transactions/savepoints so a unique collision can be retried on PostgreSQL as well as MySQL-family databases.
4. The service initializes a tenant-specific preview theme/site (no router), SMS settings and wallet, exactly one auditable 10-unit welcome credit, and the existing 14-day tenant license. These operations receive the new tenant ID explicitly; no global demo seeder, subscriber/customer/payment seed data, RADIUS write, or API key is involved.
5. If any primary-database step fails, the transaction rolls back. After it returns successfully, Laravel dispatches the registration event, authenticates the owner, regenerates the session, and stores the new tenant ID as the active tenant.
6. The owner is redirected to the dashboard. Tenant resolution, the license middleware, and dashboard queries use the selected active membership; an unassigned user or invalid selection is denied instead of inheriting the first tenant.
7. Router and live portal configuration remain owner setup tasks. The preview site is inactive and marked `preview` until real network configuration is supplied.

### Follow-Up: Theme-Aware Registration

**Status:** Not implemented.

The current form uses the existing guest layout and shared controls, but has not been explicitly reviewed against the product's current brand/theme configuration. Bring registration into the same visual system as the public welcome/login experience without coupling tenant-specific portal themes to unauthenticated signup.

- Review the shared guest/auth layout, Welcome page colors, typography, spacing, logo, and responsive behavior.
- Reuse shared theme tokens/components where available; avoid loading any tenant-selected captive-portal theme before the registrant has a tenant.
- Make the two registration URLs render the same form state and preserve the route alias behavior.
- Verify validation, processing/disabled, and mobile layouts in the frontend build and browser.

### Verification

- Focused command: `php artisan test tests/Feature/Auth/RegistrationTest.php tests/Feature/TenantStarterWorkspaceSeederTest.php tests/Feature/PlatformLicensingAndBillingTest.php`
- Last recorded result: 17 tests passed, 101 assertions.
- Pint passed for changed PHP files; Vite production build and VS Code diagnostics passed during implementation.
- Independent review identified two issues (licensing test isolation and PostgreSQL collision retries); both were addressed and the focused suites passed again. The review's original verdict was `BLOCK`; no second reviewer verdict was requested or claimed.

### Remaining Risk

- First-tenant fallbacks exist in other tenant-facing controllers outside the registration, license middleware, and dashboard path. Public onboarding should not be treated as proof of application-wide tenant isolation; continue the separate tenant-isolation audit before broad production exposure.
- Trial starts at registration commit, so verification delay consumes trial time. Revisit only if product policy changes.

---

## External Systems Integration / Developer API Module Audit (2026-11-14)

**Scope:** Architectural audit for secure external-system integration via REST APIs, tenant API keys, outbound webhooks, writes, rate limiting, pagination, sync, and developer support.

**Decision:** The current codebase has partial foundations for external connectivity but is not yet production-ready for a generalized developer API or multi-tenant external integration platform.

### A. Executive Readiness Assessment

| Capability | Status | Evidence |
|---|---|---|
| REST API readiness | PARTIALLY READY | Basic API routes exist in [routes/api.php](../../../routes/api.php), but they are not a fully versioned `/api/v1` external integration layer. |
| API authentication and key management | PARTIALLY READY | A custom tenant key pattern exists in [TenantApiKey.php](../../../app/Models/TenantApiKey.php) and [AuthenticateOutreachRequest.php](../../../app/Http/Middleware/AuthenticateOutreachRequest.php), but it lacks hashing, scopes, expiry, and rate limiting. |
| Webhook readiness | PARTIALLY READY | Queue-based DLR processing exists in [ProcessSmsDlrJob.php](../../../app/Jobs/ProcessSmsDlrJob.php), but there is no generic tenant webhook framework. |
| Multi-tenant security | PARTIALLY READY | Tenant scoping is common in controllers such as [SupportTicketController.php](../../../app/Modules/Support/Controllers/SupportTicketController.php) and [PackageController.php](../../../app/Modules/Network/Controllers/PackageController.php), but there is no centralized external API authorization layer. |
| External write operations | NOT READY | There are some wallet-write paths in [SmsApiController.php](../../../app/Modules/Outreach/Controllers/SmsApiController.php), but no general policy-driven write API around billing and subscriber changes. |
| API documentation | NOT READY | No OpenAPI or developer portal documentation exists in the application source. |
| Developer portal readiness | NOT READY | No integrations/settings section exists to manage keys, scopes, webhook registration, or docs. |

### B. Feature Gap Analysis

| Feature | Current implementation | Readiness | Missing components | Recommended action |
|---|---|---|---|---|
| Versioned REST API | Existing routes are under [routes/api.php](../../../routes/api.php) and are app-specific | PARTIALLY READY | `/api/v1` namespace, response envelope, standard error contract | Introduce a public `/api/v1` resource layer before broad integrations |
| Sanctum user tokens | `HasApiTokens` is present in [User.php](../../../app/Models/User.php) and `auth:sanctum` is used in [routes/api.php](../../../routes/api.php) | PARTIALLY READY | Explicit scopes, revocation lifecycle, policy enforcement | Keep Sanctum for internal app users; add separate developer API auth for external clients |
| Tenant API keys | [TenantApiKey.php](../../../app/Models/TenantApiKey.php) and [2026_11_07_000001_create_tenant_api_keys_table.php](../../../database/migrations/2026_11_07_000001_create_tenant_api_keys_table.php) exist | PARTIALLY READY | Hashing, prefixes, expiry, permission scopes, rate limits, key rotation | Extend the model to include `key_hash`, `scopes`, `expires_at`, `revoked_at`, `last_used_at`, `rate_limit` |
| Key scopes and permissions | None found | NOT READY | Read-only vs read-write policy matrix | Add explicit permission model and policy checks |
| Webhook registration | No generic tenant webhook registry found | NOT READY | `webhook_endpoints`, `webhook_events`, `webhook_deliveries` | Build a tenant-owned webhook registry with retries and status tracking |
| HMAC verification | No request signing or secret validation found | NOT READY | Secret generation, timestamp validation, HMAC-SHA256, replay protection | Verify signatures before processing any external callback |
| Rate limiting | No API throttling layer in the app API routes | NOT READY | Per-key and per-tenant throttling | Add Laravel throttle plus custom per-key quotas |
| Incremental sync | Some filters exist in controllers, but not an API-wide standard | PARTIALLY READY | `updated_since`, cursor pagination, sync tokens | Add a dedicated sync contract around `updated_since` and pagination |
| External write operations | Wallet credit flow exists in [SmsApiController.php](../../../app/Modules/Outreach/Controllers/SmsApiController.php) | NOT READY | Policy-controlled financial writes, idempotency keys, audit trail | Require verified provider confirmation and explicit permissions before writes |
| API documentation | No developer docs or OpenAPI contract found | NOT READY | Endpoint catalog, code samples, auth guide | Add a developer portal and API docs page |

### C. Architecture Recommendations

1. API authentication
   - Keep Laravel Sanctum for internal users and UI sessions.
   - Add a separate external developer token system built on the current tenant-key concept in [TenantApiKey.php](../../../app/Models/TenantApiKey.php).
   - Resolve tenant identity from the authenticated token, never from a client-supplied `tenant_id` value.

2. API key and scope management
   - Store only a keyed hash, never the raw key.
   - Keep identifiable prefixes such as `apk_live_` for key selection.
   - Track `tenant_id`, `name`, `scopes`, `expires_at`, `revoked_at`, `last_used_at`, `rate_limit`, and `status`.
   - Allow multiple keys per tenant with different permissions.

3. REST API versioning
   - Standardize a public contract under `/api/v1` with endpoints such as `/api/v1/me`, `/api/v1/customers`, `/api/v1/packages`, `/api/v1/payments`, `/api/v1/tickets`, and `/api/v1/stock`.
   - Reuse existing business services rather than duplicating logic.

4. Tenant isolation
   - Enforce `tenant_id` at the middleware and policy layer.
   - Reject the request if the tenant cannot be resolved from the authenticated token.
   - Never fall back to the “first tenant” for public API requests.

5. Webhook dispatching
   - Use Laravel events and queued listeners for customer, payment, ticket, and network events.
   - Maintain per-tenant registration of webhook URLs and retry policy.
   - Record delivery status, attempts, and failure reasons.

6. Webhook signing and delivery security
   - Use HMAC-SHA256 with a tenant-specific secret.
   - Include timestamp and nonce checks.
   - Reject stale or replayed events.
   - Log delivery history and allow manual retry.

7. Rate limiting
   - Add per-key throttling and per-tenant quotas for high-risk routes.
   - Keep write actions more tightly gated than read-only endpoints.

8. Idempotency and financial integrity
   - Require a database-backed idempotency key for any payment or renewal write.
   - Validate provider callbacks before writing ledger or subscription state.
   - Reuse the validation model already used in [PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php) rather than creating parallel financial logic.

9. API monitoring and audit logs
   - Add `api_requests`, `api_key_usage`, and `webhook_deliveries` tables to support diagnostics and incident response.
   - Preserve all relevant metadata such as method, route, status code, tenant, API key ID, and IP.

10. Developer documentation
   - Build a developer portal with base URL, auth guide, sample cURL, PHP, and JavaScript examples, and webhook docs.
   - Do not create a separate UI library dependency unless the project truly requires it.

### D. Database Gap Analysis

The existing API-key migration in [2026_11_07_000001_create_tenant_api_keys_table.php](../../../database/migrations/2026_11_07_000001_create_tenant_api_keys_table.php) only covers a minimal internal-token model. This is useful but not sufficient for a general external integration layer.

Recommended new database structures:

- `api_keys`
  - `id`, `tenant_id`, `name`, `prefix`, `key_hash`, `status`, `scopes`, `expires_at`, `revoked_at`, `last_used_at`, `rate_limit_per_minute`, `created_at`, `updated_at`
  - Indexes: tenant, prefix, status, expiry

- `api_requests`
  - `id`, `tenant_id`, `api_key_id`, `method`, `path`, `route_name`, `status_code`, `response_time_ms`, `ip_address`, `request_hash`, `response_hash`, `created_at`

- `webhook_endpoints`
  - `id`, `tenant_id`, `name`, `url`, `secret`, `status`, `events`, `retry_policy`, `created_at`, `updated_at`

- `webhook_events`
  - `id`, `tenant_id`, `event_name`, `external_event_id`, `payload_hash`, `status`, `created_at`

- `webhook_deliveries`
  - `id`, `webhook_endpoint_id`, `webhook_event_id`, `attempt_count`, `status`, `response_code`, `response_body`, `next_attempt_at`, `last_attempt_at`, `created_at`

- `api_idempotency_keys`
  - `id`, `tenant_id`, `resource_type`, `external_id`, `request_hash`, `status`, `created_at`, `expires_at`

### E. Security Risk Assessment

| Severity | Risk | Affected files | Technical evidence | Impact | Recommended remediation |
|---|---|---|---|---|---|
| Critical | Plaintext API key storage | [TenantApiKey.php](../../../app/Models/TenantApiKey.php), [2026_11_07_000001_create_tenant_api_keys_table.php](../../../database/migrations/2026_11_07_000001_create_tenant_api_keys_table.php), [SmsApiController.php](../../../app/Modules/Outreach/Controllers/SmsApiController.php) | The model stores `api_key` directly and compares against the raw input | Compromised DB exposes active tenant API access immediately | Store only a hash; keep prefix visible for identification only |
| Critical | Unauthenticated public callback endpoints | [routes/api.php](../../../routes/api.php), [CallbackController.php](../../../app/Http/Controllers/Payment/CallbackController.php), [SmsApiController.php](../../../app/Modules/Outreach/Controllers/SmsApiController.php) | Public POST callback routes accept payloads without signature or secret checks | Attackers can forge provider events and manipulate financial or operational state | Require authenticated provider secrets, HMAC verification, and IP allowlists |
| High | Missing HMAC verification for webhooks | [CallbackController.php](../../../app/Http/Controllers/Payment/CallbackController.php), [SmsTopupService.php](../../../app/Modules/Outreach/Services/SmsTopupService.php) | Callback payloads are accepted when the structural shape is valid | Replay and spoofing of payment or SMS events | Validate signatures and reject stale or duplicated event IDs |
| High | Weak external tenant isolation | [AuthenticateOutreachRequest.php](../../../app/Http/Middleware/AuthenticateOutreachRequest.php), [User.php](../../../app/Models/User.php), [PackageController.php](../../../app/Modules/Network/Controllers/PackageController.php) | The request resolves a tenant from a token or session but does not provide a single centralized API policy layer | Cross-tenant exposure or accidental data bleed | Enforce a single tenant resource policy for all external API access |
| High | External financial writes without strict authorization | [SmsApiController.php](../../../app/Modules/Outreach/Controllers/SmsApiController.php), [SmsTopupService.php](../../../app/Modules/Outreach/Services/SmsTopupService.php) | Wallet credit and top-up flows are callable through API endpoints | A compromised key can award units or trigger funds-related behavior | Require privileged operator access and idempotent verification before financial writes |
| Medium | No centralized API audit trail | [routes/api.php](../../../routes/api.php) | No request log or audit table is present | Hard to investigate abuse or trace integration issues | Add request logging and delivery history tables |

> Confirmed issues are the plaintext API key handling, unauthenticated public callback acceptance, and missing request signing. Everything else should be treated as an architectural risk until the corresponding API layer is implemented and validated.

### F. Implementation Roadmap

#### Phase 1 — API foundations and authentication
- Required modifications: create a dedicated external API route group and auth middleware.
- New components: `AuthenticateExternalApiRequest`, `ApiKeyPolicy`, `ApiKeyService`.
- Dependencies: hashed key storage, tenant resolution, route versioning.
- Prerequisites: secure key migration and tenant guard enforcement.
- Testing requirements: valid/invalid token, revoked key, expired key, cross-tenant rejection.
- Potential breaking changes: none if the new API stays under `/api/v1` and leaves legacy routes untouched.

#### Phase 2 — Read-only REST endpoints
- Required modifications: build `/api/v1/me`, `/api/v1/customers`, `/api/v1/packages`, `/api/v1/payments`, `/api/v1/tickets`, `/api/v1/stock`.
- New components: API resource controllers, query filters, pagination helpers.
- Dependencies: tenant policy layer, business-service reuse.
- Prerequisites: Phase 1 auth middleware complete.
- Testing requirements: tenant isolation, pagination, filters, updated-since sync.
- Potential breaking changes: none if routes are additive.

#### Phase 3 — Outbound webhooks
- Required modifications: add tenant-owned webhook registration and event dispatch.
- New components: `webhook_endpoints`, `webhook_events`, `webhook_deliveries`, outbound delivery jobs.
- Dependencies: Laravel event dispatch, queue worker, HMAC signing.
- Prerequisites: API authentication and event catalog defined.
- Testing requirements: signature validation, replay rejection, exponential backoff, delivery logging.
- Potential breaking changes: none for existing app logic.

#### Phase 4 — Controlled write operations
- Required modifications: limit external write routes to a small approved list only.
- New components: permission matrix, idempotency tables, write guards.
- Dependencies: verified callback or explicit operator approval, resource policy layer.
- Prerequisites: financial validation in place.
- Testing requirements: duplicate-payment prevention, billing integrity, renewal guard rails.
- Potential breaking changes: broad write endpoints must remain disabled until validation is proven.

#### Phase 5 — Developer portal and documentation
- Required modifications: add settings page for integrations, keys, and webhooks.
- New components: API docs, example snippets, status panels, log viewer.
- Dependencies: settings UI and authorization.
- Prerequisites: key and webhook tables complete.
- Testing requirements: UI permission checks, example generation, key rotation flow.
- Potential breaking changes: new UI only.

#### Phase 6 — Security testing, integration testing, and production readiness
- Required modifications: full API security review and production-hardening pass.
- New components: synthetic adversarial tests, replay simulation, rate-limit tests.
- Dependencies: queue workers, integration environment, live provider sandboxes.
- Prerequisites: all earlier phases complete.
- Testing requirements: cross-tenant tests, duplicate event tests, callback signature tests, concurrency tests.
- Potential breaking changes: none once the integration layer is stable and production-gated.

### G. Final Verdict

1. Can the current ALPHACONNECT architecture support this integration model?
   - Not yet, not as a secure production-ready external integration platform.

2. What capabilities can be exposed immediately with minimal modification?
   - A narrow, tenant-scoped outreach API is already feasible, especially around SMS wallet and message APIs in [SmsApiController.php](../../../app/Modules/Outreach/Controllers/SmsApiController.php).
   - This should not be treated as a general developer API until the security model is hardened.

3. What existing components should be refactored first?
   - [AuthenticateOutreachRequest.php](../../../app/Http/Middleware/AuthenticateOutreachRequest.php)
   - [TenantApiKey.php](../../../app/Models/TenantApiKey.php)
   - [routes/api.php](../../../routes/api.php)
   - [User.php](../../../app/Models/User.php)
   - [PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php)

4. What new database structures are necessary?
   - `api_keys`, `api_requests`, `webhook_endpoints`, `webhook_events`, `webhook_deliveries`, `api_idempotency_keys`

5. What are the biggest security and financial integrity risks?
   - Plaintext key storage
   - Unauthenticated callback acceptance
   - Missing webhook signing and replay protection
   - Cross-tenant leakage or unsafe fallback defaults
   - Unverified financial writes and wallet credits

6. What is the recommended minimum viable API?
   - `GET /api/v1/me`
   - `GET /api/v1/customers`
   - `GET /api/v1/packages`
   - `GET /api/v1/payments`
   - `GET /api/v1/tickets`
   - `POST /api/v1/tickets`
   - `POST /api/v1/payments` only for verified, idempotent payment recording
   - No broad subscriber management or renewal writes until validation is in place

7. What should be deferred until later?
   - Broad outbound webhook fanout to many external systems
   - Full developer portal and advanced API analytics
   - Deep external CRM and ERP sync features
   - Large-scale inventory synchronization and automation integrations

---

## Completed Milestones (Verified & Tested)

### 1. Complete PPPoE live-session termination
**Status: Complete (Verified 2026-10-25).** `ActiveSessionsController::terminatePPPoE()` resolves the tenant-authorized `RadiusIdentity` to its `PPPoEService` and assigned router, queries RouterOS `/ppp/active` sessions with transparent exception bubbling, validates router endpoint/NAS IP consistency, and correlates client IP and normalized MAC attributes before calling `PPPoERouterSessionService::disconnect()` with the verified RouterOS internal `.id`. Fails closed if 0 or ambiguous live sessions match. Eliminates synthetic `radacct.acctstoptime` SQL updates, allowing RouterOS and FreeRADIUS to record accounting stops naturally. Verified via 10 automated feature tests in `PppoeLiveSessionTerminationTest.php` (all 10 passing). Legacy `PPPoEController::terminateSession()` and `ActiveSessionsTable.vue` are unified under this flow.

**Code anchors:** [ActiveSessionsController.php](../../../app/Http/Controllers/ActiveSessionsController.php), [PPPoEController.php](../../../app/Http/Controllers/PPPoEController.php), [PPPoERouterSessionService.php](../../../app/Services/PPPoE/PPPoERouterSessionService.php), [PppoeLiveSessionTerminationTest.php](../../../tests/Feature/PppoeLiveSessionTerminationTest.php).

### 2. Unified session visibility accurately representing live state
**Status: Complete (Verified 2026-10-25).** `ActiveSessionsController::apiIndex()` fetches PPPoE, Hotspot, voucher, and M-Pesa access entitlements unconditionally. Cross-matches each `HotspotAccess` entitlement by username, voucher code, and MSISDN (with normalized Kenyan phone prefix variants `254...` and `07...`) against live RouterOS Hotspot sessions via an indexed lookup, decorating matched records with live telemetry and `is_live = true`. Unmatched vouchers and M-Pesa access entitlements are explicitly marked `is_live = false`, `connection_status = not_connected`, `session_source = entitlement`, and traffic byte fields emit `null` (never false-zero). The default filter tab is `live`, which returns only records with `is_live = true`, excluding offline entitlements from the live session list and live KPI total.

Emits 9 structured KPI counts (`live_total`, `pppoe_count`, `hotspot_count`, `voucher_count`, etc.) with deduplication. UI updated in `ActiveSessions/Index.vue`, `CustomerTable.vue`, and `SubscriberProfile.vue` with M-Pesa and Voucher badges and pulse dots. Verified via 5 automated feature tests in `ActiveSessionsVisibilityTest.php` (all 5 passing).

**Code anchors:** [ActiveSessionsController.php](../../../app/Http/Controllers/ActiveSessionsController.php), [Index.vue](../../../resources/js/Pages/ActiveSessions/Index.vue), [CustomerTable.vue](../../../resources/js/Components/CustomerTable.vue), [SubscriberProfile.vue](../../../resources/js/Components/Subscriber/SubscriberProfile.vue), [ActiveSessionsVisibilityTest.php](../../../tests/Feature/ActiveSessionsVisibilityTest.php), [ActiveSessionsDemoSeeder.php](../../../database/seeders/ActiveSessionsDemoSeeder.php).

### 3. Automate HotSpot access expiry and RADIUS revocation
**Status: Complete (Verified 2026-10-25).** Implemented automated HotSpot access expiration and FreeRADIUS AAA credential revocation via `AccessExpiryService` and the upgraded `hotspot:reconcile` Artisan command (scheduled every minute in `routes/console.php`). Scans active entitlements where `expires_at <= now()` and expired records with pending revocations, atomically transitions `status = 'expired'`, and invokes `HotspotRadiusSyncService::deactivateAccess()` to purge `radcheck`, `radreply`, and `radusergroup` rows on database connection `radius`.

Revocation failures (such as temporary FreeRADIUS connection timeouts) are tracked in `HotspotAccess.meta->radius_revocation_pending` and `meta->revocation_error`, allowing subsequent reconciliation runs to automatically retry credential deactivation without losing terminal business status. The command includes non-blocking, best-effort live session eviction via RouterOS API (`/ip/hotspot/active/remove`), safe dry-run simulation (`--dry-run`), record limit control (`--limit=500`), and tenant isolation (`--tenant=`). Verified via 7 automated feature tests in `HotspotAccessExpiryTest.php` (all 7 passing).

**Code anchors:** [ReconcileHotspotAccess.php](../../../app/Console/Commands/ReconcileHotspotAccess.php), [AccessExpiryService.php](../../../app/Services/Hotspot/AccessExpiryService.php), [HotspotRadiusSyncService.php](../../../app/Services/Radius/HotspotRadiusSyncService.php), [console.php](../../../routes/console.php), [HotspotAccessExpiryTest.php](../../../tests/Feature/HotspotAccessExpiryTest.php).

### 4. Stable Hotspot customer username & dual-key reconnection
**Status: Complete (Verified 2026-10-25).** Replaced ephemeral, rotating FreeRADIUS usernames (`hs_{tenant}_{accessId}`) with stable, human-memorable customer handles anchored to subscriber identity:
- **Schema & Generation:** Added tenant-scoped `username VARCHAR(50)` on `customers` (`UNIQUE (tenant_id, username)`). Automatically generates clean memorable identifiers on customer onboarding (e.g., `alice_5678`, `user_1234`).
- **FreeRADIUS Synchronization:** `HotspotRadiusSyncService` now deterministically binds FreeRADIUS AAA rows (`radcheck`, `radreply`, `radusergroup`) to the customer's stable username (`username` -> `account_number` -> phone fallback) across all renewals and top-ups. This resolves RouterOS MAC-cookie authentication mismatches and prevents `radacct` session fragmentation.
- **Dual/Triple-Key Quick Reconnect:** `QuickConnectController::connect()` accepts Phone (`07...` or `254...`), Username (`alice_5678`), or Account ID (`HST-1001`), identifies active entitlements, and triggers router login handoff.
- **Front-End & Simulator Alignment:** `dynamic.blade.php`, `RealPaymentTest.vue`, and portal preview updated with stable identity chips, single unified multi-key input, and autoconnect cookie persistence.
- **Verification:** Verified via 4 automated feature tests (20 assertions) in `StableHotspotIdentityTest.php` covering username generation, phone/username dual-key quick connect, stable credential re-use across multiple purchases, and cross-tenant isolation.

**Code anchors:** [Customer.php](../../../app/Models/Customer.php), [HotspotRadiusSyncService.php](../../../app/Services/Radius/HotspotRadiusSyncService.php), [QuickConnectController.php](../../../app/Http/Controllers/Hotspot/QuickConnectController.php), [dynamic.blade.php](../../../resources/views/hotspot/portal/dynamic.blade.php), [RealPaymentTest.vue](../../../resources/js/Pages/Hotspot/RealPaymentTest.vue), [StableHotspotIdentityTest.php](../../../tests/Feature/StableHotspotIdentityTest.php).

### 5. Automated Hotspot session expiry SMS notification
**Status: Implemented; production schema and components validated (2026-10-26).** Implemented automated, non-blocking customer SMS dispatch upon HotSpot package expiration:
- **Idempotency Guard:** Added `sms_expiry_notified_at` and `sms_expiry_sms_request_id` columns to `hotspot_accesses`. Both migrations were applied to the configured `alphaconnect` database and verified in its migration ledger.
- **Pipeline Integration:** Built `HotspotExpirySmsService` and wired directly into `AccessExpiryService::expireDueAccesses()`. Runs every minute inside `hotspot:reconcile` with zero new cron overhead.
- **Tenant Wallet & Provider Rules:** Validates and deducts SMS units from tenant `SmsWallet`, formats recipient MSISDN to international E.164 (`2547...`), and dispatches via configured `SmsSendService` / TalkSasa API. Any SMS failure is logged as a warning and never blocks the access expiry or RADIUS credential deactivation.
- **Verification:** Focused reconciler feature test passed with mocked SMS and mocked RADIUS. Production `hotspot:reconcile --dry-run --tenant=16` evaluated 8 overdue accesses without changes or messages. Real `HotspotRadiusSyncService::deactivateAccess()` separately removed disposable test rows from `radcheck`, `radreply`, and `radusergroup`. A live TalkSasa request was accepted, but its test failed while marker columns were absent; no live reconciler run has been performed since the migrations because it would message multiple overdue subscribers. Full live expiry workflow remains unverified.

**Code anchors:** [HotspotExpirySmsService.php](../../../app/Services/Hotspot/HotspotExpirySmsService.php), [AccessExpiryService.php](../../../app/Services/Hotspot/AccessExpiryService.php), [ReconcileHotspotAccess.php](../../../app/Console/Commands/ReconcileHotspotAccess.php), [HotspotExpirySmsTest.php](../../../tests/Feature/HotspotExpirySmsTest.php).

---

## P0: Correctness and Reconciliation (Remaining Work)

### 6. Replace subscriber-profile sample telemetry with verified data
**Status: Partial. Review decision: Modify Recommendation.**  
`CustomerRepository` supplies fixed sample payment, data-use, peak-hour, and session records, plus synthetic spend/MAC/last-seen defaults. The profile also derives online status from account/subscription state when live sessions are absent. PPPoE usage aggregation exists, but these values do not establish real customer telemetry.

- **Current Gaps Identified:**
  1. `CustomerRepository.php` still returns synthetic data usage / sample spend defaults when radacct or payment records are unlinked.
  2. `SubscriberProfileOverhaulTest::it_dispatches_an_sms_and_records_it` returned HTTP 422 because the test tenant had 0 SMS wallet units; test fixtures must seed `SmsWallet` credits or mock the wallet check.
- **Implementation Required:**
  1. Remove synthetic values from real subscriber profiles; retain fixtures strictly behind an explicit `APP_DEMO_MODE=true` toggle.
  2. Return explicit empty (`null` or `0`) and unavailable states. Derive online status strictly from live session evidence (`ActiveSessionsController` correlation).
  3. Populate usage from tenant-scoped FreeRADIUS `radacct` records (`SUM(acctinputoctets + acctoutputoctets)`) and spend from authoritative `payments` ledger rows.
- **Acceptance checks:** Tests prove profile metrics are calculated from persisted records, empty accounts show zero/empty states rather than demo values, missing RADIUS connectivity is not rendered as zero usage, tenant isolation holds, and the chart totals agree with repository aggregates.

**Code anchors:** [SubscriberProfile.vue](../../../resources/js/Components/Subscriber/SubscriberProfile.vue), [CustomerRepository.php](../../../app/Modules/Customers/Repositories/CustomerRepository.php), [PPPoESessionRepository.php](../../../app/Repositories/PPPoESessionRepository.php), [SubscriberProfileOverhaulTest.php](../../../tests/Feature/SubscriberProfileOverhaulTest.php).

### 7. Make PPPoE lifecycle transitions and churn classification consistent
**Status: Partial. Review decision: Modify Recommendation.**  
The daily `pppoe:lifecycle-tick`, D-5/D-3/D-1 and expiry-stage messages, lifecycle columns, customer scoping, dry-run, analytics at-risk fields, and 7/90-day tenant settings are implemented.

- **Additional live-path evidence (2026-10-26):** Ran the existing command scoped to one synthetic tenant-16 PPPoE customer with an expired subscription. TalkSasa accepted one grace-period SMS (HTTP 202); the subscription transitioned to `expired` and `lifecycle_sms_sent['grace']` was persisted. This validates that specific live path only; it does not close the transient-provider retry, Day-8 service suspension, churn-boundary, or zero-grace gaps below. Provider acceptance is not handset-delivery confirmation.

- **Current Gaps Identified:**
  1. **Transient Provider Failure Flag Pollution:** In `PppoeLifecycleTest > provider rejection does not mark lifecycle sms as sent`, when TalkSasa encounters a transient 5xx/timeout or pending state, `subscription.lifecycle_sms_sent['d_minus_5']` is prematurely set. The lifecycle event is marked sent even though provider acceptance was not established.
  2. **Decoupled Service Suspension:** Day-8 processing changes `Customer.status` but not the linked `NetworkService.status`. Because `NetworkService` is unchanged, `NetworkServiceObserver` never fires to queue the FreeRADIUS suspension job.
  3. **Churn Query Boundaries:** Churn/at-risk predicates can match any historical subscription rather than requiring the latest relevant uncancelled subscription.
  4. **Zero-Grace Semantics:** `pppoe_grace_days = 0` skips day-zero suspension.
- **Implementation Required:**
  1. Connect day-8 transitions to the existing tenant-scoped PPPoE service suspension flow so `NetworkServiceObserver` queues the RADIUS suspension job.
  2. Distinguish notification intent, outbox queue creation, provider acceptance (HTTP 200/202), and final DLR delivery. Only mark lifecycle state flags upon successful provider acceptance.
  3. Base churn calculations strictly on the latest relevant subscription and enforce inclusive 90-day boundaries.
- **Acceptance checks:** Feature tests cover a linked PPPoE `NetworkService` transition and suspend job, tenant isolation, queue/provision failure reporting, multiple subscriptions with an older expiry and newer renewal, exactly-at-90-day classification, zero-grace expiry, and transient provider failure followed by retry without falsely marking the event sent.

**Code anchors:** [PppoeLifecycleTick.php](../../../app/Console/Commands/PppoeLifecycleTick.php), [CustomerChurnService.php](../../../app/Services/Analytics/CustomerChurnService.php), [NetworkServiceObserver.php](../../../app/Observers/NetworkServiceObserver.php), [PPPoESubscriberRepository.php](../../../app/Repositories/PPPoESubscriberRepository.php), [SmsSendService.php](../../../app/Modules/Outreach/Services/SmsSendService.php), [PppoeLifecycleTest.php](../../../tests/Feature/PppoeLifecycleTest.php).

---

## P1: Operational Reliability (Remaining Work)

### 8. Add scheduled router health checks
**Status: Missing. Review decision: Implement.**  
Router inventory and `last_seen_at` exist in `routers` table, but no scheduled probe exists in `app/Console/Commands` or `routes/console.php` that actively contacts RouterOS to evaluate reachability, system health, and latency.

- **Implementation:**
  1. Create `RouterHealthCheckCommand` (`php artisan router:health-check`) scheduled every 5 minutes in `routes/console.php`.
  2. Use `RouterOsClientFactory` with bounded timeouts (3â€“5s per device) to execute `/system/resource/print` or `/ping`.
  3. Update `routers.last_seen_at`, `routers.cpu_load`, `routers.uptime`, and reachability status without allowing one unreachable router to hang the batch.
  4. Emit alert logs when a router transitions from online to offline.
- **Acceptance checks:** Mock tests cover success, authentication failure, network timeout, disabled router, stale status persistence, and batch continuation. Router credentials must never be leaked into logs or command output.

**Code anchors:** [Router.php](../../../app/Models/Router.php), [RouterOsClientFactory.php](../../../app/Services/RouterOs/RouterOsClientFactory.php), [console.php](../../../routes/console.php).

### 9. Finish missed M-Pesa STK callback reconciliation
**Status: Partial. Review decision: Implement.**  
STK Push and provider query `DarajaClient::queryStkPush()` exist. `ReconcileHotspotAccess::handle()` Section 3 documents a feature flag `ENABLE_STK_RECONCILE=true`, but its scheduled query loop is currently an unexecuted stub (`STK Query reconciliation (ENABLE_STK_RECONCILE) - not yet implemented`).

- **Implementation:**
  1. In `ReconcileHotspotAccess.php` (or a dedicated `hotspot:reconcile-stk` command), query `hotspot_accesses` and `trans_actions_ke` where status is `pending` or `submitted` with a `checkout_request_id` older than 3 minutes but newer than 60 minutes.
  2. Query Safaricom via `DarajaClient::queryStkPush($checkoutRequestId)`.
  3. If Daraja reports `ResultCode == 0` (Successful), route payload into `PaymentCallbackProcessor` for idempotent activation and receipt recording.
  4. If Daraja reports non-zero error or cancellation, mark transaction `failed`.
  5. Enforce exponential backoff and maximum retry attempts (e.g. 3 attempts) to avoid exceeding Daraja query rate limits.
- **Acceptance checks:** Fake-provider tests cover successful callback query, still-pending backoff, customer cancellation, timeout, duplicate callback idempotency, and access activation without duplicate billing records.

**Code anchors:** [ReconcileHotspotAccess.php](../../../app/Console/Commands/ReconcileHotspotAccess.php), [DarajaClient.php](../../../app/Services/Payments/DarajaClient.php), [PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php).

### 10. Connect remaining lifecycle events to operational SMS notifications
**Status: Partial (Hotspot expiry and selected PPPoE/subscriber-invoice paths exercised; other paths and production end-to-end gaps remain).**  
The SMS pipeline now prefers the latest active tenant `sms_api_keys` row with `provider='talksasa'` in `SmsSendService`, falling back to the global TalkSasa config only when no tenant key is present. A mocked precedence regression test passed. Live PPPoE grace and subscriber invoice-issued flows were each run once for a synthetic tenant-16 subscriber; both TalkSasa requests received HTTP 202, their idempotency markers were persisted, and each charged 4 wallet units. Invoice preference was restored to its original disabled setting. These prove provider acceptance on those specific routes, not handset delivery or every SMS category.

**Important implementation note:** the codebase does not depend on TalkSasa DLR callbacks to decide whether a message was successfully accepted for sending. `SmsSendService::processSmsRequest()` treats the provider HTTP response as the authority: it marks the SMS as `accepted` and debits wallet units when TalkSasa returns a successful payload. `ProcessSmsDlrJob` only posts downstream delivery-status updates and optional audit tracking; it is secondary telemetry, not the primary business gate.

**Credential-source difference requiring follow-up:** `PlatformLicensingService::sendInvoiceSms()` uses `TalkSasaSmsService`, which reads the global `services.talksasa.api_key`; it does not use the tenant-key lookup. `sendPaymentConfirmationSms()` does prefer the tenant key and falls back globally. Review whether platform-license invoice reminders should follow the same tenant-key policy. In the live test setup, tenant 16's active TalkSasa key was corrected/synced to the configured global credential, so the live sends could not independently distinguish the two credential sources.

Remaining tasks:
1. Review `PaymentCallbackProcessor` HotSpot payment SMS: ensure messages do not emit plaintext passwords unnecessarily now that stable usernames and auto-connect cookies exist.
2. Fix transient provider failure semantics in PPPoE lifecycle SMS (see Item 7).
3. Optional/secondary follow-up: if the commercial model requires unit refunds after terminal delivery failure, wire DLR status into the wallet/refund layer â€” but keep the provider HTTP response as the acceptance gate and retry trigger.
4. Verify platform-license invoice reminder credential policy and test invoice reminders and payment confirmations independently.

**Code anchors:** [HotspotExpirySmsService.php](../../../app/Services/Hotspot/HotspotExpirySmsService.php), [PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php), [PppoeLifecycleTick.php](../../../app/Console/Commands/PppoeLifecycleTick.php), [SmsSendService.php](../../../app/Modules/Outreach/Services/SmsSendService.php), [ProcessSmsDlrJob.php](../../../app/Jobs/ProcessSmsDlrJob.php).

### 10.1 SMS retry and failure policy — important gaps (2026-11-30)

**Status: Gaps confirmed. Review decision: Implement.** Retries currently work only while a request remains `pending`: `SmsSendService::processSmsRequest()` logs each attempt to `sms_attempts`, keeps retryable failures pending, and marks the request `failed` after 3 attempts or on a 4xx/missing-credential error. The inline fast-path call is attempt 1, so the 3-attempt budget is normally exhausted within roughly 4 minutes of cron retries. The gaps below are about duplicate prevention, retry timing, and terminal-failure handling rather than the basic retry loop.

| # | Gap | Evidence | Impact | Recommended action | Priority |
|---|---|---|---|---|---|
| 1 | Overlapping cron runs can double-send | `processPendingSmsRequests()` has no row claim/lock; `Schedule::command('sms:process-pending ...')` has no `withoutOverlapping()` | The same `pending` row can be picked by two runs and sent twice, especially when 30s provider timeouts make a run exceed the 2-minute interval | Add `withoutOverlapping()` to the schedule and claim rows atomically (status transition or `lockForUpdate`/`SELECT ... FOR UPDATE SKIP LOCKED`) | High |
| 2 | No backoff or `next_attempt_at` | `processPendingSmsRequests()` selects oldest `pending` rows with no time gate | A transient provider outage longer than ~4 minutes permanently fails the message | Add `next_attempt_at` with exponential backoff and a configurable maximum attempt count | High |
| 3 | Ambiguous 2xx responses are retried | `processSmsRequest()` treats a successful HTTP response with an unrecognized JSON shape as rejection | Provider may have accepted the SMS, but it stays `pending` and is sent again — duplicate recipient messages and possible double provider charges | Require an idempotency/reference key; reconcile ambiguous responses before retrying, or mark them for manual review | High |
| 4 | DLR failure is terminal and unrefunded | `ProcessSmsDlrJob` sets `status = failed` on a failed DLR but does not call the refund path and does not retry | Accepted-then-failed messages leave reserved units debited with no recovery path | Define policy: refund on terminal DLR failure and/or alert the tenant; keep the provider HTTP response as the acceptance gate | Medium |
| 5 | No failure alerting or dead-letter workflow | Only `Log::error`/`Log::warning` and the `sms_requests.status` column record terminal failures | Operators discover failed messages late, and there is no audited manual retry | Add failure metrics/alerting and an operator-visible retry or dead-letter path | Medium |
| 6 | `SendSmsJob` retry settings are dead code | `SendSmsJob` declares `$tries = 3` and `$backoff = 5`, but nothing dispatches it; cron is the only retry path | Misleading operational assumptions about queue-based retries | Remove the unused job or wire it into the send path and document the single retry authority | Low |
| 7 | Pending query does not filter by attempt count | `processPendingSmsRequests()` filters only on `status = 'pending'` | A legacy/inconsistent row with 3+ attempts receives one extra send before failing | Filter `attempts < max_attempts` or reconcile inconsistent rows | Low |
| 8 | `sendSingle()` reports success while still pending | It returns `success = true` when `status` is `pending` ("submitted for processing") | Callers and UI may claim delivery before provider acceptance | Return a distinct `queued`/`pending` result and reserve `success` for `accepted`/`completed` | Low |

**Implementation notes**

1. Make the retry policy configurable (`SMS_MAX_ATTEMPTS`, backoff base/cap) instead of hardcoding `>= 3` in `SmsSendService`.
2. Keep wallet integrity unchanged: reserve once at creation, debit once on acceptance, refund once on terminal failure. The DLR path must not double-refund.
3. Treat the provider HTTP response as the acceptance gate (as documented in Item 10) and DLR as delivery telemetry; a DLR failure should not silently re-send.
4. Add regression tests for concurrent workers, backoff timing, ambiguous 2xx responses, attempt-cap enforcement, and DLR failure refund/alert behavior.

**Acceptance checks:** Two concurrent `sms:process-pending` runs never send the same request twice; a retryable failure waits for its backoff window; a request is permanently failed only after the configured attempt cap; an ambiguous provider response does not produce a duplicate SMS; a failed DLR applies the documented refund/alert policy; wallet totals reconcile across reserve, debit, and refund paths.

**Code anchors:** [SmsSendService.php](../../../app/Modules/Outreach/Services/SmsSendService.php), [ProcessPendingSms.php](../../../app/Console/Commands/ProcessPendingSms.php), [SendSmsJob.php](../../../app/Jobs/SendSmsJob.php), [ProcessSmsDlrJob.php](../../../app/Jobs/ProcessSmsDlrJob.php), [console.php](../../../routes/console.php), [console-commands.md](../06-operations/console-commands.md).

### 11. Add auditable router bundle deployment and managed walled gardens
**Status: Partial. Review decision: Modify Recommendation.**  
Site-specific servlet generation and ZIP download are available; automated router transport (uploading via FTP/SFTP/API) and deployment verification were not found. Managed walled-garden configuration is a separate router-provisioning feature, not a prerequisite for bundle transport.

- **Implementation:**
  1. Implement staged upload with integrity checks and operator-initiated deploy action.
  2. Scope managed walled-garden entries with tenant/site authorization, regex domain validation, and least-privilege defaults.
- **Acceptance checks:** Tests cover tenant/site authorization, upload failure, checksum mismatch, and idempotent domain add/remove.

**Code anchors:** [HotspotBundleGenerator.php](../../../app/Services/RouterOs/HotspotBundleGenerator.php), [HotspotSiteController.php](../../../app/Http/Controllers/HotspotSiteController.php), [Deploy Hotspot Bundle.md](../06-operations/Deploy%20Hotspot%20Bundle.md).

---

## P2: Product Scope Candidates

### 12. Tenant-specific payment gateway administration
**Review decision: Needs Verification.** Daraja currently relies on application-level service configuration (`services.daraja`). Confirm whether multi-tenant reseller billing requires tenants to bring their own Paybill/Consumer Key credentials. If approved, add tenant-scoped encrypted credentials, role-gated editing, and credential health tests.

### 13. Direct M-Pesa C2B collection
**Review decision: Needs Verification.** Current verified payment flow is STK Push (Lipa na M-Pesa Online). Direct Paybill / Till C2B validation and confirmation webhook endpoints are not yet implemented. If scheduled, add C2B validation/confirmation controllers, account-number matching, and an unmatched payments resolution queue.

### 14. Voucher operations and access-resume diagnostics
**Review decision: Modify Recommendation.** Voucher list shows redemption status, phone, and time, but generation currently creates one voucher per request. Add batch generation (e.g. generate 50/100 vouchers with single click), print-ready A4 voucher sheet rendering, and tenant-scoped CSV export.

---

## Codebase Health & Test Suite Audit (October 25, 2026)

A full automated test execution was conducted across 22+ feature test suites.  
**Result:** 136 passed, 10 failed (687 assertions).

### Passing High-Value Test Suites
- âœ… `PppoeLiveSessionTerminationTest` (10/10 passed) â€” live RouterOS session query, NAS validation, atomic disconnect.
- âœ… `ActiveSessionsVisibilityTest` (5/5 passed) â€” live session vs offline entitlement separation, null telemetry.
- âœ… `HotspotAccessExpiryTest` (7/7 passed) â€” boundary expiry, FreeRADIUS deactivation retry, tenant scoping.
- âœ… `StableHotspotIdentityTest` (4/4 passed) â€” stable memorable username generation, dual-key reconnect, multi-purchase credential stability.
- âœ… `HotspotExpirySmsTest` (2/2 passed) â€” TalkSasa expiry notification, wallet deduction, idempotency.
- âœ… `OutreachSmsTest` (14/14 passed) â€” pricing calculation, atomic wallet reserve/debit/refund, tenant API auth.
- âœ… `HotspotPaymentTest` (6/6 passed) â€” STK push initiation, Daraja callback activation, duplicate receipt rejection.
- âœ… `InvoiceSmsNotificationTest` (7/7 passed) â€” overdue invoice detection, customer onboarding invoice notifications.
- âœ… `AnalyticsChurnAndActivityTest` (6/6 passed) â€” 60-day inactivity, grace-period separation, strict tenant isolation.
- âœ… `PackageAndPortalOverhaulTest` (passed) â€” package metric auto-tags, TV device MAC validation, portal themes.

### Gap Analysis: Detailed Breakdown of Failing Tests
1. **`PppoeLifecycleTest > provider rejection does not mark lifecycle sms as sent`**
   - *Failure:* Assertion failed asserting that boolean `lifecycle_sms_sent['d_minus_5']` is empty.
   - *Root Cause:* In `PppoeLifecycleTick.php`, the lifecycle event flag was set immediately upon creating the `SmsRequest` rather than confirming provider acceptance.
   - *Fix:* Check `SmsRequest.status === 'accepted'` before committing the lifecycle milestone flag to the subscription.
2. **`SubscriberProfileOverhaulTest > it dispatches an sms and records it`**
   - *Failure:* Expected HTTP 200, received HTTP 422 ("Insufficient SMS credits").
   - *Root Cause:* Test setup creates a tenant but does not seed `SmsWallet` with available balance units.
   - *Fix:* Seed `SmsWallet::create(['tenant_id' => $this->tenant->id, 'balance_units' => 50])` in test fixture.
3. **`PaymentSimulationTest > it walks the success lifecycle... / it models a radius failure...`**
   - *Failure:* Expected `activation_queued`, received `active`.
   - *Root Cause:* Payment simulation was upgraded to fast-path inline activation (`~20ms`), bypassing the legacy job queue. The test assertions are checking deprecated intermediate queue states.
   - *Fix:* Update `PaymentSimulationTest` state loop to match the active fast-path transitions (`pending -> callback_accepted -> payment_completed -> active -> handoff_ready`).
4. **`DashboardPeriodAndRevenueTest`**
   - *Failure:* Inertia assertion expects `revenueCharts.today/week/month/year`.
   - *Root Cause:* Dashboard revenue chart prop structure was refactored in the dashboard controller.
   - *Fix:* Update test assertions to match the current dashboard KPI payload schema.
5. **`ExampleTest`**
   - *Failure:* GET `/` returns HTTP 302 (redirect to login) instead of HTTP 200.
   - *Root Cause:* Default Laravel example test expects public landing page; AlphaConnect gates `/` behind authentication.
   - *Fix:* Assert redirect to `/login` or authenticate prior to request.

### Additional live SMS verification (October 26, 2026)
- Ran the tenant-scoped PPPoE lifecycle command for one synthetic subscriber and called the existing subscriber invoice-issued notification service once. Both requests were persisted in the real `alphaconnect` database and accepted by TalkSasa (HTTP 202); no payment was initiated. Each request debited 4 SMS units. The synthetic records remain for audit.
- The production app database received the two HotSpot expiry-marker migrations. Migration status was compared with `alphaconnect_testing`; both databases report all repository migrations applied. A dry-run reconciler check was used because eight tenant-16 sessions were eligible and a live run could have sent additional messages.
- These checks are narrow per-path evidence, not a comprehensive live SMS suite. Mocked tests remain necessary for deterministic failure/idempotency cases; production acceptance does not confirm handset delivery.

---

## Prioritized Delivery Order

1. [x] **PPPoE live disconnect & unified live session visibility** (Completed).
2. [x] **HotSpot access expiry & FreeRADIUS credential revocation cron** (Completed).
3. [x] **Stable Hotspot customer username & dual-key reconnection** (Completed).
4. [x] **Hotspot session expiry SMS notification** (Completed).
5. [ ] **Resolve test suite friction & PPPoE lifecycle SMS retry correctness**:
   - Fix `PppoeLifecycleTick` transient retry flag semantics.
   - Seed `SmsWallet` in `SubscriberProfileOverhaulTest` and align `PaymentSimulationTest` with fast-path states.
6. [ ] **Connect Day-8 PPPoE customer suspension to `NetworkService` transition** (triggers RADIUS suspend job).
7. [ ] **Replace subscriber-profile sample telemetry with verified FreeRADIUS `radacct` data** and real payment spend.
8. [ ] **Apply the same cache-first dashboard pattern to Analytics after it is finished and verified**
   - Add file/JSON cache in front of expensive analytics aggregation queries.
   - Keep the page server-rendered through Laravel + Inertia.
   - Use tenant-scoped invalidation on analytics data changes.
   - Validate page correctness before enabling caching in production.
9. [ ] **Apply the same cache-first dashboard pattern to Insights after it is finished and verified**
   - Cache large KPI, revenue, network telemetry, and router performance payloads.
   - Keep stale-grace behavior bounded and explicit.
   - Invalidate on payment, invoice, customer, router, and target updates.
   - Confirm payload compatibility and query reduction before production rollout.
10. [ ] **Apply the same cache-first pattern to any other report-heavy admin page after profiling and final verification**
   - Use only after the page is completed and tested.
   - Validate that the workload is read-heavy and aggregate-heavy before caching.
   - Keep invalidation tied to business mutations, not time-only expiry.
11. [x] **Implement scheduled router health checks** (`router:health-check` running every 5 minutes).
12. [ ] **Implement missed M-Pesa STK callback reconciliation** (`ReconcileHotspotAccess` Part 3).
13. [ ] **Voucher operations expansion** (Batch generation & printable sheet/CSV export).

---

## Router & NAS Management Module (2026-11-27)

**Status:** Core Architecture & High-Performance UI Implemented; Server-Side Tunnel Concentrator and Automated Polling Cron remain for field deployment.

### 1. Implemented Features & Verified Milestones

* **Virtual Router & Hardware Simulation Lab (`SimulatedRouterOsDriver`):**
  - Full in-memory RouterOS v7 simulation engine implementing `RouterOsDriverInterface`.
  - Mocks `/system/resource`, `/system/identity`, `/interface`, `/ppp/active`, `/ip/hotspot/active`, and `/interface/sstp-client`.
  - Allows 100% of the UI, wizard, telemetry sparklines, and tests to execute without physical hardware.
* **Lean Database Schema & Zero $N+1$ Table Optimization:**
  - Consolidated hardware metadata, encrypted credentials, typed JSON configs (`services_config`, `interfaces_config`, `telemetry_live`), and token hashes into an enhanced `routers` table.
  - Added single-query conditional aggregation for header metrics (`online`, `offline`, `pending`, `tunnel_connected`, `radius_active`).
  - Added batch-grouped queries for active subscribers (`network_services`) and MTD revenue (`trans_actions_ke`).
  - Created lean `router_events` audit trail table with `(router_id, created_at)` composite index.
* **Bespoke Frontend Views (Matching Visual References):**
  - **`Routers.vue` (`routers.png` & `routerstab.png`):** Header metrics pill, gold `+ Add Router` CTA, `Routers` / `Payments` tabs, hardware cards with 5-metric grid (`LIVE`, `CPU`, `RAM`, `UPTIME`, `UPLINK`), status pills row (`HOTSPOT`, `PPPoE`, `ALERTS`), and 3-dots action dropdown.
  - **`RouterDetail.vue` (`routers2.png` & `routers3.png`):** Meta subheader row, 6 top summary KPI cards, live sparkline gauges (CPU load, Memory, PPPoE online, Hotspot live, Uptime), diagnostic waveform cards, and 100/100 circular radial health score gauge.
  - **`RouterCreate.vue`:** 6-step guided onboarding wizard with model presets and visual interface-to-bridge port mapping.
* **Dynamic .rsc Provisioning Engine & Token Subsystem:**
  - Parameterized, non-destructive RouterOS v7 scripts with conditional `:if ([:len [...]] = 0)` idempotency guards.
  - SHA-256 token hashing, 60-minute TTL, single-use tracking, and `Cache-Control: no-store` download endpoints.
  - Heartbeat (`POST /api/routers/heartbeat`) and script completion (`POST /api/routers/provision/callback`) handlers.
* **Verification & Test Suite:**
  - `RouterManagementTest.php` passed with 6 feature tests and 42 assertions covering tenant isolation, token expiry, script syntax, simulated driver responses, and heartbeat telemetry.

### 2. Gap Analysis & Remaining Limits

| Category | Gap / Limitation | Architectural Impact | Current State / Workaround | Recommended Next Step |
|---|---|---|---|---|
| **Tunnel Concentrator** | No Linux SSTP server automation on host | RouterOS device-side SSTP client is configured in `.rsc`, but server-side SSTP concentrator (`accel-ppp` or CHR VPS) requires manual setup. | System honestly reports `Tunnel Concentrator: Not configured on host` and uses simulation driver in dev. | Provide automated Dockerized `accel-ppp` or Ansible setup script for Ubuntu/Debian host with IPAM pool allocation. |
| **Real-time Push** | No WebSocket broadcast on telemetry update | Incoming heartbeats write to `routers.telemetry_live`, but browser UI requires manual refresh or polling to reflect updated sparklines. | Manual refresh button with spin feedback; 20-minute auto-poll indicator. | Dispatch `RouterTelemetryUpdated` event on `private-tenant.{id}.routers` channel via Pusher/Echo. |
| **Offline Detection** | No active cron worker to mark dead routers offline | If a physical router loses power or WAN uplink, it ceases sending heartbeats. The router remains in its last known state until a query occurs. | Health evaluation runs on-demand during page render and evaluates `last_seen_at > 5m`. | Implement `php artisan router:health-check` running every 2-5 minutes in Laravel Scheduler to auto-mark stale routers `offline` and log an alert. |
| **Config Drift Diff** | No visual side-by-side diff between desired DB and live `/export` | System tracks desired state in `services_config`, but cannot highlight exact lines changed manually in WinBox. | Downloadable `.rsc` supports full re-import. | Add visual diff modal in `RouterDetail.vue` comparing desired JSON vs. live API `/export` output. |
| **Mutual TLS (mTLS)** | No automated X.509 Root CA signing pipeline | Uses encrypted passwords and TLS API port 8729, but does not auto-sign unique client certificates per router. | Passwords and secrets are AES-256 encrypted at rest; public CA trust anchors assumed. | Implement `RouterCertificateService` with OpenSSL CA to auto-generate client certs and `.crt` bundle downloads. |
| **Direct API Hotspot Sync** | Voucher/Profile updates require full re-provisioning | Changes to Hotspot captive portal settings cannot be pushed incrementally over RouterOS API without re-running `.rsc`. | Reprovisioning generates updated token and `.rsc`. | Add a "Sync Hotspot Profile" API action that issues `/ip/hotspot/profile/set` directly via `NativeRouterOsDriver`. |

### 3. Prioritized Next Steps for Router & NAS Management

1. **High: Scheduled Offline Sweeper (`router:health-check`)**
   - Create console command `App\Console\Commands\CheckRouterHealthCommand`.
   - Iterate active routers; if `last_seen_at` is older than 5 minutes, transition `status` to `offline`, degrade `health_score`, and emit a `disconnect` audit event in `router_events`.
   - Register in `routes/console.php` to run `everyFiveMinutes()`.
2. **High: Real-Time Telemetry WebSockets via Pusher/Echo**
   - Create event `App\Events\RouterTelemetryUpdated` implementing `ShouldBroadcast`.
   - Broadcast to `private-tenant.{tenantId}.routers`.
   - In `Routers.vue` and `RouterDetail.vue`, listen for `.RouterTelemetryUpdated` to update CPU, RAM, and session sparklines in real time without refreshing.
3. **Medium: Server-Side SSTP Concentrator Deployment Bundle**
   - Create configuration template and deployment script `scripts/setup_sstp_concentrator.sh` for Linux VPS environments running `accel-ppp`.
   - Include IP pool definitions (`10.16.6.0/24`), FreeRADIUS authentication integration, and systemd service descriptors.
4. **Medium: Hotspot & PPPoE Incremental Sync Actions**
   - Wire the "Sync Hotspot" dropdown action in `Routers.vue` to execute immediate RouterOS API writes (`/ip/hotspot/profile/set`, `/radius/set`) over the private tunnel via `RouterOsClientFactory::makeDriver($router)`.
5. **Low: Visual Configuration Drift Diff Viewer**
   - Implement an interactive diff drawer in `RouterDetail.vue` showing a colored diff between desired AlphaConnect parameters and live `/system/resource` or `/ip/hotspot/profile` outputs.


---

## ELARA AI — Comprehensive Gap Analysis & Roadmap (2026-11-29)

> Status key: **Not Implemented** = gap confirmed, no code exists yet. **Partial** = some scaffolding exists but incomplete.

**Implementation update (2026-12-02):** The first ELARA correctness/security slice is implemented and covered by focused tests. Tenant-bound chat now uses the shared tenant credit/metering reservation path regardless of the metering toggle; no-tenant chat is rejected. Provider usage and completion metadata are authoritative for billing, partial streams release reservations, assistant persistence and usage finalization are transactional, conversation access is scoped by tenant and user, and chat/settings throttling and settings authorization are in place. The widget now requests JSON auth errors alongside SSE, rejects redirected/HTML responses, and removes partial assistant output after stream failure. The reported “could not answer at the moment” HTML response was reproduced as a 302 login redirect for `Accept: text/event-stream`; requesting `Accept: application/json, text/event-stream` returns a JSON 401 instead.

This update is a partial implementation, not closure of the 38-gap backlog. Focused verification on 2026-12-02 passed: `AiAssistantTest.php` (16 tests, 84 assertions), `AiMeteredBillingTest.php` (10 tests, 50 assertions), and `tests/Unit/Services/AI` (11 tests, 48 assertions); Vite production build passed. The new migration `2026_12_02_000001_create_ai_billing_reservations_and_audits_tables.php` must be applied to the actual runtime database before deployment. A local runtime error showed that the running `alphaconnect` database lacked `ai_usage_reservations` even though the test database had the table; verify the migration ledger and both tables against the exact runtime connection (host, port, and database), not only the CLI test database.

---

### A. RAG / Knowledge Retrieval

1. **Filesystem scan on every chat turn — Not Implemented (caching layer)**
   - `DocumentationRetrievalService::iterateMarkdownFiles()` calls `File::allFiles()` on every request with no index cache. At scale this causes high I/O.
   - Fix: Build an in-memory or Redis-backed doc index (`ai:index-docs` Artisan command), invalidate on deploy.
   - Anchor: `app/Services/AI/DocumentationRetrievalService.php` → `iterateMarkdownFiles()`

2. **Keyword-only scoring — no semantic search — Not Implemented**
   - Retrieval uses BM25-style substring term matching. Synonyms, intent, and paraphrased questions are missed.
   - Fix: Embed docs with `text-embedding-004`, store vectors in `ai_doc_embeddings` table (pgvector or Typesense), replace scoring with cosine similarity.
   - Anchor: `DocumentationRetrievalService::scoreChunk()`

3. **Hard context window truncation — Partial**
   - Chunks are `Str::limit($content, 700)` characters, top 5 results only. Long documents lose critical detail mid-way.
   - Fix: Use token-aware chunking (≈500 tokens per chunk with 50-token overlap), raise top-k to 8 with re-ranking pass.

4. **`docs/technical/08-decisions` excluded from retrieval — Partial (intentional but limiting)**
   - Decision records and the roadmap itself are invisible to ELARA. Prevents internal planning from leaking but also prevents ELARA from explaining feature availability.
   - Fix: Add a curated public-facing FAQ that mirrors key decision context without internal details. Keep decisions excluded.

5. **No doc freshness tracking — Not Implemented**
   - No `last_indexed_at` column or cache invalidation signal. Stale docs are returned without warning.
   - Fix: Store `mtime` hash per doc in cache; skip unchanged files during re-indexing.

6. **`scraped_docs` table is ignored — Not Implemented**
   - The `scraped_docs` database table (storing crawled external ISP/RouterOS documentation) is never queried by `DocumentationRetrievalService`, which only reads local `.md` files.
   - Fix: Extend `DocumentationRetrievalService` to union results from `scraped_docs` rows alongside local file chunks.
   - Anchor: `app/Services/AI/DocumentationRetrievalService.php` (no DB query exists)

---

### B. Prompt & Context

7. **No conversation history injected into prompt — Not Implemented**
   - `AIPromptBuilder::build()` only receives the current message and doc snippets. Multi-turn coherence depends entirely on the user restating context each turn.
   - Fix: Retrieve the last N messages from `ai_messages` for the user's current session and inject as `role: user / role: model` turns in the Gemini `contents` array.
   - Anchor: `app/Services/AI/AIPromptBuilder.php` → `build()`

8. **No tenant/user personalization in prompt — Not Implemented**
   - Prompt does not know the ISP name, active plan, subscriber count, or router type. All answers are generic.
   - Fix: Inject a tenant context block: `"You are assisting {tenant.name}, a {plan}-tier ISP with {subscriber_count} active customers running {router_types}."`

9. **No live data injection — Not Implemented**
   - ELARA cannot query the user's actual subscribers, invoices, routers, or hotspot sessions. It answers only from docs.
   - Fix: Define a set of safe read-only "tool calls" (Gemini Function Calling API) that resolve filtered DB queries scoped to the authenticated tenant. Start with subscriber count, invoice totals, and router status.

10. **System prompt is static and not configurable — Not Implemented**
    - System prompt is a hardcoded string in `AIPromptBuilder`. Cannot be versioned, overridden per tenant, or A/B tested.
    - Fix: Store prompt templates in `ai_prompt_templates` table with `tenant_id` (nullable for global default), `version`, and `is_active` columns. Resolve per request.

---

### C. Billing & Metering

11. **Dual quota systems coexist — Implemented in part (active fallback removed)**
   - `AIController` no longer routes metering-off or no-tenant requests through `AiMessageQuotaService`: tenant-bound chat and stream reserve against the shared tenant ledger, while missing tenant context is rejected. Metering controls whether usage beyond included credits may proceed as paid usage.
   - The legacy `AiMessageQuotaService` and `ai_monthly_usage` table remain in the repository and may contain historical rows; verify there are no other callers/reporting dependencies before removing them.
   - Reservation schema is required at runtime. Verify `ai_usage_reservations` exists in the exact application database before releasing code; a missing table causes billing-status/chat failure.
   - Remaining: controlled concurrency testing on the production database engine and full runtime migration parity verification.
   - Anchor: `app/Http/Controllers/AIController.php`, `app/Services/AI/AiMeteredBillingService.php`, `database/migrations/2026_12_02_000001_create_ai_billing_reservations_and_audits_tables.php`

12. **Stream path uses estimated token counts — Implemented**
   - `GeminiProvider` parses streamed `usageMetadata` and candidate `finishReason`; `AIChatService` preserves structured result state, and `AIController` finalizes only completed `STOP` responses with numeric usage. Character-count estimates are not used for billing.
   - Do not add an `includeUsageMetadata` request flag; it is not documented in the Gemini REST request schema. Real non-production provider stream behavior remains a rollout smoke test.
   - Anchor: `app/Services/AI/GeminiProvider.php`, `app/Services/AI/AIChatService.php`, `app/Http/Controllers/AIController.php`

13. **No rollback on partial stream failure — Implemented in part**
   - Incomplete streams release their pending reservation and do not persist a normal assistant response. Successful usage finalization and assistant/conversation persistence are wrapped in a transaction; chat persistence failure is covered by a rollback regression.
   - Stream persistence failure follows the same transaction pattern but does not yet have a dedicated failure-injection test. The user prompt is currently stored before provider completion, and already-emitted text can only be removed from the local widget, not recalled from the network.
   - Remaining: add stream persistence-failure regression and validate provider disconnect/final metadata behavior in a non-production Gemini smoke test.

14. **No per-user metered sub-limits — Not Implemented**
    - Budget ceiling is per-tenant only. A single power user can exhaust the entire tenant's monthly AI budget.
    - Fix: Add `ai_user_monthly_limit_credits` to `tenant_settings` (nullable = no per-user cap). Track per-user spend in `ai_tenant_monthly_usage` with a `user_id` column.

15. **No server-side 80% threshold notification — Not Implemented**
    - The 80% pill/banner in `ElaraChatWidget.vue` is UI-only. No email, SMS, or in-app notification is dispatched to the tenant admin when 80% of the monthly budget is consumed.
    - Fix: Fire a `AiUsageThresholdReached` event in `AiMeteredBillingService::recordUsage()` when threshold is crossed for the first time that billing period. Listen with a queued `SendAiUsageAlertNotification` listener.
    - Anchor: `app/Services/AI/AiMeteredBillingService.php` → `recordUsage()`

16. **Free tier credits are tenant-level only — Not Implemented**
    - `ai_free_tier_credits` is tenant-scoped. No ability to grant bonus credits to individual users (e.g., for beta testing or support resolution).
    - Fix: Add a `ai_user_bonus_credits` JSON column to `users` or a separate `ai_credit_grants` table with `grantable_type` / `grantable_id` polymorphism.

17. **KES 0.00 AI line item on unused free tier invoices — Partial (UX concern)**
    - The `elara_ai` line item appears on every monthly invoice even when spend is zero, which may confuse tenants.
    - Fix: Conditionally skip the line item if `amount = 0` and tenant has not consumed any free-tier credits. Or relabel as "ELARA AI — Free Tier (20 credits included)."

18. **Multiplier > 1.0 has no enforcement guard — Implemented in part**
   - Tenant settings requests cannot change `ai_pricing_multiplier`; the cost calculation service clamps values to 0.5–3.0. Tenant owners/admins can change included credits, metering enablement, and the monthly budget only.
   - Remaining: verify and document the platform-operator path for multiplier changes and ensure the new billing-audit table is written by that path. No approval workflow for values outside 0.9–1.1 is implemented or selected.

19. **No AI spend dashboard for tenant admins — Not Implemented**
    - Tenant admins have no self-service page to view their AI usage breakdown (tokens consumed, model, cost, top users, trend chart).
    - Fix: Build `/settings/ai-billing` page backed by a `GET /api/ai/usage-report` endpoint aggregating `ai_tenant_monthly_usage` grouped by `user_id` and day.

---

### D. Security

20. **Authentication/session-expiry UX — Implemented in part**
   - The stream request now accepts JSON alongside SSE, so an unauthenticated request returns JSON 401 rather than a 302 login page followed by `200 text/html`. The widget rejects redirects and HTML instead of parsing them as SSE, displays a session-expired message, and removes partial assistant output after stream failure.
   - Remaining: `fetchBillingStatus()` still silently swallows errors and can leave stale billing state visible. On 401, clear or mark stale local chat/billing state and show an explicit session-expired notice; avoid logging out or deleting user data for transient 5xx responses.
   - Anchor: `resources/js/Components/ElaraChatWidget.vue` → `streamChat()` and `fetchBillingStatus()`

21. **No per-user rate limiting on chat — Implemented in part**
   - Named `ai-chat` limits apply per authenticated user and per resolved tenant to both normal and streamed chat. Suggestions have separate per-user and per-tenant limits.
   - Remaining: suggestions use a separate bucket rather than one aggregate AI-provider budget shared with chat; tune operational limits and validate behavior under the production cache/rate-limiter backend.

22. **`PATCH /api/ai/tenant-settings` lacks role check — Implemented in part**
   - The controller verifies an active owner/admin membership for the resolved tenant and prohibits tenant-supplied multiplier changes. Feature tests cover viewer rejection and multiplier prohibition.
   - Remaining: ensure every setting mutation writes before/after values and actor to `ai_billing_setting_audits`; currently the table exists, but controller audit writes are not established in the reviewed implementation.

23. **`ai_messages` retention has no per-tenant override — Not Implemented**
    - Messages older than 90 days are pruned globally. Some tenants may require longer retention (compliance) or shorter retention (privacy).
    - Fix: Add `ai_message_retention_days` (nullable integer) to `tenant_settings`. Use it in `AiPruneMessagesCommand` when set.

---

### E. Observability & Admin

24. **No super-admin dashboard for ELARA usage — Not Implemented**
    - Platform super-admins have no page to see per-tenant AI spend, top tenants by token consumption, model costs, or error rates.
    - Fix: Add an `/admin/ai-usage` page (Inertia + Laravel resource) aggregating `ai_tenant_monthly_usage` with filter by month, tenant, and model.

25. **No Artisan command to reset or prune `ai_tenant_monthly_usage` — Not Implemented**
    - Only `ai:prune-messages` exists. Monthly usage ledger rows accumulate indefinitely.
    - Fix: Add `ai:archive-usage --before=YYYY-MM` command that moves rows older than N months to `ai_tenant_monthly_usage_archive` or deletes them after export.
    - Anchor: `app/Console/Commands/` (command does not exist)

26. **`is_invoiced` rows are never archived — Not Implemented**
    - After a billing cycle closes and rows are marked `is_invoiced = true`, they are never cleaned up. The table will grow unboundedly.
    - Fix: Include these rows in the archive command above, or partition `ai_tenant_monthly_usage` by `billing_month`.

27. **No ELARA health/status indicator for operators — Not Implemented**
    - There is no way for operators to verify that the Gemini API is reachable, which model is active, or what the current FX rate is without reading logs.
    - Fix: Expose `GET /admin/ai/health` returning `{ gemini_reachable, active_model, fx_rate, fx_rate_cached_at }`. Display as a status badge on the admin dashboard.

28. **AI logs go to the default `single` log channel — Not Implemented**
    - All `Log::info()` and `Log::error()` calls in AI services write to the main application log. No dedicated AI channel or structured JSON format exists for log analysis or alerting.
    - Fix: Add an `ai` channel to `config/logging.php` (daily rotation, JSON formatter). Pass `channel('ai')` in all AI service log calls.

---

### F. UX & Widget

29. **No conversation history browser — Not Implemented**
    - Users cannot review or search past conversations outside the floating widget. No `/ai/history` page exists.
    - Fix: Build `/ai/history` (Inertia page) listing sessions with search, pagination, and expandable message thread view backed by `GET /api/ai/messages?page=`.

30. **Chat state is localStorage-only — Not Implemented**
    - Clearing browser data or switching devices loses the conversation. No server-side restore on widget open.
    - Fix: On widget mount, `GET /api/ai/messages?limit=20&session={sessionId}` to reload the last N messages from `ai_messages`. Store `session_id` in localStorage as the restore key.
    - Anchor: `resources/js/Components/ElaraChatWidget.vue` → `mounted()`

31. **No feedback/rating on AI responses — Not Implemented**
    - Users cannot flag bad, unhelpful, or hallucinated answers. No thumbs up/down or free-text feedback mechanism.
    - Fix: Add thumbs rating buttons below each AI response. Write to `ai_message_feedback` table (`message_id`, `user_id`, `rating`, `comment`). Expose aggregate to super-admin dashboard.

32. **Suggestion calls always invoke Gemini — Partial**
    - Every suggestion request hits the Gemini API (with a 5-minute cache). If Gemini is unavailable, suggestions silently disappear. No static fallback suggestions.
    - Fix: Maintain a curated set of 8–10 static fallback suggestions in `config/ai.php`. Return them when the Gemini suggestion call fails or is rate-limited.

33. **No tenant-level ELARA disable toggle — Not Implemented**
    - Tenant admins cannot disable the ELARA widget for their users (e.g., during cost control or if they prefer a different support channel).
    - Fix: Add `ai_enabled` boolean (default `true`) to `tenant_settings`. Check in `AIController::chat()` and return `HTTP 403` with a message; hide the widget launcher in `AppLayout.vue` when `ai_enabled = false`.

34. **No copy/export for AI responses — Not Implemented**
    - There is no button to copy an AI answer to clipboard or export the conversation as plain text or PDF.
    - Fix: Add a clipboard icon to each AI message bubble. Use `navigator.clipboard.writeText()`. For export, add a "Download conversation" button to the widget header.

---

### G. Model & Provider

35. **Single provider (Gemini only) — Not Implemented**
    - `GeminiProvider` is the only AI provider. If Google's API is unavailable, ELARA returns a hardcoded fallback string with no retry.
    - Fix: Extract a `AiProvider` interface. Implement `OpenAiProvider` and/or `OllamaProvider` as alternatives. Add provider priority list in `config/ai.php`; fall through on HTTP 5xx.

36. **Model selection is global only — Not Implemented**
    - All tenants use the same model from `config/ai.php`. No per-tenant model selection (e.g., offering a "Pro" tier with Gemini 1.5 Pro vs. the default Flash).
    - Fix: Add `ai_model_override` (nullable string) to `tenant_settings`. Resolve in `GeminiProvider` with fallback to global config default.

37. **Model version not stored in usage ledger — Not Implemented**
    - `ai_tenant_monthly_usage` does not record which model processed each request. Historical cost analysis cannot account for model price changes over time.
    - Fix: Add `model` column (varchar 64) to `ai_tenant_monthly_usage`. Populate from the `usageMetadata.model` field returned by Gemini (or the config value used at request time).
    - Anchor: Migration batch 5 — add column to existing table

38. **FX rate fallback is a hardcoded constant — Partial**
    - If the FX API is down and the Redis/file cache is cold, billing falls back to `130.00 KES/USD` hardcoded in `AiMeteredBillingService`. Invoice amounts can deviate significantly from the real rate.
    - Fix: Persist the last known good rate to `platform_settings` table on every successful FX fetch. Use the DB-persisted value as the second fallback before using the hardcoded constant. Log a `critical` alert when the hardcoded fallback is reached.
    - Anchor: `app/Services/AI/AiMeteredBillingService.php` → `getUsdToKesRate()`

---

**Summary:** 38 gaps documented across 7 categories. Gaps 11–13, 18, and 20–22 now have implementation in part or are implemented as noted above. Outstanding high-priority work is per-user spend caps (14), durable threshold alerts (15), billing-status session-expiry UX (20), runtime migration/deployment parity (11), and stream persistence-failure coverage (13). Medium and future work remains in prompt/context (7–10), spend/admin reporting (19, 24–28), history restore and feedback (29–31), and optional provider/model/FX improvements (35–38).

---

## ELARA AI — Gemini Model Configuration (2026-12-02)

> **Status: Implemented.** ELARA uses `gemini-2.5-flash-lite` as primary and only `gemini-3.5-flash-lite` as automatic fallback. This supersedes the earlier model-name/pricing recommendation dated 2026-11-29.

### Configured Model Chain

| Model ID | Role | Standard paid rate per 1M tokens |
|---|---|---|
| `gemini-2.5-flash-lite` | Primary | $0.10 input / $0.40 output |
| `gemini-3.5-flash-lite` | Sole fallback | $0.30 input / $2.50 output |

Both IDs are stable Gemini Developer API model IDs. Google currently limits 2.5 model access to API projects that have actively used it before, so verify production-key eligibility; otherwise requests fall through to the configured 3.5 Flash-Lite fallback.

### Runtime and Billing Behavior

- `config/services.php` and `.env.example` provide the primary and sole fallback; deployment environment variables can override these defaults.
- Regular and streamed provider calls use the same de-duplicated model order. Streaming reports the model that actually produced content, and chat metadata records that serving model.
- `config/ai.php` contains Standard paid rates for these two models. Billing looks up the complete model ID as an array key because the IDs contain dots and cannot be safely used as dot-separated config paths.
- Google's free-tier access and limits are separate from ELARA's tenant free credits and metered billing.

### Configuration and Deployment

`.env.example` documents:
```env
GEMINI_MODEL=gemini-2.5-flash-lite
GEMINI_FALLBACK_MODELS=gemini-3.5-flash-lite
```

Update deployment secrets/environment overrides and refresh Laravel's cached configuration during release. Do not copy model credentials into frontend configuration.

### Verification

- `php artisan test tests/Unit/Services/AI/GeminiProviderTest.php tests/Unit/Services/AI/AiMeteredBillingServiceTest.php` verifies fallback order, stream attribution, and both model rates.
- `tests/Feature/AiAssistantTest.php` and `tests/Feature/AiMeteredBillingTest.php` cover persisted serving-model metadata and metered cost; run them where the configured MySQL test database is available.
- Google model catalog and pricing references: https://aistudio.google.com/docs/models and https://aistudio.google.com/docs/pricing.
