# ALPHACONNECT — Production Tenant Onboarding & Authentication Hardening Plan

**Document Reference:** `docs/technical/08-decisions/production_tenant_onboarding_authentication_hardening_plan.md`  
**Author:** Senior Laravel Architect, SaaS Product Engineer & Adversarial QA Tester  
**Date:** 2026-11-18  
**Governing Inputs:**
- `docs/technical/08-decisions/enant Onboarding & Authentication Enhancement.md`
- `.github/agents/planner.agent.md`
- `docs/technical/08-decisions/tenant-registration-provisioning-plan.md`
- `docs/technical/08-decisions/roadmap_next_steps.md`

---

## 1. Executive Summary

This plan outlines the inspection, production-hardening, theme unification, adversarial validation, and onboarding UX transformation for ALPHACONNECT's automated tenant registration and authentication workflows. While the core transactional backend foundation (tenant, owner membership, 14-day trial license, safe starter workspace seeder, and 10-unit SMS welcome credit) was established in `TenantRegistrationService`, the frontend and authentication experience remains tied to default Laravel Breeze templates, lacks dynamic provisioning visibility, misses session tenant context on standard login, exhibits misleading fallback metrics on the new-tenant dashboard ($150 fake revenue and 1 fake router), and provides no structured onboarding checklist for newly registered ISP owners. This plan details the phased, production-grade improvements required to transform ALPHACONNECT into a cohesive, secure, theme-aware SaaS product.

---

## 2. Current Implementation Audit & Root-Cause Findings

### 2.1 Backend Registration & Tenant Provisioning
* **Existing Assets:**
  - `app/Services/Tenants/TenantRegistrationService.php`: Correctly executes within a 3-attempt database transaction, creates `User`, `Tenant` (trial, Africa/Nairobi, KES), `TenantUser` (role: `owner`, status: `active`), calls `TenantStarterWorkspaceSeeder`, `OutreachSmsSeeder`, and `PlatformLicensingService::getOrInitLicense`.
  - `app/Http/Requests/Auth/RegisterTenantRequest.php`: Validates `business_name`, `name`, `email` (unique in `users`), `phone`, and `password` (confirmed, `Password::defaults()`).
  - `app/Http/Controllers/Auth/RegisteredUserController.php`: Dispatches `Registered` event, logs user in, regenerates session, and stores `active_tenant_id` in session.
* **Gaps & Weaknesses:**
  - Dynamic visual feedback during submission is limited to button opacity (`form.processing`). The user sees a frozen screen during multi-second seeder and license provisioning.
  - No client-side password strength meter or visibility toggle.
  - No client-side prevention of repeated clicks or explicit multi-stage visual stepper mapping to the real provisioning operations.

### 2.2 Guest Layout, Branding & Theming
* **Existing Assets:**
  - `resources/css/app.css`: Contains a robust OLED dark theme (`--bg-oled`, `--surface-card`, `--border-card`, `--brand`, `--text-main`, `--text-muted`), light theme overrides (`[data-theme="light"]`), and aurora mesh background animations (`.aurora-bg-mesh`).
  - `resources/js/Components/SidebarNavigation.vue`: Defines the authentic ALPHACONNECT brand identity (Activity icon in amber-to-teal gradient, Space Grotesk typography).
* **Gaps & Weaknesses:**
  - `resources/js/Layouts/GuestLayout.vue`: Completely detached from `app.css`. Hardcoded Tailwind `bg-gray-100 dark:bg-gray-900` and `bg-white dark:bg-gray-800`.
  - `resources/js/Components/ApplicationLogo.vue`: Renders the default Laravel polygon SVG instead of the ALPHACONNECT brandmark.
  - `resources/js/Components/PrimaryButton.vue`, `TextInput.vue`, `Checkbox.vue`: Rely on hardcoded `gray-800`, `indigo-500`, and `indigo-600` instead of CSS variables (`--brand`, `--action-primary-bg`, `--border-card`).
  - No theme toggle exists on unauthenticated guest views (`/login`, `/register`, `/forgot-password`).

