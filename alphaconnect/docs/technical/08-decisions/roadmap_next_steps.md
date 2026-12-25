# AlphaConnect Implementation Roadmap

**Codebase review:** 2026-11-16
**Purpose:** Canonical list of verified completed milestones, unfinished work, partial implementations, test suite audit findings, and prioritized follow-up features.

## Operating Boundaries

- Keep subscriber, tenant, billing, and service state in AlphaConnect.
- Keep authentication and authorization synchronization in the Laravel observer/job/service flow. Do not use cross-database triggers as the primary synchronization mechanism.
- Treat FreeRADIUS `radacct` as accounting/history data and RouterOS Native API as the source for immediate live session state and disconnects. `acctuniqueid` and RouterOS `.id` are different identifiers and must not be substituted for each other.
- Keep all subscriber, site, router, and RADIUS identity lookups tenant-scoped. Do not infer online state solely from an active billing or access-record status.

## Subdomain Tenant Resolution (`alphaconnect.co.ke`) — Production Readiness (2026-12-11)

**Status:** Core implementation, `domains` migration, existing-tenant backfill, trusted proxies, and queue job `TenantContext` propagation are complete and verified (`TenantResolutionTest`: 10 passed, 40 assertions). Only the hosting/infrastructure and `.env` items below remain before live cutover.

### Completed (Coding Side)
- **Trusted Proxies ([bootstrap/app.php](../../../bootstrap/app.php)):** Added `$middleware->trustProxies(at: '*')` inside `withMiddleware()` so `X-Forwarded-Host` and `X-Forwarded-Proto` are honored behind Cloudflare / Cloudflare Tunnel.
- **Queue Jobs Tenant Context ([InteractsWithTenantContext.php](../../../app/Jobs/Concerns/InteractsWithTenantContext.php)):** Added `runInTenantContext()` and applied it across all 8 queued jobs in `app/Jobs/` (`ActivateHotspotAccess`, `ProvisionHotspotVoucher`, `SendSmsJob`, `ProcessSmsDlrJob`, `ProvisionPPPoEJob`, `DeprovisionPPPoEJob`, `ReactivatePPPoEJob`, `SuspendPPPoEJob`) so `TenantContext` is set from `tenant_id` and always cleared in `finally`.

