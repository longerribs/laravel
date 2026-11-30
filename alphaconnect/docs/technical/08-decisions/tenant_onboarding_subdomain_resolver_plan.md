# ALPHACONNECT — Tenant Onboarding Update Plan for Subdomain & TenantResolver Support

> [!IMPORTANT]
> This plan updates **Tenant Onboarding** (registration, provisioning, status telemetry, welcome notifications, frontend UI, and tests) to fully support the newly implemented `Domain`, `TenantContext`, `TenantResolver`, `ResolveTenant`, `EnsureTenantUser`, `BelongsToTenant`, and wildcard subdomain routing features.

---

## 1. Summary

While `TenantRegistrationService::createTenant()` already inserts a `domains` record (`{slug}.alphaconnect.co.ke`) and flushes the `TenantResolver` cache, the rest of the onboarding flow is still central-domain and path-based: `Register.vue` previews `alphaconnect.co.ke/portal/{slug}`, `TenantRegistrationService` does not guard against reserved subdomains or `domains` table collisions, `TenantOnboardingController` does not consult `TenantContext` or expose the provisioned `primary_domain`/`portal_url`, `/onboarding/status` and `/onboarding/provisioning/retry` are missing from the subdomain route group in `routes/web.php`, `RegisteredUserController` and `Register.vue` do not handle cross-subdomain post-onboarding redirects, and `TenantWelcomeSmsService` omits the tenant's new portal URL. Updating these touchpoints will make tenant onboarding end-to-end subdomain-aware while preserving local/ngrok development compatibility.

---

## 2. Ordered Implementation Steps

### Step 1 — Centralize Tenant Base Domain & Subdomain Routing Config
- **Target:** `config/app.php`, `.env.example`
- **What needs to happen:**
  - Add configurable `tenant_base_domain` (defaulting via `env('TENANT_BASE_DOMAIN', 'alphaconnect.co.ke')`) and `subdomain_routing` toggle (`env('TENANT_SUBDOMAIN_ROUTING', false)`) so local/ngrok environments can keep path-based redirects while production uses wildcard subdomains.
  - Ensure `SESSION_DOMAIN` guidance (e.g. `.alphaconnect.co.ke` in production) is documented alongside `trusted_hosts` so auth sessions established on the central `/register` domain carry seamlessly to `{slug}.alphaconnect.co.ke`.
  - Replace hardcoded `'alphaconnect.co.ke'` strings in `TenantRegistrationService` and `routes/web.php` with the configured base domain.

### Step 2 — Harden Slug & Subdomain Generation in `TenantRegistrationService`
- **Target:** `app/Services/Tenants/TenantRegistrationService.php`
- **What needs to happen:**
  - Define a reserved subdomain list (e.g., `www`, `admin`, `api`, `app`, `mail`, `portal`, `billing`, `support`, `status`, `docs`, `cdn`, `static`, `assets`, `localhost`) and automatically append a random suffix if `$baseSlug` matches a reserved word.
  - Check both `Tenant::where('slug', $slug)->exists()` **and** `Domain::where('domain', "{$slug}.{$baseDomain}")->exists()` during the slug collision loop so a custom or previously assigned domain never causes an unhandled unique-constraint failure.
  - Add an idempotent `domain` verification/repair step in `provision()` (or ensure `Domain::firstOrCreate` + `TenantResolver::flushDomainCache()` runs cleanly on retry) in case a legacy or partially created tenant is missing its primary `domains` row.