### 2.3 Authentication Workflow & Tenant Resolution
* **Existing Assets:**
  - `routes/auth.php`: Covers `/register`, `/onboarding/register`, `/login`, `/forgot-password`, `/reset-password`, `/verify-email`.
  - `app/Http/Requests/Auth/LoginRequest.php`: Enforces rate limiting (5 attempts/min keyed by `email|ip`) and standard authentication.
  - `app/Models/User.php`: Dynamic `tenant_id` accessor checks active memberships and validates `session('active_tenant_id')`.
* **Gaps & Weaknesses:**
  - `AuthenticatedSessionController::store`: Authenticates and regenerates session, but **does not populate** `active_tenant_id` into the session. For users with multiple tenant memberships, `User::tenant_id` evaluates to `null`, causing `RequireActiveLicense` to abort with HTTP 403.
  - Account status checks: If a tenant is suspended or a user's membership is revoked, `/login` allows session authentication before `RequireActiveLicense` aborts with an opaque 403 rather than a graceful UI error during login.
  - Password visibility toggle is missing on `/login`.

### 2.4 First-Run Dashboard Experience & Metric Integrity
* **Existing Assets:**
  - `app/Modules/Billing/Controllers/BillingController.php` (`dashboard` method): Provides live telemetry, subscriber counts, and revenue.
* **Gaps & Weaknesses:**
  - **Fake Metric Fallbacks:** `BillingController.php` lines 93, 100, 105, 111, 155, 160 hardcode deceptive mock metrics:
    - `$monthlyRevenue = $liveMonthlyRevenue > 0 ? $liveMonthlyRevenue : 150.00;`
    - `$todayRevenue = $liveTodayRevenue > 0 ? $liveTodayRevenue : 10.00;`
    - `$routersCount = Router::where('tenant_id', $tenantId)->count() ?: 1;`
    - `$activePercent = $totalCustomers > 0 ? (int) round(($activeCustomers / $totalCustomers) * 100) : 85;`
    A newly registered tenant with zero equipment and zero revenue is greeted with fake numbers, contradicting production SaaS standards and engineering constraints ("Do not use mock responses to represent successful production operations").
  - **Absence of Onboarding Setup Checklist:** When a new owner lands on the dashboard, there is no setup guide showing what to configure next (Router, Package, M-Pesa, SMS, First Subscriber).

### 2.5 Test Harness Operational Environment
* **Root-Cause Finding:** `phpunit.xml` configures `alphaconnect_testing` on default MySQL port 3306. On the local XAMPP host, MariaDB runs on port `3307`. Tests hang until `DB_PORT=3307` is set.
* **Resolution:** Ensure `phpunit.xml` explicitly defines `<env name="DB_PORT" value="3307"/>` or `.env.testing` supplies it.

---

## 3. Comprehensive 21-Stage Client Onboarding Gap Analysis (Task 5)