### Remaining (Hosting / Proxmox & CloudPanel / `.env`)
- **Wildcard DNS (`*.alphaconnect.co.ke`):** Add wildcard `A`/`CNAME` records pointing `*.alphaconnect.co.ke` to the production server or Cloudflare Tunnel per [wildcard-subdomain-deployment-guide.md](../06-operations/wildcard-subdomain-deployment-guide.md).
- **Wildcard TLS (DNS-01):** Issue a wildcard certificate for `*.alphaconnect.co.ke` using DNS-01 validation (Let's Encrypt + Certbot or CloudPanel), as HTTP-01 cannot validate wildcard domains.
- **Redis Cache (`CACHE_STORE=redis`):** Switch `.env` from `file` to `redis` so `TenantResolver`'s 5-minute domain cache is shared across PHP-FPM workers and queue processes.
- **Session Cookie Isolation (`SESSION_DOMAIN`):** Confirm `SESSION_DOMAIN` remains unset/`null` in production `.env` so session cookies are scoped to each tenant's subdomain rather than shared across `.alphaconnect.co.ke`.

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

The lifecycle details, retry constraints, and remaining gaps are recorded in the sections above.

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
 | No request signing or secret validation found; inbound Daraja callbacks cannot be signed by Safaricom | NOT READY | Provider-appropriate auth: IP allowlist + secret URL + STK re-query for Daraja, replay protection | Verify inbound caller authenticity before processing any external callback |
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

6. Outbound webhook signing and delivery security (not inbound M-Pesa)
callbacks; Daraja does not sign them. Authenticate those via IP allowlist, callback URL secret, and `queryStkPush()` re-verification.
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
| Critical | Unauthenticated public callback endpoints (TalkSasa & RouterOS) | [routes/api.php](../../../routes/api.php), [SmsApiController.php](../../../app/Modules/Outreach/Controllers/SmsApiController.php), [RouterProvisioningController.php](../../../app/Modules/Network/Controllers/RouterProvisioningController.php) | `/api/outreach/dlr`, `/api/routers/provision/callback`, and `/api/routers/heartbeat` accept payloads without signature, token, or IP checks (M-Pesa routes now use `VerifyMpesaCallback` + `queryStkPush()`) | Attackers can forge DLR or router provisioning/heartbeat events | Add provider-appropriate auth: TalkSasa → signature if offered else IP allowlist; RouterOS → per-router token; reject stale/duplicate events |
| High | Weak external tenant isolation | [AuthenticateOutreachRequest.php](../../../app/Http/Middleware/AuthenticateOutreachRequest.php), [User.php](../../../app/Models/User.php), [PackageController.php](../../../app/Modules/Network/Controllers/PackageController.php) | The request resolves a tenant from a token or session but does not provide a single centralized API policy layer | Cross-tenant exposure or accidental data bleed | Enforce a single tenant resource policy for all external API access |
| High | External financial writes without strict authorization | [SmsApiController.php](../../../app/Modules/Outreach/Controllers/SmsApiController.php) | `/api/outreach/award` is now locked to `is_super_admin` (`EnsurePlatformOperator`); other future write endpoints still need a centralized policy layer | Compromised tenant keys could trigger non-operator writes if new endpoints are added without policy checks | Require privileged operator access and idempotent verification before financial writes |
| Medium | No centralized API audit trail | [routes/api.php](../../../routes/api.php) | No request log or audit table is present | Hard to investigate abuse or trace integration issues | Add request logging and delivery history tables |

> Confirmed issues are the plaintext API key handling, unauthenticated public callback acceptance, and missing inbound caller authentication. Everything else should be treated as an architectural risk until the corresponding API layer is implemented and validated.
>
> **Provider capability note:** Safaricom Daraja STK callbacks do not support HMAC or payload signatures. Do not add HMAC validation to `/payment/callback/mpesa` or `/api/outreach/topup/callback` — it would reject every genuine payment. Authenticate M-Pesa callbacks with source IP allowlisting, a secret token in the callback URL, and authoritative `DarajaClient::queryStkPush()` re-verification before finalizing. Reserve HMAC signing for providers that actually sign payloads (outbound tenant webhooks and any downstream provider that offers it); TalkSasa DLR signing must be confirmed against their current API before relying on it.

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
   - Missing inbound caller authentication (M-Pesa cannot sign; needs allowlist + STK re-query) and replay protection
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

### H. SMS Top-Up Callback Hardening — Runtime Gap (2026-12-07)

**Status:** Phase 1 and Phase 2 are implemented and test-green; Phase 2 source-IP allowlisting is not active at runtime.

The two-phase rollout in [SMS Top-Up Callback Security Plan](sms-topup-callback-security-plan.md) is complete in application code:

- **Phase 1 (deployed):** callback amount and receipt validation, stored amount kept immutable (`provider_amount` records the provider value), database idempotency on `checkout_request_id`, `mpesa_receipt_number`, and `(tenant_id, entry_type, reference)`, tenant-scoped `topupStatus()`, and operator-only `/award`.
- **Phase 2 (coded):** `VerifyMpesaCallback` on both callback routes, secret `?k=` appended to the SMS top-up URL and the shared `/payment/callback/mpesa` (including the explicit platform-license URL), `queryStkPush()` re-verification for SMS and hotspot, and `sms:reconcile-topups` scheduled every five minutes.
- **Verification:** 27 tests passed (112 assertions) across [SmsTopupSecurityTest.php](../../../tests/Feature/SmsTopupSecurityTest.php), [HotspotPaymentTest.php](../../../tests/Feature/HotspotPaymentTest.php), and [AdversarialHotspotJourneyTest.php](../../../tests/Feature/AdversarialHotspotJourneyTest.php).

**Open gap — source IP allowlist and trusted proxies:**

- `MPESA_CALLBACK_IPS` is absent from the runtime `.env`; with `APP_ENV=local`, [config/services.php](../../../config/services.php) resolves `services.mpesa.callback_ips` to an empty list. Only the callback secret and STK re-query controls are currently active.
- The Safaricom 12-IP default applies only when the environment key is omitted. An explicit empty `MPESA_CALLBACK_IPS=` disables IP filtering in every environment, including production.
- No trusted-proxy configuration exists: [bootstrap/app.php](../../../bootstrap/app.php) registers no `TrustProxies` middleware. Behind ngrok, Cloudflare, or a load balancer, `$request->ip()` returns the proxy address, so enabling the allowlist in that topology would reject every genuine callback.
- Callback secrets are set in the local `.env`, but production environment and config-cache parity are unverified.

**Required before production:**

1. Configure trusted proxies for the actual ingress (tunnel, reverse proxy, or load balancer) and confirm `$request->ip()` returns the real Safaricom source address.
2. Set `MPESA_CALLBACK_IPS` to Safaricom's published gateway IPs, or omit the key to use the built-in production default.
3. Set `MPESA_CALLBACK_SECRET` and `SMS_TOPUP_CALLBACK_SECRET`, then run `php artisan config:cache` and verify the resolved values.
4. Exercise a real callback through the production ingress for SMS top-up, hotspot, and platform-license payments before declaring Phase 2 live.
5. Keep the host scheduler running so `sms:reconcile-topups` settles stale pending top-ups.

Related code anchors: [VerifyMpesaCallback.php](../../../app/Http/Middleware/VerifyMpesaCallback.php), [SmsTopupService.php](../../../app/Modules/Outreach/Services/SmsTopupService.php), [PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php), [ReconcileSmsTopups.php](../../../app/Console/Commands/ReconcileSmsTopups.php), [config/services.php](../../../config/services.php).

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

## ELARA AI Invoice-Cycle Reconciliation (2026-12-03)

**Status:** Implemented locally; production reconciliation and migration rollout remain outstanding.

- Incremental allocations now use invoice-item history and legacy month metadata; pending invoices can receive AI true-up lines only while pending and unpaid, and tenant locking/one-cycle uniqueness protect cycle generation.
- The migration `2026_12_03_000001_add_unique_tenant_platform_invoice_cycle` preflights duplicate tenant/cycle records and throws an actionable error instead of merging or deleting invoices.
- `ai:reconcile-invoice-allocations` is dry-run-first and `--apply` only links unambiguous tenant/month legacy items.
- Uncached Gemini-backed suggestions reserve/finalize tenant usage; cache hits remain free. Platform M-Pesa callback settlement validates callback, request, and invoice totals using whole-KES rounding.
- Invoice list and HTML/PDF output expose allocated ELARA month, tokens/requests, and KES amount.

**Verification:** A focused metered-billing test and frontend build passed in the current workspace. The latest full focused suite was not rerun as requested. The 2026-12-03 uniqueness migration is present locally but not confirmed applied to runtime `alphaconnect`.

**Production rollout outstanding:** Back up the database; run the reconciliation command in dry-run mode; review every ambiguous/unmatched/duplicate-cycle record; resolve duplicates according to accounting policy; optionally apply safe legacy links; run `php artisan migrate --force`; re-run reconciliation; verify the unique index and migration ledger; and test exact/under/over/missing/duplicate M-Pesa callbacks without production processing.

**Code anchors:** [AiMeteredBillingService.php](../../../app/Services/AI/AiMeteredBillingService.php), [PlatformLicensingService.php](../../../app/Services/Licensing/PlatformLicensingService.php), [ReconcileAiInvoiceAllocations.php](../../../app/Console/Commands/ReconcileAiInvoiceAllocations.php), [2026_12_03_000001_add_unique_tenant_platform_invoice_cycle.php](../../../database/migrations/2026_12_03_000001_add_unique_tenant_platform_invoice_cycle.php), [PlatformBillingController.php](../../../app/Http/Controllers/PlatformBillingController.php).

---

## ELARA AI — Comprehensive Gap Analysis & Roadmap (2026-11-29)

> Status key: **Not Implemented** = gap confirmed, no code exists yet. **Partial** = some scaffolding exists but incomplete.

**Implementation update (2026-12-02):** The first ELARA correctness/security slice is implemented and covered by focused tests. Tenant-bound chat now uses the shared tenant credit/metering reservation path regardless of the metering toggle; no-tenant chat is rejected. Provider usage and completion metadata are authoritative for billing, partial streams release reservations, assistant persistence and usage finalization are transactional, conversation access is scoped by tenant and user, and chat/settings throttling and settings authorization are in place. The widget now requests JSON auth errors alongside SSE, rejects redirected/HTML responses, and removes partial assistant output after stream failure. The reported “could not answer at the moment” HTML response was reproduced as a 302 login redirect for `Accept: text/event-stream`; requesting `Accept: application/json, text/event-stream` returns a JSON 401 instead.

This update is a partial implementation, not closure of the 37-gap backlog. Focused verification on 2026-12-02 passed: `AiAssistantTest.php` (16 tests, 84 assertions), `AiMeteredBillingTest.php` (10 tests, 50 assertions), and `tests/Unit/Services/AI` (11 tests, 48 assertions); Vite production build passed. The new migration `2026_12_02_000001_create_ai_billing_reservations_and_audits_tables.php` must be applied to the actual runtime database before deployment. A local runtime error showed that the running `alphaconnect` database lacked `ai_usage_reservations` even though the test database had the table; verify the migration ledger and both tables against the exact runtime connection (host, port, and database), not only the CLI test database.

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

### Settings Feature Phase 0 — remaining

**Status:** Security and settings architecture work implemented in part; not complete.

The following items were identified during Phase 0 implementation and remain outstanding:

- **Dedicated tenant API-key reveal/revoke/rotate flow — Not Implemented**
  - Tenant API-key save/rename and rotate endpoints are protected by Settings authorization,
    and stored tenant API keys are excluded from normal `TenantApiKey` serialization.
  - The current regenerate UI/API flow does not yet provide a complete dedicated,
    reauthenticated reveal/revoke/rotate experience.
  - Required: add dedicated web-session-only reveal/rotate/revoke actions, reauthentication
    handling in the Inertia UI, masked key metadata, clear last-used/status information,
    and tests proving tenant API-key authentication cannot mutate settings or reveal keys.
- **SMS API-key label save behavior — Implemented in part**
  - Saving only the label is supported when the request omits `api_key`; the API controller
    renames the active key and returns non-secret metadata.
  - Required: align the Outreach Settings UI with this behavior, remove assumptions that
    every save request contains a key value, and verify password-confirmation UX for
    sensitive key actions.
- **Settings audit coverage — Implemented in part**
  - The general `settings_audit_logs` migration/model/service exists and ELARA/SMS settings
    have audit write paths for selected mutations.
  - Required: complete actor/before/after/outcome coverage for all sensitive settings
    resources and verify audit failures do not silently report successful writes.
- **Reauthentication and authentication-method tests — Not Complete**
  - Targeted ELARA owner/admin/viewer settings tests pass.
  - Required: focused tests for tenant isolation, tenant API-key settings mutation denial,
    stale/missing password confirmation, role matrix behavior, and secret absence from
    props, responses, logs, and audit payloads.
- **Broader ELARA regression suite — Not Green**
  - Targeted tenant Settings authorization tests pass (owner/admin allowed; viewer denied;
    pricing multiplier prohibited), but broader ELARA feature coverage has remaining failures:
    provider/chat requests returning HTTP 503 in tested chat scenarios and existing
    invoice-allocation assertions failing on the selected invoice IDs.
  - These failures must be triaged and resolved or documented as test/intent/environment
    findings before Phase 0 is considered complete; do not attribute them to Settings
    authorization without evidence.

### Settings Feature Phase 1 — test findings and remaining gaps

**Status:** Compatibility shell/navigation implemented in part and verified by focused tests;
one-loop independent review returned APPROVED after navigation repairs.

Focused Settings, Outreach SMS, and Technician feature tests passed: **37 tests,
223 assertions**. The production frontend build also passed. This evidence is limited to
the selected suites and does not establish whole-repository or broader ELARA health.

- **Frontend section/component navigation — Implemented in part**
  - Canonical Account and Appearance sections require same-component Inertia navigation to
    update local active-tab state correctly.
  - Focused server tests cover canonical routes and account/appearance rendering, but they
    do not replace browser/component interaction testing.
  - Remaining: add focused Vue/component or browser tests for tab clicks, state preservation,
    direct loads, browser back/forward behavior, and refresh behavior.
- **Settings navigation routes versus specialized workflows — Not Fully Unified**
  - Communications, Billing, Account, and ELARA have different compatibility behaviors:
    specialized module routes, central account/appearance sections, or honest unavailable
    redirects.
  - Remaining: document and test the permanent canonical destination for every section;
    avoid tab-only navigation that silently falls back to another section.
- **Outreach Settings route duplication — Repaired**
  - A duplicate `/outreach/settings` route previously shadowed the intended
    owner/admin Settings middleware.
  - The duplicate route was removed and the effective route now renders the specialized
    Outreach Settings page with owner/admin Settings access.
  - Remaining: keep route definitions consolidated and add route-middleware assertions to
    prevent route shadowing from recurring.
- **Outreach API-key reauthentication test setup — Repaired test intent**
  - API-key regeneration is protected by `password.confirm`; the previous feature test
    expected HTTP 200 without establishing recent password-confirmation state and received
    423.
  - The test now establishes `auth.password_confirmed_at` and passes.
  - Remaining: verify the actual password-confirmation UX and stale-confirmation behavior;
    do not rely only on session-state setup in tests.
- **Alias coverage — Implemented in part**
  - Legacy `tab=general` and `tab=account`, canonical section routes, organization/people
    aliases, and unknown-section behavior are covered in focused server tests.
  - Remaining: expand alias coverage for final redirect destinations and all documented
    legacy tabs, and assert that contextual links do not produce intermediate redirect loops.
- **Role-aware read-only Settings shell — Not Implemented**
  - Central Settings currently remains owner/admin administration.
  - Remaining: decide whether non-owner/non-admin roles receive an explicit read-only shell;
    if not, keep links hidden and document that Settings administration is owner/admin-only.
- **Browser navigation and search — Remaining verification**
  - Server tests do not verify mobile/collapsed Settings navigation, settings search,
    direct deep links, back/forward history, or same-component active-tab state in a browser.
  - Required: add browser/component coverage for these Phase 1 compatibility-shell behaviors.

### Independent codebase/execution review — Settings plans versus implementation

**Status:** Review findings documented; no implementation or AI Factory task-state changes
made in this review.

The following findings distinguish documentation, planned scope, and observed execution:

- **Consolidation completion claim — Needs Verification / Modify**
  - The central Settings page contains Organization/Workspace, Technician, Account, Appearance,
    Communications, ELARA, and Billing surfaces, but Communications and Billing are
    compatibility entries that route to their specialized module pages.
  - ELARA/AI deep links redirect to Workspace with an unavailable-editor notice.
  - This supports a compatibility shell and module-linked configuration, not full canonical
    centralization of every claimed consolidated phase. Completion wording in plans/tasks
    should distinguish “central shell/discoverability” from “central canonical editors.”
- **Organization route — No route-shadowing defect found**
  - `PATCH /settings/organization` is explicit and `GET /settings/{section}` is a wildcard
    for a different HTTP method.
  - `SettingsController::updateOrganization()` persists organization `name`, `email`, and
    `phone` and writes sanitized settings audit data.
  - `GET /settings/organization` aliases to canonical `workspace`; this naming behavior
    should be documented and tested, but it is not evidence of a route shadowing failure.
- **Profile implementation/tests — Implement**
  - `ProfileController::edit()` and update redirect legacy Profile behavior to
    `/settings?tab=account`.
  - The Breeze-style `ProfileTest.php` still expects the old `/profile` render/update/delete
    contract and creates users without tenant/membership/license setup.
  - A fresh relevant run returned **5 Profile failures / 23 passes / 181 assertions** across
    the filtered Settings, Outreach, and Profile selection. All five Profile failures received
    HTTP 403 under current tenant/license middleware rather than reaching their intended
    controller assertions.
  - Required: update Profile tests to tenant-aware fixtures or explicitly test intended
    tenant/license denial behavior, and assert central Account redirects. Do not remove
    production tenant/license middleware merely to satisfy tenantless tests.
- **Vue active-tab synchronization — Needs Verification**
  - Source code initializes `activeTab` from props and explicitly updates Account and
    Appearance in `switchTab()`, with Communications, AI, and Billing using specialized
    navigation.
  - Server tests cannot prove browser behavior for same-component Inertia navigation,
    refresh, and browser back/forward. Browser/component verification remains required.
- **Fresh test execution versus prior reported counts — Needs Verification**
  - A fresh command for `SettingsPhase1Test`, `OutreachSmsTest`, and `ProfileTest` returned
    **23 passed, 5 failed, 181 assertions**; Outreach and Settings tests passed in that
    command, while Profile tests failed.
  - Prior roadmap/factory references to 37 selected tests/223 assertions describe a broader
    selected run that included Technician tests and should not be used as the result of the
    smaller command above.
  - Persist command, timestamp, exit status, test database target, and exact suite
    composition with future run evidence.
- **Consolidation AI Factory task — Not Trustworthy**
  - `.ai-factory/tasks/2026-12-21-settings-consolidation/task.json` records `COMPLETED`, but
    the task folder contains only `task.json` in the reviewed snapshot and no run directory,
    state transition history, terminal log, or final report.
  - Its embedded findings include failing Outreach, Profile, and Hotspot tests.
  - Required: re-open/change its state to a truthful blocked/in-progress/failed status, or
    add a real run with persistent evidence and explicitly resolved/accepted failures.
- **Database claim — Needs Verification for test evidence**
  - `phpunit.xml` selects `alphaconnect_testing` and the settings audit migration/table was
    also verified in the real/default `alphaconnect` database.
  - Test evidence should record the actual process database, environment precedence, and
    isolation mechanism rather than inferring real-database use from a migration status
    check or test configuration.
- **Independent review format**
  - Findings above are a codebase/execution review, not approval of the consolidation task.
  - No repository implementation, migration, test, or AI Factory task-state change was made
    as part of this documentation-only review.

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

28. **AI logs are split between the dedicated billing channel and the default log — Partial**
    - ELARA billing, metering, and platform licensing logs use the `platform_licensing_ai_billing` monthly channel with ANSI-red errors.
    - Remaining: `GeminiProvider` warnings (non-200 responses and request failures) still use the default `single` channel. Route the remaining AI-service logs through the dedicated channel, or add a structured JSON formatter if log aggregation requires it.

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

**Summary:** 37 open gaps documented across 7 categories; gap numbers are retained for stable references (resolved entry 12 was removed). Gaps 11, 13, 18, and 20–22 now have implementation in part or are implemented as noted above. Outstanding high-priority work is per-user spend caps (14), durable threshold alerts (15), billing-status session-expiry UX (20), runtime migration/deployment parity (11), and stream persistence-failure coverage (13). Medium and future work remains in prompt/context (7–10), spend/admin reporting (19, 24–28), history restore and feedback (29–31), and optional provider/model/FX improvements (35–38).

---

## ELARA AI — Gemini Model Configuration (2026-12-03)

> **Status: Implemented and active locally; primary updated 2026-12-15.** ELARA uses `gemini-3.5-flash-lite` as primary and `gemini-flash-lite-latest` as the automatic fallback alias. `gemini-2.5-flash-lite` returns HTTP 404 ("no longer available to new users") and was removed as the primary.

### Configured Model Chain

| Model ID | Role | Standard paid rate per 1M tokens |
|---|---|---|
| `gemini-3.5-flash-lite` | Primary | $0.30 input / $2.50 output |
| `gemini-flash-lite-latest` | Fallback alias (currently resolves to `gemini-3.5-flash-lite`) | Rate of the served model |

`gemini-2.5-flash-lite` is retained only for historical usage pricing. Live probe on 2026-12-15: `gemini-3.5-flash-lite` returned HTTP 200 and a `sms_balance` function call.

### Runtime and Billing Behavior

- Active `.env` and Laravel runtime configuration resolve the primary to `gemini-3.5-flash-lite` and the fallback to `gemini-flash-lite-latest`.
- `config/services.php`, `.env.example`, `config/ai.php`, provider defaults, conversation defaults, and metered-billing pricing are aligned to these stable model IDs.
- Regular and streamed provider calls use the same de-duplicated model order.
- Streaming reports the model that actually produced content, and chat/conversation metadata records the serving model rather than assuming the primary.
- Billing looks up each serving model in `config/ai.php`; it does not guess a rate from dot-separated config paths.
- Google's free-tier access and limits remain separate from ELARA's tenant free credits and metered-billing policy.

### Configuration and Deployment

`.env.example` documents:
```env
GEMINI_MODEL=gemini-3.5-flash-lite
GEMINI_FALLBACK_MODELS=gemini-flash-lite-latest
```

Before deployment: verify deployment secrets and cached configuration do not retain an older model chain, refresh `php artisan config:cache`, and confirm the configured API key can use or reach the primary/fallback models in a non-production smoke test. Do not copy model credentials into frontend configuration.

### Verification

- Runtime configuration was checked with `php artisan tinker`; it resolved the primary and sole fallback model chain as documented above.
- Unit and feature tests cover fallback order, stream attribution, and per-model metered cost in `GeminiProviderTest.php`, `AiMeteredBillingServiceTest.php`, `AiAssistantTest.php`, and `AiMeteredBillingTest.php`.
- The latest focused metered-billing test and frontend build passed in the current workspace.
- A live Gemini model-availability smoke test remains outstanding; provider eligibility cannot be inferred from configuration or unit tests alone.

---

## ELARA & Tenant Financial Integrity / Profitability (2026-12-03)

**Status:** Audit completed; implementation outstanding. The former P0 #2 (direct/cash/card/bank settlement locking and duplicate-payment prevention) has since been implemented and removed from this list.

---

## M-Pesa Callback & SMS Top-Up Security — Remaining Gaps (2026-12-08)

**Status:** Core SMS top-up & hotspot callback hardening implemented ([sms-topup-callback-security-plan.md](./sms-topup-callback-security-plan.md)); the following items remain partial or outstanding:

1. **IP Allowlist is inactive in `local` (`.env`):**
   - [services.php](../../../config/services.php#L55-L59) only defaults `callback_ips` to Safaricom's 12 gateway IPs when `APP_ENV=production`.
   - Because `.env` has `APP_ENV=local` and `MPESA_CALLBACK_IPS` is not set in `.env`, `VerifyMpesaCallback` currently skips the IP check in local/ngrok testing (only `?k=<secret>` is enforced).
2. **`TrustProxies` not verified for production proxies:**
   - `VerifyMpesaCallback` relies on `$request->ip()`. Behind Nginx/Cloudflare/ngrok, `TrustProxies` must be configured so `$request->ip()` resolves to Safaricom's egress IP rather than the proxy IP.
3. **`sms:reconcile-topups` has no automated test & needs scheduler:**
   - [ReconcileSmsTopups.php](../../../app/Console/Commands/ReconcileSmsTopups.php) is scheduled in [console.php](../../../routes/console.php#L27-L28), but has no dedicated feature test, and on Windows/XAMPP it will only run automatically if `php artisan schedule:run` is registered in Task Scheduler.
4. **`PlatformLicensingService::handleMpesaCallback()` (adjacent route):**
   - `/payment/callback/mpesa` now has `VerifyMpesaCallback` and `DarajaClient` appends `?k=`, but `PlatformLicensingService::handleMpesaCallback()` still lacks a duplicate `mpesa_receipt_number` check and `queryStkPush()` verification.
5. **Other unauthenticated public webhook routes & plaintext keys:**
   - `POST /api/outreach/dlr` (TalkSasa DLR) and `POST /api/routers/provision/callback` + `POST /api/routers/heartbeat` ([routes/api.php](../../../routes/api.php#L105-L116)) still lack caller authentication.
   - `TenantApiKey` ([TenantApiKey.php](../../../app/Models/TenantApiKey.php)) still stores/compares `api_key` in plaintext.

### HotSpot STK Settlement Recovery & Late Callbacks (2026-12-25)

**Status:** Implementation outstanding. Current code verifies a received successful HotSpot callback with `queryStkPush()`, and portal polling can reprocess a callback payload already saved after an inconclusive query. It does not recover an STK attempt when the callback never arrives: the HotSpot branch in `hotspot:reconcile` is explicitly not implemented, and polling has no callback payload to replay. A locally failed or cancelled transaction is treated as finalized, so a later successful callback is ignored. The callback controller also acknowledges processing exceptions; if the payload was not persisted before the exception, provider redelivery is not a dependable recovery mechanism.

**Required work:**

1. **Make callback receipt durable before acknowledgment.** Store each inbound callback in an idempotent inbox keyed by provider checkout/request identity, then acknowledge only after the inbox write commits. Process inbox records with retryable, idempotent settlement; alert on records that remain unprocessed. Do not log raw callback payloads or personal data.
2. **Implement scheduled reconciliation for pending/unknown HotSpot attempts.** Query stale attempts that have a CheckoutRequestID using bounded batches, a minimum age/grace period, overlap protection, and backoff/rate limits. Keep processing, timeout, transport-error, and inconclusive results in a recoverable state; mark failed only after an authoritative terminal failure.
3. **Do not settle from insufficient STK Query data.** The current ledger validation requires the provider receipt and amount from callback metadata. Do not fabricate these fields or provision access based on a query result that cannot substantiate them. Use a provider transaction lookup that returns the required authoritative details, or create an operator reconciliation path for query-confirmed payments awaiting receipt/amount evidence.
4. **Support verified late success.** Separate “customer stopped waiting/local timeout” from definitive provider failure. A late successful callback must be correlated to its exact attempt, validated, and settled once even if the local attempt timed out; apply an explicit policy for access provisioning versus refund/operator review when the customer has already made another purchase. Keep payment settlement distinct from retryable RADIUS activation.
5. **Define stale-attempt operations.** Set an explicit pending-attempt retention/escalation policy, report attempts without a checkout ID or with unresolved provider outcomes, and verify the host scheduler is actually running in each deployment environment.

**Acceptance tests:** cover no callback with STK Query success/inconclusive/terminal failure; late success after local timeout/cancellation; duplicate and concurrent callbacks/reconciliation; crash after callback inbox persistence; unavailable Daraja/database/RADIUS; duplicate receipt; and proof that no access is granted without authoritative payment evidence. Verify every settled transaction creates at most one payment ledger entry and one entitlement.

**Code anchors:** [PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php), [CallbackController.php](../../../app/Http/Controllers/Payment/CallbackController.php), [PaymentController.php](../../../app/Http/Controllers/Hotspot/PaymentController.php), [ReconcileHotspotAccess.php](../../../app/Console/Commands/ReconcileHotspotAccess.php), [routes/console.php](../../../routes/console.php).

The 2026-12-03 audit identified strong ELARA billing foundations plus the following profitability-critical gaps:

### P0 — Financial Correctness

1. Platform invoices overload `base_amount_usd` with ELARA usage USD; license/base USD, AI USD, and KES totals must be modeled separately.
2. Platform invoices/payments lack partial, overpayment, refund, reversal, credit-note, and AR-aging semantics.
3. Invoice totals are not proven equal to authoritative item sums in a database/service invariant.
4. M-Pesa callback amount reconciliation exists, but missed STK callbacks and operator settlement reconciliation remain incomplete; see the HotSpot STK Settlement Recovery & Late Callbacks section above for the HotSpot implementation work.
5. `ai_billing_setting_audits` exists, but tenant-setting mutations do not have a confirmed before/after/actor audit write path.
6. AI allocations mix cumulative KES/request FX and rounding evidence without a complete request-level provider-cost ledger.
7. No financial reconciliation report proves invoice, cash collection, refunds, provider cost, and outstanding receivable agree.

### P1 — Startup Profitability KPIs

Required next reporting controls:

- Request-level ELARA provider cost, model, tokens, FX, multiplier, free/metered tier, reservation, tenant, user, month, and allocation.
- Tenant-month AI billed revenue, provider cost, free-credit cost, gross profit, gross margin, cost/query, and cost/1K tokens.
- Platform MRR/ARR, gross/net revenue, collections, accounts receivable, refund reversals, active/paying tenant counts, ARPU, LTV, CAC/payback, churn, MRR churn, and net revenue retention.
- A super-admin tenant profitability view that identifies negative-margin tenants and isolates provider, FX, free-credit, payment-fee, and service-mix cost drivers.
- Per-user usage/caps, durable 80% threshold alerts, and platform AR aging/dunning with an operator reconciliation queue.

Canonical audit: [ELARA AI & Tenant Platform Financial Integrity Audit](elara_financial_integrity_and_tenant_profitability_audit.md).

**Implementation order:** split invoice USD/KES models → complete callback and missed-STK settlement idempotency → add request-level provider-cost ledger → report AI margin/free-cost leakage → add AR/dunning/refunds → add MRR/ARR/LTV/CAC/churn/unit economics → add setting/threshold auditing.

**Acceptance gate:** before paid scale, invoice totals must equal line items, one pending invoice cannot be paid twice, every ELARA provider-backed request must reconcile to cost/tier/reservation, billed revenue must reconcile to collected cash and provider cost, and super-admin reporting must expose negative-margin tenants.

---

## ELARA Tool-Calling Capability Inventory (2026-12-13)

**Status:** Inventory complete; tool calling is not implemented. This section records which existing AlphaConnect operations can become ELARA "tools" (Gemini function calls), which need a service extraction first, which do not exist, and which must never be exposed to an agent. It extends gap 9 (live data injection) in the 2026-11-29 ELARA gap analysis.

**Current state:** [GeminiProvider.php](../../../app/Services/AI/GeminiProvider.php) `requestPayload()` sends a single text part; there is no `tools` / `functionDeclarations` request support and no `functionCall` parsing. [AIPromptBuilder.php](../../../app/Services/AI/AIPromptBuilder.php) injects documentation only. [AIChatService.php](../../../app/Services/AI/AIChatService.php) has no tool loop. No `ai_tool_calls` table, confirmation endpoint, or action audit exists.

**Status key:**
- **Ready** — a service/repository method exists and can be invoked with the actor's tenant injected.
- **Wrap** — the operation exists but is implemented in a controller/closure, lacks tenant filtering, or returns Inertia; extract a service or thin wrapper first.
- **Missing** — no service or query exists.
- **Blocked** — demo, operator-only, platform-finance, self-modifying, or otherwise unsafe to expose.

### A. Ready tool calls (service-ready)

These are safe to register once the function-calling layer exists. Risk tier governs confirmation: R0 read, R2 reversible write, R3 money/external side effect, R4 destructive/infra.

| Category | Tool | Backing implementation | Tier |
|---|---|---|---|
| Insights | `revenue_report` | `RevenueAnalyticsService::getCommercialKpis/getPaymentsTrend/getRevenueMix/getPaymentMethods` | R0 |
| Insights | `top_performers` | `RevenueAnalyticsService::getTopPackages/getTopCustomers` | R0 |
| Insights | `network_telemetry` | `NetworkTelemetryService` (`getOnlineNow`, `getBandwidthDistribution`, `getUsageByPlan`, `getTopTalkers`, `getTrafficHeatmap`, `getActiveSessionsTrend`, `getDataUsageTrend`) | R0 |
| Insights | `router_performance` | `RouterPerformanceService::getPerformanceTable` | R0 |
| Insights | `router_health` | `RouterHealthService::evaluateHealth` | R0 |
| Insights | `customer_analytics` | `CustomerChurnService`, `CustomerGrowthService`, `CustomerRetentionService`, `CustomerActivityService` | R0 |
| Insights | `insights_targets` | `InsightsTargetService::getTargets` | R0 |
| Subscribers | `create_subscriber` | `CustomerService::createCustomer` (creates invoice and may send SMS) | R3 |
| Subscribers | `update_subscriber` | `CustomerService::updateCustomer` | R2 |
| Subscribers | `set_subscriber_status` | `CustomerService::updateStatus` | R2 |
| Subscribers | `delete_subscriber` | `CustomerService::deleteCustomer` | R4 |
| Subscribers | `send_subscriber_sms` | `SmsSendService::sendSingle` | R3 |
| PPPoE | `list_pppoe_services` | `PPPoESubscriberRepository::getAll` | R0 |
| PPPoE | `find_pppoe_service` | `PPPoESubscriberRepository::getByUsername` | R0 |
| PPPoE | `list_pppoe_sessions` | `PPPoESessionRepository::getActiveSessions(..., tenantId)` | R0 |
| PPPoE | `pppoe_usage` | `PPPoESessionRepository::getSubscriberUsage` after an authorized tenant lookup | R0 |
| PPPoE | `suspend_pppoe` | `PPPoESubscriberRepository::suspend` | R3 |
| PPPoE | `reactivate_pppoe` | `PPPoESubscriberRepository::reactivate` | R3 |
| PPPoE | `terminate_pppoe` | `PPPoESubscriberRepository::terminate` | R4 |
| Hotspot | `list_hotspot_sessions` | `HotspotSessionService::list` | R0 |
| Hotspot | `terminate_hotspot_session` | `HotspotSessionService::disconnect` | R4 |
| Hotspot | `extend_voucher` | `HotspotVoucherService::extend` | R3 |
| Hotspot | `delete_voucher` | `HotspotVoucherService::remove` | R4 |
| Hotspot | `redeem_voucher` | `VoucherRedemptionService::redeem` | R2 |
| Hotspot | `notify_expired_access` | `HotspotExpirySmsService::notify` (single access) | R3 |
| SMS | `sms_balance` | `SmsWalletService::getBalance` | R0 |
| SMS | `sms_quote` | `SmsPricingService::calculateSmsCost/calculateSegments` | R0 |
| SMS | `send_sms` | `SmsSendService::sendSingle` | R3 |
| SMS | `send_bulk_sms` | `SmsSendService::sendBulk` (synchronous loop; cap required) | R3 |
| AI billing | `ai_billing_status` | `AiMeteredBillingService::getBillingStatus` | R0 |
| Network | `generate_router_script` | `RouterProvisioningService::generateScript/getCliCommands` | R4 |
| Network | `provision_router` | `RouterProvisioningService::generateToken` | R4 |
| Settings | `save_insights_targets` | `InsightsTargetService::saveTargets` | R2 |

### B. Operations requiring a wrapper or service extraction

| Category | Candidate tool | Existing code | What is missing before tool use | Tier |
|---|---|---|---|---|
| Search | `global_search` | `GlobalSearchController::__invoke` | Controller-only query logic; extract a read service that accepts a tenant ID. | R0 |
| Subscribers | `list_subscribers` | `CustomerRepository::getAllPaginated` | Repository has no tenant parameter and relies on `BelongsToTenant`, which does not apply on dashboard/API routes because `TenantContext` is only set by `tenant.resolve`. | R0 |
| Subscribers | `subscriber_counts` | `CustomerRepository::getCountsByStatus` | Same tenant-parameter gap. | R0 |
| Subscribers | `subscriber_profile` | `CustomerRepository::findWithFullProfile` | No tenant check; tool must verify `customer.tenant_id`. | R0 |
| Subscribers | `add_subscriber_note` | `CustomerController::storeNote` | Inline `CustomerNote` creation; extract to a subscriber service. | R1 |
| Subscribers | `extend_subscriber_validity` | `CustomerController::extendValidity` | Subscription math is inline; extract and make tenant-aware. | R3 |
| Subscribers | `change_subscriber_package` | `CustomerController::changePackage` | Inline; `exists:plans,id` is unscoped; RADIUS sync is best-effort. Extract and tenant-scope the plan lookup. | R3 |
| Subscribers | `compensate_subscribers` | `CustomerController::compensate` | Inline bulk mutation with no per-run cap; extract with audience preview and limits. | R3 |
| PPPoE | `find_pppoe_service_by_id` | `PPPoESubscriberRepository::getById` | No tenant parameter; prefer `getByUsername` or add a tenant-checked lookup. | R0 |
| PPPoE | `pppoe_session_metrics` | `PPPoESessionRepository::getSessionMetrics` | Global RADIUS query with no tenant filter; add a tenant-aware variant or do not expose. | R0 |
| PPPoE | `search_pppoe_sessions` | `PPPoESessionRepository::searchSessions` | Global RADIUS query; add tenant filtering. | R0 |
| PPPoE | `terminated_sessions` | `PPPoESessionRepository::getTerminatedSessions` | Global RADIUS query; add tenant filtering. | R0 |
| PPPoE | `terminate_pppoe_session` | `ActiveSessionsController::terminatePPPoE` | Orchestration lives in the controller (radius lookup, identity resolution, RouterOS disconnect); extract to a service. | R4 |
| Hotspot | `list_vouchers` | `VoucherController::index` | Query logic is in the controller; extract a voucher query service. | R0 |
| Hotspot | `voucher_counts` | `VoucherController::index` | Same. | R0 |
| Hotspot | `generate_voucher` | `VoucherController::generate` | Single-voucher creation, code collision loop, SMS dispatch, and provisioning are inline. Extract `VoucherGenerationService::generateMany` for batch use. | R3 |
| SMS | `sms_history` | `SmsApiController::history` | Query logic is in the controller; tenant fallback uses `Tenant::value('id')`. Extract a tenant-scoped history service. | R0 |
| SMS | `send_sms_campaign` | `SmsSendService::sendBulk` | No campaign record, status, queueing, or per-run cap; the loop sends synchronously. | R3 |
| Support | `list_tickets` / `ticket_counts` | `SupportTicketController::index` | Controller-only aggregation; tenant fallback uses `Tenant::first()`. Extract a support query service. | R0 |
| Support | `create_ticket` | `SupportTicketController::store` | Inline creation plus notification dispatch; extract. | R2 |
| Support | `assign_ticket` | `SupportTicketController::assign` | Inline assignment plus notification; extract. | R2 |
| Support | `reply_ticket` | `SupportTicketController::reply` | Inline reply creation; extract. | R2 |
| Support | `update_ticket_status` | `SupportTicketController::updateStatus` | Inline mutation; extract. | R2 |
| Support | `delete_ticket` | `SupportTicketController::destroy` | Inline deletion with tenant check; extract. | R4 |
| Network | `list_routers` | `RouterController::index` | Controller query; `Router` has `BelongsToTenant` but no active `TenantContext` on dashboard/API. | R0 |
| Network | `router_detail` | `RouterController::show` | Inline live RouterOS calls (`getSystemResource`, interfaces, sessions) that can throw; wrap with timeout/failure results. | R0 |
| Network | `router_events` | `Router->events()` in `RouterController::show` | Simple relationship read; wrapper only. | R0 |
| Network | `list_equipment` / `create_equipment` / `update_equipment` / `delete_equipment` | `EquipmentController` | `EquipmentInventory` does not use `BelongsToTenant`; every query must filter `tenant_id` explicitly. | R0/R2/R4 |
| Network | `list_hotspot_sites` / `create_hotspot_site` / `update_hotspot_site` / `delete_hotspot_site` | `HotspotSiteController` | Controller validation and Inertia responses; extract services. | R0/R3/R4 |
| Network | `update_hotspot_theme` / `sync_theme_packages` / `apply_theme` | `HotspotThemeController`, `HotspotPreviewController::applyThemeToSite` | Controller/file operations; extract and gate to owner/admin. | R3 |
| Billing | `billing_dashboard` | `BillingController::buildDashboardPayload` | Protected method; extract a dashboard summary service. | R0 |
| Billing | `list_invoices` / `invoice_detail` | `InvoiceController`, `Invoice` model | Controller/Inertia; add tenant-scoped read service. | R0 |
| Billing | `list_expenses` | `ExpenseController::index` | Controller query; extract. | R0 |
| Billing | `platform_invoice_status` | `PlatformInvoice`, `PlatformBillingController` | Read-only status can be exposed; `PlatformInvoice` has no `BelongsToTenant` trait, so filter explicitly. | R0 |
| Sales | `list_leads` / `create_lead` / `update_lead` | `LeadController` | Inline CRUD; extract. | R0/R2 |
| Sales | `convert_lead` | `LeadController::convert` | Creates `Customer` directly, bypassing `CustomerService` (no invoice, no SMS notification); use the service before exposing. | R3 |
| Sales | `delete_lead` | `LeadController::destroy` | Inline; extract. | R4 |
| Packages | `list_packages` / `create_package` / `update_package` / `duplicate_package` / `toggle_package_visibility` / `delete_package` | `PackageController` | Controller CRUD with Inertia responses; `Plan` has `BelongsToTenant` but no active `TenantContext`. Extract. | R0/R2/R3/R4 |
| Settings | `list_technicians` / `create_technician` / `update_technician` / `toggle_technician` / `delete_technician` | `TechnicianController` | Tenant fallback uses `Tenant::first()`; must require a resolved tenant. | R0/R2/R4 |
| Onboarding | `retry_onboarding` | `TenantOnboardingController::retry` | Controller-owned retry flow with throttling; expose only to owner. | R3 |
| Docs | `sync_docs` | `DocScraperController::sync` | Mutates ELARA's own knowledge base; owner/admin only, confirm. | R2 |

### C. Missing services or data structures

1. **Hotspot expiry audience query — Missing.** No query returns "users whose hotspot expires in N days". `HotspotExpirySmsService::notify()` only handles one already-expired `HotspotAccess` and is called from `AccessExpiryService`. Add `HotspotAudienceService::expiring(windowDays, siteId)` returning deduplicated phone/customer rows plus counts.
2. **Batch voucher generation — Missing.** `VoucherController::generate()` creates exactly one voucher. Add `VoucherGenerationService::generateMany(tenant, plan, quantity, options)` with a per-run cap, unique-code retry, and provisioning dispatch.
3. **SMS campaign entity — Missing.** `SmsSendService::sendBulk()` is a synchronous loop with no campaign record, progress, or cancellation. Add a campaign/job model if agents are expected to run bulk outreach.
4. **Action/audit table — Missing.** No `ai_tool_calls` (or equivalent) table for tool name, args, preview, result, status, actor, tenant, idempotency key, and confirmation timestamps.
5. **Confirmation workflow — Missing.** No stored proposal, nonce, expiry, or `POST /api/ai/actions/{id}/confirm` endpoint.
6. **Scheduled/proactive agents — Missing.** No `agent_tasks` model, approval inbox, or safe-mode policy for running without a chat turn.
7. **Function-calling provider support — Missing.** `GeminiProvider` has no tool declarations, `functionCall` parsing, multi-turn `contents` (user/model/functionResponse), or tool-aware token accounting.
8. **Conversation history injection — Missing.** Covered by gap 7; required for follow-ups like "make it 20 instead".
9. **Usage accumulation across planner turns — Missing.** `AIController` reserves once and finalizes once with a single provider result; a tool loop makes multiple provider calls and would be under-billed without an accumulator.
10. **Per-tool caps and rate limits — Missing.** No config for max quantities, max recipients, daily spend, or tool-call count per conversation.

### D. Blocked operations (do not expose)

| Operation | Location | Reason |
|---|---|---|
| `pay_invoice` / demo payment | `InvoiceController::payDemo`, `PaymentSettlementController::payDemo` | Simulated payment flow; financial state must not be driven by an LLM, even with confirmation. |
| SMS wallet top-up | `SmsApiController::topup` | Initiates a real M-Pesa STK push; use the existing UI flow only. |
| Award SMS units | `SmsApiController::awardUnits` | Platform-operator-only (`EnsurePlatformOperator`). |
| Platform invoice payment / AI quote | `PlatformBillingController::pay`, `aiQuote` | SaaS-level money movement and invoice state. |
| Router simulation | `RouterController::simulate` | Writes fake heartbeat/disconnect data; not a real operational action. |
| Update ELARA tenant settings | `AIController::updateTenantSettings` | Lets the agent change its own budget, credits, or metering state. Owner/admin UI only. |
| Any super-admin/operator route | `EnsurePlatformOperator` group | Not tenant-scoped. |

### E. Required foundation and guardrails

1. **Actor context, not model args.** Resolve `user_id`, `tenant_id`, role, license state, locale, and `now()` server-side. Never accept a tenant ID from tool arguments.
2. **Explicit tenant filters.** `TenantContext` is only set inside the `tenant.resolve` subdomain group ([routes/web.php](../../../routes/web.php)); it is not set on `/dashboard` or `/api`. `BelongsToTenant` global scopes will not protect tool queries there.
3. **Remove unsafe controller fallbacks before reuse.** `VoucherController::tenantId()` falls back to `Tenant::query()->value('id')`, `SmsApiController::getTenantId()` to `Tenant::value('id')`, and `SupportTicketController` / `TechnicianController` to `Tenant::first()`. Tools must fail instead of selecting the first tenant.
4. **Fix `ExpenseController::store`.** It currently writes `tenant_id = 1`; do not expose expense writes until it uses the resolved tenant.
5. **Risk-tiered confirmation.** R0 auto; R1/R2 per tenant policy; R3 always preview + confirm with cost/impact; R4 confirm plus typed phrase or second approver, off by default.
6. **Idempotency.** Store validated arguments server-side; confirm consumes a single-use action ID, never re-submitted model arguments.
7. **Queue R3 side effects.** Create SMS requests and dispatch `SendSmsJob`; return "queued", never "sent". Cap recipients and vouchers per run.
8. **Audit everything.** Persist proposal, confirmation, execution result, actor, tenant, and idempotency key in `ai_tool_calls`; attach tool results to `ai_messages.metadata`.
9. **Tool-loop billing.** Accumulate prompt/completion tokens across planner and tool turns and finalize the reservation once.
10. **Provider support check.** Confirmed 2026-12-15: `gemini-3.5-flash-lite` returns HTTP 200 and emits `functionCall` for a declared tool. `gemini-2.5-flash-lite` is retired (HTTP 404).

### F. Recommended implementation order

1. **Foundation:** tool contract/registry/runner, actor context, `ai_tool_calls` migration, provider function calling, usage accumulator, non-streaming agent endpoint.
2. **R0 read tools:** the ready read set in section A plus `global_search`, subscriber lists, ticket lists, invoice lists, router detail, SMS history, session metrics (after tenant filters).
3. **Service extraction:** subscribers, tickets, vouchers, PPPoE session termination, themes, packages, technicians.
4. **R2 writes:** notes, ticket create/assign/reply/status, lead updates, insights targets.
5. **R3 money writes:** subscriber SMS, SMS campaigns, voucher generation, package changes, validity extension/compensation, with previews, caps, and queueing.
6. **R4 and proactive:** router provisioning, deletions, session termination, scheduled agents with an approval inbox.

### G. Acceptance tests

- Every R0 tool rejects cross-tenant IDs and returns 404/403 without leaking counts or names.
- A tool cannot be invoked without a resolved tenant; no `Tenant::first()` path is reachable.
- R3 tools produce a preview and write nothing before confirmation.
- Duplicate confirmation executes once; expired or foreign action IDs are rejected.
- Role matrix enforced: R0/R1 any active member, R2 owner/admin, R3 owner/admin, R4 owner only.
- Expired license and empty SMS wallet block execution at confirm time.
- Tool results are audited and billing reconciles total provider tokens across the loop.

## Go RouterOS Fleet Poller (2026-12-19)

**Status:** initial implementation present; production-readiness, load
validation and deployment/configuration parity remain open.

This is a separate Go sidecar, not an official “Laravel Go” runtime and not
Goravel. Goravel is a third-party Go framework inspired by Laravel and a
separate application ecosystem. Laravel Octane's Go-written application
servers run Laravel/PHP; they do not convert this repository to Go.

The selected architecture is network transport and protocol fan-out in Go,
with Laravel remaining authoritative for tenant, router and health domain
state. The Go process must not receive unrestricted Laravel database
credentials or become an independent source of truth.

### Implemented components

- Go module: [services/router-poller](../../../services/router-poller/)
- Entrypoint: [main.go](../../../services/router-poller/cmd/poller/main.go)
- Poll loop/concurrency: [pool.go](../../../services/router-poller/internal/poller/pool.go)
- Laravel HTTP client: [client.go](../../../services/router-poller/internal/laravel/client.go)
- RouterOS probe: [probe.go](../../../services/router-poller/internal/routeros/probe.go)
- Configuration: [config.go](../../../services/router-poller/internal/config/config.go)
- Example environment: [.env.example](../../../services/router-poller/.env.example)
- systemd unit: [alphaconnect-poller.service](../../../deploy/systemd/alphaconnect-poller.service)

The poller:

1. fetches active, non-simulated RouterOS targets from Laravel;
2. probes targets concurrently with bounded worker concurrency;
3. collects system resources and active PPPoE/hotspot counts;
4. POSTs normalized heartbeat payloads to Laravel;
5. retries heartbeat POSTs once for transient I/O failures or 5xx responses;
6. runs immediately, then on a configured interval.

The Go process uses `ROUTEROS_POLLER_TOKEN`, Laravel base URL, poll interval,
worker concurrency and dial/read/HTTP timeout settings. The systemd unit
runs a Linux binary as the `alphaconnect` user and uses a `128M` memory limit.

### Authentication changes

[VerifyPollerToken.php](../../../app/Http/Middleware/VerifyPollerToken.php)
requires a shared bearer token for internal poll-target discovery.
[RouterProvisioningController.php](../../../app/Modules/Network/Controllers/RouterProvisioningController.php)
implements two accepted heartbeat identities:

- Go/sidecar identity: `Authorization: Bearer <ROUTEROS_POLLER_TOKEN>`;
- RouterOS scheduler identity: `token` in the payload matching the router's
  stored `tunnel_password`.

Both poll-target discovery and heartbeat require authentication. Heartbeat
payloads are validated and the router must exist before the health service
updates telemetry.

The Go client sends the shared bearer token to both poll-target discovery and
heartbeat POSTs. Provisioned RouterOS scripts continue to support the
router-specific scheduler heartbeat contract.

### Laravel API and health boundaries

The Laravel internal target endpoint is
`GET /api/internal/routers/poll-targets`, protected by
`VerifyPollerToken`. It returns non-simulated, non-disabled routers with a
usable host and API credentials. Target credentials are intentionally returned
only across this authenticated internal boundary.

`POST /api/routers/heartbeat` accepts:

- Go poller bearer authentication; or
- a router scheduler token.

Laravel remains responsible for payload validation, router lookup,
heartbeat-to-health translation and persistence. The health service handles
`ok`, `unreachable` and `auth_failed` probe states and updates the existing
router health/telemetry fields.

The implementation covers both sidecar-generated and RouterOS-scheduler
telemetry. Laravel must not use the poller to bypass tenant/router/domain
authorization or become a blind “write any router ID” endpoint.

### Security and operational status

Implemented:

- shared poller bearer token required for target discovery;
- heartbeat dual authentication;
- unauthenticated heartbeat and target-discovery rejection;
- RouterOS `count-only` live session probes;
- bounded Go dial/read/HTTP contexts;
- bounded heartbeat retry;
- systemd restart policy and memory limit;
- focused Laravel tests for target filtering, authentication and heartbeat
  success/failure.

Not yet verified or complete:

- production `.env` contains the same strong shared token in Laravel and Go;
- Laravel and Go system clocks/deployment hosts have a stable time and DNS
  setup;
- target credentials are encrypted/protected as required and
  poll-target responses are network-restricted;
- heartbeat and poll-target endpoints are protected from proxy exposure and
  abuse/rate limiting as appropriate;
- poller TLS, Laravel URL and reverse-proxy behavior are tested;
- Go module tests/build and Laravel focused tests pass in the target
  environment;
- concurrency, timeout and poll interval are tuned from real router counts;
- duplicate/out-of-order heartbeat behavior is tested under retries;
- poller observability, health/metrics and alerting are deployed;
- credentials and secrets have rotation procedures;
- poll-target and heartbeat audit requirements are accepted;
- direct poller database access is explicitly excluded.

### Remaining architecture decisions

- A poller shared bearer token is suitable as an initial single-service
  secret, but a stronger per-poller identity or mTLS/rotation design may be
  required for multiple deployments.
- Poll-target inventory currently crosses the internal boundary with RouterOS
  credentials. Confirm that this endpoint is reachable only by trusted
  infrastructure and consider a signed/short-lived target contract.
- The Go probe currently fetches counts and resources. Expanding to RouterOS
  writes should require a separate authorization/operation contract.
- Shadow mode should compare Go telemetry with the existing PHP/RouterOS
  checks before relying on it as the health source.
- The implementation does not yet establish that a Go sidecar is cheaper or
  faster than Laravel for every deployment. Baseline poll wall time,
  PHP-FPM saturation and failure/retry behavior before finalizing a rollout.

### Other Go sidecar candidates

The RouterOS poller is the implemented first sidecar. SMS callback ingress,
RADIUS/CoA, captive-portal edge and CPU-heavy analytics/voucher work remain
conditional candidates:

- SMS callbacks: normalize/provider ingress only; Laravel retains wallet,
  pricing and database authority.
- RADIUS/CoA: evaluate for measured protocol throughput or latency needs.
- Captive portal: evaluate for measured burst/load limits, not as an early
  duplicate of Laravel authentication/payment/session rules.
- Analytics/vouchers: remain in Laravel until SQL/index/batch profiling proves
  a Go kernel is necessary.

### Rollout checklist

1. Set one strong `ROUTEROS_POLLER_TOKEN` in Laravel and Go `.env`.
2. Build and test `router-poller` for the production OS/architecture.
3. Restrict internal API routing to trusted poller hosts/network paths.
4. Run Laravel and Go tests in deployment-like configuration.
5. Deploy with Go target discovery/heartbeat disabled or shadowed initially.
6. Compare Go and existing telemetry/health results.
7. Enable scheduled polling and tune concurrency/timeouts.
8. Add metrics/alerts and document restart, secret rotation and rollback.
9. Reassess direct Laravel/Go traffic and later sidecar candidates.


---

## Settings Consolidation Review & Remaining Gaps (2026-12-21)

### Executed Phases
- **Phase 2 (Organization & Support Staff):** Added `PATCH /settings/organization` (`settings.organization.update`) with `settings.access:owner,admin`, `SettingsAuditService` logging, and editable Organization form in `Settings/Index.vue`.
- **Phase 3 (Communications & ELARA AI):** Consolidated SMS settings, masked API key management, wallet summary, and ELARA AI budget/metered controls into `SettingsController` and `Settings/Index.vue`; `/outreach/settings` redirects to `/settings?tab=communications`.
- **Phase 4 (Account & Security):** Consolidated personal profile, password update, and account deletion into `/settings?tab=account`; `/profile` redirects to `/settings?tab=account`.
- **Phase 5 (Billing & Operational Links):** Added Billing & Subscription summary tab with canonical links to `billing.index`, `platform.invoices.index`, and `payments.index`.
- **Phase 6 (Appearance & Preferences):** Added `localStorage`-backed theme mode, brand accent presets, and Reset to Defaults.
- **Phase 7 (Usability):** Added in-Settings **Jump to setting...** search bar and standardized tab labels (`Support Staff`, `Organization`, `Communications & SMS`, `ELARA AI`, `Account & Security`, `Billing & Subscription`, `Appearance`).

### Identified Gaps & Follow-Ups
1. **`OutreachSmsTest` (`api-key/regenerate`):** `test_api_key_regeneration_creates_active_internal_key` returns `423` because `password.confirm` middleware is active on `/api/outreach/api-key/regenerate`; update the test to seed `auth.password_confirmed_at` in session.
2. **`ProfileTest` (Breeze Default):** Fails with `403` because `User::factory()->create()` has no active tenant/license for `license.active` middleware, and `/profile` now redirects to `/settings?tab=account`.
3. **Phase 4 Optional Enhancements:** Active-session management and MFA controls are not yet implemented.
4. **Phase 7 Optional Enhancements:** Unsaved-change warnings, per-section save state indicators, and a settings change-history/audit-log viewer UI remain deferred.

---

## Hotspot Cumulative Time Packages — Deployment & Verification Gaps (2026-12-23)

### Verified Application Behavior
- **Database & Models:** Additive migrations (`2026_12_22_000001_add_cumulative_time_package_support`, `2026_12_22_000002_add_validity_seconds_to_hotspot_accesses`) ran on both `alphaconnect` and `alphaconnect_testing`.
- **Isolated & Real-DB Tests:** `HotspotCumulativeTimePackageTest` (12 passed, 87 assertions) and `HotspotCustomerDataCapAndQuotaTest` (1 passed, 12 assertions) plus real-DB verification on `alphaconnect` (`Customer id=7`, `test_cum_t1_1798040242`) confirmed idempotent connected-time delta accounting, 50 MB data-cap exhaustion (`data_cap_exhausted`), hard-validity expiry, and `radcheck`/`radreply` revocation.
- **Release Gate:** `HOTSPOT_CUMULATIVE_PACKAGES_ENABLED` remains disabled until deployment checks pass.

### Remaining Deployment & Integration Gaps
1. **Live FreeRADIUS Per-Login `Session-Timeout`:** `HotspotRadiusSyncService::buildReplyAttributes()` intentionally omits static `Session-Timeout` for cumulative accesses (`if (! $access->isCumulative() && $access->expires_at)`). Deployed FreeRADIUS `authorize` must query live remaining balances and deny reconnects when exhausted.
2. **Scheduled Reconciliation & Interim Accounting Delay:** `hotspot:reconcile` and `hotspot:reconcile-accounting` run every minute (`routes/console.php`), and RouterOS profiles use a 5-minute interim interval (`radius-interim-update=5m`). Live overshoot bounds for both time and data caps must be measured on a real NAS.
3. **Active-Session Disconnect / CoA:** `CumulativeAccountingReconciler` triggers `HotspotSessionService::disconnectUser()` when a router is linked, but live RouterOS API/CoA disconnection on exhaustion is unverified without a real router.
4. **Customer-Facing Portal Templates:** Verify `dynamic.blade.php` and `RealPaymentTest.vue` render `cumulative_quota_seconds` and `validity_seconds` distinctly from fixed `duration_hours` before enabling sales.