### Step 3 — Make `TenantOnboardingController` `TenantContext`-Aware & Expose `primary_domain`
- **Target:** `app/Http/Controllers/TenantOnboardingController.php`
- **What needs to happen:**
  - Resolve `$tenant` / `$tenantId` via `TenantContext` first when `TenantContext::hasTenant()` is true, falling back to `$user?->tenant_id` for central-domain requests.
  - In `status()`, include `primary_domain` (from `$tenant->primaryDomain?->domain`) and `portal_url` (e.g. `https://{primary_domain}/dashboard` when subdomain routing is enabled, or `/dashboard` otherwise) in the JSON payload.
  - Add a `domain` stage (or enrich the `identity` stage description) in `status()` so the onboarding telemetry explicitly reflects that the tenant's dedicated subdomain (`{slug}.alphaconnect.co.ke`) is provisioned and cached.

### Step 4 — Expose Onboarding Endpoints on Subdomain Routes
- **Target:** `routes/web.php`
- **What needs to happen:**
  - Add `/onboarding/status` and `/onboarding/provisioning/retry` inside the `{subdomain}.{baseDomain}` route group under `['auth', 'tenant.user', 'verified']` (outside `license.active` so a tenant whose `license` stage failed during onboarding can still poll status and click Retry on their subdomain).
  - Verify `BelongsToTenant` compatibility when `retry()` runs inside a subdomain request (where `ResolveTenant` has already initialized `TenantContext`): confirm `TenantStarterWorkspaceSeeder`, `OutreachSmsSeeder`, `PlatformLicensingService`, and `AiMeteredBillingService` only read/write records belonging to the initialized tenant.

### Step 5 — Update Post-Registration Redirect & Session Handoff
- **Target:** `app/Http/Controllers/Auth/RegisteredUserController.php`, `app/Http/Middleware/HandleInertiaRequests.php`
- **What needs to happen:**
  - In `HandleInertiaRequests::share()`, include `primary_domain` inside `auth.tenant` so the frontend always knows the active tenant's subdomain.
  - In `RegisteredUserController::store()`, when `subdomain_routing` is enabled and `primaryDomain` exists, redirect to the tenant's subdomain `/dashboard` (via `redirect()->away(...)`); otherwise keep `redirect(route('dashboard', absolute: false))` for local/ngrok compatibility.

### Step 6 — Update Frontend Onboarding UI (`Register.vue`, `TenantProvisioningStatus.vue`, `OnboardingChecklist.vue`)
- **Target:** `resources/js/Pages/Auth/Register.vue`, `resources/js/Components/TenantProvisioningStatus.vue`, `resources/js/Components/OnboardingChecklist.vue`
- **What needs to happen:**
  - In `Register.vue`:
    - Update the live URL preview (currently `alphaconnect.co.ke/portal/{{ tenantSlug }}`) to show the real subdomain preview: `{{ tenantSlug }}.alphaconnect.co.ke` (and note reserved-slug handling if applicable).
    - Update `liveStages` to include the dedicated subdomain / domain routing stage.
    - In `pollOnboardingStatus()`, when `data.portal_url` points to a different host than `window.location.host`, use `window.location.assign(data.portal_url)` instead of Inertia's `router.visit()` (which cannot perform cross-subdomain navigation cleanly).
  - In `TenantProvisioningStatus.vue`:
    - Add `domain` to `stageLabels` if a separate `domain` stage is added, and ensure retry calls work from both central and subdomain hosts.
  - In `OnboardingChecklist.vue` (or workspace summary):
    - Surface the tenant's active subdomain URL (`auth.tenant.primary_domain`) so owners can bookmark or share their ISP portal URL immediately after onboarding.

### Step 7 — Include Provisioned Subdomain in Welcome SMS
- **Target:** `app/Services/Tenants/TenantWelcomeSmsService.php`
- **What needs to happen:**
  - Load `$tenant->primaryDomain?->domain` and include the tenant's dedicated portal URL (e.g., `Portal: https://{$domain}`) in the welcome SMS template while keeping the message concise and GSM-7 safe.