| # | Journey Stage | Status | Severity | Technical Evidence | Business Impact | Recommended Solution |
|---|---|---|---|---|---|---|
| **1** | Registration & Account Creation | Implemented | Low | `RegisterTenantRequest.php`, `Register.vue` | Collects business and owner info, but UI lacks dynamic feedback and theme parity. | Upgrade `Register.vue` with theme tokens, password strength/toggle, and anti-duplicate submit. |
| **2** | Tenant Workspace Provisioning | Implemented | Low | `TenantRegistrationService.php` | Transactional creation works; no frontend progress visibility. | Implement multi-stage provisioning stepper modal/view reflecting actual backend milestones. |
| **3** | Initial Administrator Setup | Implemented | None | `TenantUser` pivot created with role `owner` and status `active`. | Solid foundation. | Retain current implementation. |
| **4** | Email / Phone Verification | Partial | Medium | `User` model does not implement `MustVerifyEmail`. Route exists in `routes/auth.php`. | Unverified emails immediately gain access; trial timer starts immediately. | Support optional verification flag or graceful email confirmation banner in dashboard. |
| **5** | First Login Experience | Partial | High | `AuthenticatedSessionController.php` omits `active_tenant_id` session assignment; Breeze styling. | Users with multiple memberships hit 403 on login; visual disconnect from product. | Store active tenant context on login; style `Login.vue` with AlphaConnect design system. |
| **6** | Welcome Experience | Missing | High | `Dashboard.vue` has no welcome banner or setup wizard for zero-state tenants. | New ISP owners are overwhelmed and don't know what to do next. | Add a dismissable/resumable "ISP Quick-Launch Setup Checklist" component to `Dashboard.vue`. |
| **7** | Initial Tenant Configuration | Implemented | Low | `SettingsController.php`, `settings.index` | Allows configuring ISP name, timezone, currency, address. | Include direct link in setup checklist. |
| **8** | Business Profile & Branding | Implemented | Low | `TenantStarterWorkspaceSeeder.php` creates preview theme and site. | Defaults exist; ISP needs guidance to upload custom logo and hotspot brand colors. | Link to `hotspot.themes.index` in the setup guide. |
| **9** | Subscription / Trial Activation | Implemented | Low | `PlatformLicensingService.php` creates 14-day trial license. | Trial banner renders correctly when expired; needs clear "Trial Days Remaining" badge in header. | Ensure trial badge is visible in authenticated header. |
| **10** | MikroTik Router / NAS Config | Partial | High | `RouterController.php`, `routers.index` exist, but zero routers on signup; dashboard fakes `1` router. | Confuses ISP owner into thinking a router is already connected. | Remove fake router count; provide "Add Your First Gateway" quick-action card. |
| **11** | FreeRADIUS Integration | Partial | Medium | `radius_db` connection configured; NAS records sync on router creation. | If router connection fails, RADIUS sync may be incomplete. | Surface NAS sync status indicator in router view. |
| **12** | Hotspot Captive Portal | Implemented | Low | `hotspot.sites.index`, `hotspot.preview` | Preview site created with `TEN{id}-PREVIEW` site code. | Guide user to preview their captive portal in setup checklist. |
| **13** | PPPoE Broadband Config | Implemented | Low | `PackageController.php`, `customers.store` | ISP can create PPPoE plans with rate limits. | Include "Create Internet Packages" step in onboarding checklist. |
| **14** | Payment Gateway Setup | Partial | High | `settings.index` stores M-Pesa Till/Paybill credentials; no live connection test. | ISP cannot verify credentials before customers attempt payments. | Add "Verify M-Pesa Credentials" validation action in settings. |
| **15** | M-Pesa Automated Processing | Implemented | Low | `CallbackController::darajaCallback`, `PaymentSimulationController` | Webhook handling and simulation exist for local testing. | Retain and surface simulation in development. |
| **16** | SMS Gateway Configuration | Implemented | Low | `OutreachSmsSeeder` creates wallet with 10 units; `outreach.settings` allows custom provider. | Starter credit exists; guide ISP to configure custom sender ID. | Include in setup checklist. |
| **17** | API Keys & Credentials | Partial | Medium | `TenantApiKey` model exists, but no tenant-accessible external API key UI. | API consumers must rely on seeders or manual DB records. | Add API key management to Settings (deferred to developer API milestone). |
| **18** | Technician Invitations | Implemented | Low | `TechnicianController.php`, `settings.index` | Can invite technicians with scoped roles. | Document and link in setup guide. |
| **19** | First Customer / Subscriber | Partial | Medium | `CustomerController::store`, no sample subscriber. Dashboard fakes 85% active. | Zero-state charts look broken or misleading. | Clean zero-state illustrations and "Add First Subscriber" prompt. |
| **20** | First Transaction / Payment | Partial | Low | `payments.index`, manual cash or M-Pesa entry. | Flow is functional once subscriber exists. | Retain current implementation. |
| **21** | Operational Telemetry | Partial | High | `BillingController.php` dashboard metrics fake $150 revenue if zero payments. | Falsifies production financial records. | Fix fallback to return `$0.00` when live data is zero. |

---

## 4. Target Architecture & Design Specifications

### 4.1 Theme-Aware Design System for Guest & Auth Views
* **Layout Structure (`GuestLayout.vue`):**
  - Use AlphaConnect dark OLED background (`var(--bg-oled)`) by default with support for `[data-theme="light"]`.
  - Ambient Animated Aurora Mesh background (`aurora-bg-mesh` with blur blobs) for premium visual depth.
  - Floating Theme Mode Toggle (Sun/Moon icon button) with `localStorage` persistence and automatic `data-theme` attribute synchronization.
  - Card wrapper using `var(--surface-card)`, `var(--border-card)`, `var(--shadow-card)`, and backdrop blur (`backdrop-blur-xl`).
* **Component Parity:**
  - `ApplicationLogo.vue`: Replace default Laravel SVG with the official ALPHACONNECT logo (Activity pulse in amber/teal gradient pill + "ALPHACONNECT" in Space Grotesk).
  - `PrimaryButton.vue`: Style with `var(--brand)` accent, hover states, disabled opacity, and legible high-contrast text (`var(--action-primary-fg)`).
  - `TextInput.vue`: Use `var(--input-bg)`, `var(--border-card)`, focus ring in `var(--brand)`, and legible text color (`var(--text-main)`).
  - `Checkbox.vue`: Use `var(--brand)` accent with dark border compatibility.
  - `InputLabel.vue`: Style with `var(--text-muted)` and font weight 500.

### 4.2 Dynamic Multi-Stage Provisioning Experience (`Register.vue`)
* **State Machine:**
  - `idle`: Form input with real-time client validation and password strength assessment.
  - `submitting`: Form submission disabled; loading spinner active.
  - `provisioning`: Modal or inline stepper displaying real backend execution milestones:
    1. *Validating organization details & credentials* (Client/Server validation)
    2. *Allocating isolated tenant database workspace* (UUID, unique slug generation)
    3. *Creating administrator credentials & security roles* (Owner membership)
    4. *Provisioning tenant portal theme & preview site* (`TenantStarterWorkspaceSeeder`)
    5. *Configuring SMS wallet & granting 10-unit welcome allowance* (`OutreachSmsSeeder`)
    6. *Activating 14-day AlphaConnect evaluation license* (`PlatformLicensingService`)
    7. *Redirecting to your ISP workspace...*
* **UX Enhancements:**
  - Password strength meter (Length, uppercase, number, special character).
  - Password visibility toggle (Eye / EyeOff icon) on both password and password confirmation inputs.
  - Double-click prevention (`form.processing` disabling the submit button and inputs).
  - Clear, accessible error summaries.

### 4.3 Hardened Authentication Workflow (`Login.vue` & `AuthenticatedSessionController.php`)
* **Login Form Polish:**
  - Unified theme styling matching `Register.vue`.
  - Password visibility toggle.
  - Clear lockout / rate-limiting messaging when throttled.
  - Retain "Remember Me" with theme-aware checkbox.
* **Backend Session Hardening:**
  - `AuthenticatedSessionController::store`: Upon successful authentication, dynamically resolve the user's active tenant membership and put `active_tenant_id` into session.
  - Account status check: Verify that the user has an active membership in an active or trial tenant. If the tenant is suspended or inactive, flash a descriptive message rather than allowing an unhandled 403 on the next request.
  - Regenerate session ID to prevent session fixation.