### Step 8 — Expand Automated Test Coverage
- **Target:** `tests/Feature/Auth/RegistrationTest.php`, `tests/Feature/TenantResolutionTest.php`
- **What needs to happen:**
  - Assert that `POST /register` and `POST /onboarding/register` create a `domains` row (`{slug}.alphaconnect.co.ke`, `is_primary = true`) and that the newly registered owner can immediately access `https://{slug}.alphaconnect.co.ke/dashboard` with `TenantContext` resolved.
  - Assert that registering with a reserved business name (e.g., `"Admin"`, `"WWW"`, `"API"`) does not claim a reserved subdomain and safely suffixes the slug/domain.
  - Assert that `/onboarding/status` and `/onboarding/provisioning/retry` work on the tenant's subdomain under `ResolveTenant` + `EnsureTenantUser`, and that a user from another tenant receives `403`.

---

## 3. Edge Cases to Handle

1. **Cross-Subdomain Session Loss After Registration:**
   - If `SESSION_DOMAIN` is `null` (default in `.env.example`) and `RegisteredUserController` redirects from `alphaconnect.co.ke/register` to `{slug}.alphaconnect.co.ke/dashboard`, the browser will not send the central session cookie to the subdomain, forcing an unexpected login prompt. Subdomain redirect must be gated behind `subdomain_routing` config (with `SESSION_DOMAIN=.alphaconnect.co.ke` required in production) or use a short-lived signed handoff token if `SESSION_DOMAIN` is not wildcarded.
2. **Inertia Cross-Origin Navigation:**
   - `Register.vue` currently calls `router.visit(route('dashboard'))` when polling finishes. Switching from `alphaconnect.co.ke` to `{slug}.alphaconnect.co.ke` via XHR/Inertia will fail CORS or reload inconsistently; `window.location.assign(portal_url)` must be used whenever the target host differs from `window.location.host`.
3. **Reserved Subdomains & Slug Collisions:**
   - A tenant registering as `"Admin ISP"` or `"API"` could generate `admin.alphaconnect.co.ke` or `api.alphaconnect.co.ke`, colliding with platform infrastructure. Checking a reserved-word list before creating `tenants.slug` and `domains.domain` prevents this.
4. **Onboarding Retry Under Active `TenantContext`:**
   - When `retry()` is triggered from `{slug}.alphaconnect.co.ke`, `ResolveTenant` sets `TenantContext`. All seeders (`TenantStarterWorkspaceSeeder`, `OutreachSmsSeeder`) and services (`PlatformLicensingService`, `AiMeteredBillingService`) must either match `$context->id()` or use `withoutGlobalScope('tenant')` safely without throwing `LogicException` from `BelongsToTenant`.
5. **Local / Ngrok Development Parity:**
   - In local dev (`localhost`, `127.0.0.1`, or `*.ngrok-free.app`), wildcard subdomains do not exist. Keeping `TENANT_SUBDOMAIN_ROUTING=false` by default ensures `/register` -> `/dashboard` continues working out of the box without requiring `/etc/hosts` edits.
6. **Stale Cache on Failed/Retried Domain Creation:**
   - `TenantResolver::resolveByHostname()` caches negative/positive lookups for 5 minutes (`CACHE_TTL = 300`). `Cache::remember` caches `null` if someone probes `{slug}.alphaconnect.co.ke` *before* registration completes. `TenantRegistrationService` must always call `flushDomainCache()` after `Domain::create()`.

---

## 4. Open Questions

1. **Should `Register.vue` redirect immediately to `{slug}.alphaconnect.co.ke/dashboard` upon completion, or keep the user on the central domain and display a "Launch Your Portal" link?** (Depends on whether `SESSION_DOMAIN=.alphaconnect.co.ke` is configured in production.)
2. **Are custom domains (e.g., `billing.myisp.co.ke`) part of self-service onboarding later, or strictly post-onboarding in Settings?** (Impacts whether `domains` management UI belongs in `OnboardingChecklist.vue` or `Settings`.)
3. **Should `Register.vue` allow the user to customize their subdomain slug before submitting, or keep it auto-derived from `business_name`?**