### 4.4 Truthful First-Run Dashboard & Onboarding Setup Guide
* **Metric Integrity (`BillingController.php`):**
  - Eliminate hardcoded mock fallbacks ($150 monthly revenue, $10 today, 1 router, 85% active). If a new tenant has 0 revenue, display `KES 0.00`. If 0 routers, display `0`.
* **ISP Onboarding Setup Checklist Component (`resources/js/Components/OnboardingChecklist.vue`):**
  - Rendered at the top of `Dashboard.vue` when setup is incomplete.
  - Interactive, dismissable, with persistence in `localStorage` or tenant settings.
  - Step 1: **Connect Gateway Router / NAS** (Status: Done if `routersCount > 0`, Action: "Add Router" -> `route('routers.index')`).
  - Step 2: **Create Internet Packages** (Status: Done if `plans.length > 0`, Action: "Configure Plans" -> `route('packages.index')`).
  - Step 3: **Set Up Payment Gateway** (Status: Done if M-Pesa configured, Action: "Settings" -> `route('settings.index')`).
  - Step 4: **Review SMS Settings & Welcome Allowance** (Status: Done if wallet initialized, Action: "SMS Outbox" -> `route('outreach.settings')`).
  - Step 5: **Add First Subscriber or Hotspot Voucher** (Status: Done if `totalCustomers > 0 || vouchersCount > 0`, Action: "Subscribers" -> `route('subscribers.index')`).
  - Progress bar showing percentage completion (e.g., 20%, 40%, 100%).

---

## 5. Implementation Steps (Ordered)

### Step 1: Test Environment & Configuration Stabilization
- Update `alphaconnect/phpunit.xml` to include `<env name="DB_PORT" value="3307"/>` so automated tests connect reliably to local MariaDB.
- Verify test suite passes with `php artisan test tests/Feature/Auth/RegistrationTest.php tests/Feature/Auth/AuthenticationTest.php`.

### Step 2: Theme-Aware Guest Layout & Brand Identity Components
- Create or update `resources/js/Components/ApplicationLogo.vue` with authentic ALPHACONNECT brandmark (Activity pulse SVG in gradient pill + Space Grotesk text).
- Overhaul `resources/js/Layouts/GuestLayout.vue`:
  - Integrate dark OLED theme variables, aurora mesh backdrop, and theme toggle switch.
  - Ensure full responsiveness and accessibility.
- Update `resources/js/Components/PrimaryButton.vue`, `TextInput.vue`, `Checkbox.vue`, and `InputLabel.vue` to use CSS variables (`--brand`, `--surface-card`, `--text-main`, `--text-muted`, `--border-card`).

### Step 3: Production-Grade Tenant Registration View & Dynamic Provisioning Stepper
- Redesign `resources/js/Pages/Auth/Register.vue`:
  - Modern two-column or clean centered card layout with responsive spacing.
  - Add password visibility toggles and interactive password strength indicator.
  - Add multi-stage provisioning progress indicator triggered on submission to provide clear feedback while `TenantRegistrationService` completes.
  - Prevent duplicate submissions by disabling form controls during processing.

### Step 4: Hardened Authentication View & Tenant Session Context
- Redesign `resources/js/Pages/Auth/Login.vue` and related views (`ForgotPassword.vue`, `ResetPassword.vue`):
  - Theme-aware styling matching `GuestLayout.vue`.
  - Password visibility toggle and clear rate-limit feedback.
- Update `app/Http/Controllers/Auth/AuthenticatedSessionController.php`:
  - On login, set `active_tenant_id` in session from the user's active tenant membership.
  - Validate account and tenant status (prevent suspended tenants from silent failures).

### Step 5: Dashboard Metric Integrity & First-Login Onboarding Checklist
- Update `app/Modules/Billing/Controllers/BillingController.php`:
  - Remove all deceptive fallback numbers ($150 revenue, 1 router, 85% active) so new tenants see truthful zero-state data.
  - Pass onboarding readiness metrics to `Dashboard.vue` (`hasRouter`, `hasPlan`, `hasMpesa`, `hasCustomer`, `hasSms`).
- Create `resources/js/Components/OnboardingChecklist.vue`:
  - Collapsible, step-by-step onboarding wizard for newly provisioned tenants.
  - Direct links to Router, Package, Settings, SMS, and Subscriber views.
- Integrate `OnboardingChecklist` into `resources/js/Pages/Dashboard.vue`.

### Step 6: Testing, Adversarial Verification & Documentation
- Expand `tests/Feature/Auth/RegistrationTest.php` to cover:
  - Idempotency and transactional rollback on duplicate input.
  - Password complexity validation.
  - Isolation of starter workspace data.
- Expand `tests/Feature/Auth/AuthenticationTest.php` to cover:
  - Successful login setting `active_tenant_id` in session.
  - Rejection of users without active memberships or with suspended tenants.
  - Rate limiting lockout behavior.
- Build frontend assets (`npm run build`) and verify diagnostics.
- Update documentation and decision records.

---

## 6. Edge Cases & Failure Modes to Handle

1. **Simultaneous Submissions / Double-Clicking:**
   - *Risk:* User double-clicks "Create workspace", sending concurrent requests.
   - *Mitigation:* Frontend disables button immediately upon submission; backend utilizes unique database constraints and slug collision retry loops in `TenantRegistrationService`.
2. **Multi-Tenant User Login Ambiguity:**
   - *Risk:* A user belongs to multiple tenants and logs in without an active tenant in session, causing `User::getTenantIdAttribute()` to return `null` and trigger a 403.
   - *Mitigation:* `AuthenticatedSessionController` sets `active_tenant_id` to their primary/first active membership upon login, preserving valid tenant context.
3. **Suspended or Expired Tenant Authentication:**
   - *Risk:* User with a suspended tenant logs in and is met with a confusing raw 403 error page.
   - *Mitigation:* Explicit status check during authentication provides clear messaging, or redirects to billing settlement if trial expired.
4. **Credential Enumeration / Leaking Tenant Existence:**
   - *Risk:* Registration or login error messages reveal whether an email or business name is already registered.
   - *Mitigation:* Use generic, safe validation messages (`auth.failed`, "We could not complete registration with those details").
5. **Slow Network or Server Latency during Seeding:**
   - *Risk:* Seeding default themes and SMS wallets takes 1-3 seconds, causing users to refresh and trigger duplicate requests.
   - *Mitigation:* Provisioning stepper modal maintains engaging, informative progress states while preventing navigation or duplicate submissions.
6. **Zero-Data State on Fresh Tenant Dashboard:**
   - *Risk:* Charts crash or render ugly empty states when revenue, subscribers, or routers are 0.
   - *Mitigation:* Ensure dashboard components gracefully handle 0 values with clean zero-state typography and empty-state illustrations rather than faking data.

---

## 7. Open Questions for Product Alignment

1. **Email Verification Enforcement:**
   - *Current state:* `User` does not implement `MustVerifyEmail`, so new tenants immediately access their workspace without verifying email.
   - *Question:* Should ALPHACONNECT enforce strict email verification before allowing router/payment configuration, or keep the frictionless trial access? *(Recommendation: Keep frictionless trial access with a non-blocking verification reminder banner).*
2. **Post-Registration Landing Target:**
   - *Current state:* Redirects directly to `/dashboard`.
   - *Question:* Should new registrants land on `/dashboard` with the Onboarding Checklist expanded, or on a dedicated `/onboarding/welcome` tour page? *(Recommendation: Land on `/dashboard` with the prominent setup checklist to avoid extra page redirects).*
3. **Phone Number Verification:**
   - *Current state:* Phone number is validated as a string; no SMS OTP verification is performed on signup.
   - *Question:* Should phone OTP verification be introduced in a future release? *(Recommendation: Defer to post-MVP to minimize signup friction).*

