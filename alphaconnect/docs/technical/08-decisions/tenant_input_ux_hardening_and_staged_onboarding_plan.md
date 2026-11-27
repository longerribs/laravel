# ALPHACONNECT: Tenant Onboarding & Auth UX Hardening Implementation Plan

**Author:** Antigravity Planning Agent  
**Date:** November 23, 2026  
**Status:** Pending Review / Approved for Execution  
**Target Modules:** `Register.vue`, `Login.vue`, `TextInput.vue`, `TenantRegistrationService`, `TenantOnboardingController`, `RegisterTenantRequest`, `LoginRequest`

---

## 1. Executive Summary

This plan addresses five interrelated issues in ALPHACONNECT's tenant onboarding and authentication workflows: fixing the CSS cascade conflict where `.form-control-saas` strips horizontal padding and causes input text to collide with leading/trailing icons; replacing the frontend's simulated registration spinner with a reactive status pipeline connected to the backend `TenantOnboarding` state machine (`workspace` -> `sms` -> `license` -> `welcome_sms`); adding automatic and user-driven retry controls with preserved form state on transient failures; introducing contextual field guidance and error boundaries for missing or invalid inputs; and hardening the authentication boundaries against external threats (bot spam via hidden honeypots, stored XSS via tag stripping/sanitization, strict E.164 phone validation, rate-limiting lockout countdowns, and clickjacking/CSRF protections).

---

## 2. Root Cause Analysis & Architecture

### 2.1 Input Icon Overlap & Collision
- **Defect:** In `resources/css/app.css`, `.form-control-saas` defines `padding: 11px 14px;`. Because this rule sets all four padding sides in a single declaration, its CSS specificity and stylesheet ordering override Tailwind utility classes like `pl-10` (`padding-left: 2.5rem / 40px`) and `pr-10`.
- **Symptom:** Text starts 14px from the left edge. The leading icon (positioned at `left-3.5` / 14px with a 16px width) sits directly in the typed text path. On the right edge, the eye toggle icon (`right-3` / 12px) similarly collides with long passwords.
- **Remedy:** Refactor `.form-control-saas` to avoid clobbering utility horizontal padding, introduce dedicated leading/trailing icon clearance classes (`.form-input-with-leading-icon` providing `padding-left: 2.75rem !important`, `.form-input-with-trailing-icon` providing `padding-right: 2.75rem !important`), and modernize `TextInput.vue` to expose structured icon slots and props.

### 2.2 Disconnect Between Backend State Machine and Frontend UI
- **Defect:** The database already has a complete `tenant_onboardings` schema and `TenantRegistrationService` tracks `status`, `current_stage`, `completed_steps`, `attempts`, `failure_code`, and `failure_message`. However, `RegisteredUserController::store` executes this entire sequence synchronously and `Register.vue` renders a mock animated spinner with a static array of five steps that does not reflect actual backend progress.
- **Remedy:** Expose a live status endpoint (`GET /onboarding/status`) and enhance the onboarding handler so the frontend can receive genuine phase transitions as they occur in MariaDB, displaying active loaders on the running stage and green checkmarks on completed stages.

### 2.3 Fragile Failure Recovery & Lack of Retry Controls
- **Defect:** If any seeder or licensing step encounters a transient deadlock or timeout, the registration either aborts with an unhelpful error or leaves the tenant in an incomplete state without an interactive retry mechanism.
- **Remedy:** Connect the existing `TenantOnboardingController::retry` endpoint to a clean frontend error card that preserves typed inputs, presents the specific failure diagnosis, and provides a single-click "Retry Setup" action.

### 2.4 External Vulnerabilities in Public Auth Endpoints
- **Vulnerabilities:**
  - Automated bot registrations creating spam tenants and exhausting database IDs.
  - Stored Cross-Site Scripting (XSS) via injected `<script>` tags in `business_name` or `name`.
  - Unformatted or invalid phone numbers causing downstream SMS gateway rejections.
  - Credential stuffing and brute-force attacks on `Login.vue` without a visual countdown lockout.
- **Remedy:** Implement honeypot anti-bot traps (`hp_company_website`), server-side sanitization (`strip_tags()`, `htmlspecialchars()`), strict phone regex (`/^(\+?254|0)[17]\d{8}$/`), and reactive throttle lockout timers on the login form.

---

## 3. Ordered Implementation Steps

### Phase 1: CSS & Component Icon Decoupling
1. **Refactor `.form-control-saas` in `resources/css/app.css`:**
   - Change shorthand `padding: 11px 14px;` to directional logical properties: `padding-block: 11px; padding-inline: 14px;`.
   - Add explicit icon modifier classes:
     - `.form-input-with-leading-icon { padding-left: 2.75rem !important; }` (44px text clearance).
     - `.form-input-with-trailing-icon { padding-right: 2.75rem !important; }` (44px action clearance).
2. **Upgrade `TextInput.vue`:**
   - Support `leadingIcon` and `trailingIcon` props / slots.
   - Automatically apply clearance classes when icons are present.
   - Ensure pointer events are disabled on decoration icons (`pointer-events-none`) and enabled on interactive toggles (`z-20`).
3. **Audit and Align Auth Views:**
   - Update `Register.vue`, `Login.vue`, `ForgotPassword.vue`, and `ResetPassword.vue` to use the unified input structure.

### Phase 2: Security & Vulnerability Hardening
1. **Implement Honeypot Anti-Bot Field:**
   - Add a hidden input `hp_company_website` in `Register.vue` styled off-screen (`display: none; position: absolute; left: -9999px;` with `tabindex="-1"` and `autocomplete="off"`).
   - In `RegisterTenantRequest.php`, reject or silently abort any submission where `hp_company_website` is filled.
2. **Sanitize & Validate Inputs in `RegisterTenantRequest.php`:**
   - Sanitize `business_name` and `name` using `strip_tags()` and `trim()`.
   - Enforce regex on `phone`: `/^(\+?254|0)[17]\d{8}$/` (standard Kenyan mobile number formats).
   - Add friendly validation messages for duplicate emails, weak passwords, and invalid phone formats.
3. **Enhance `LoginRequest.php` & `Login.vue`:**
   - Pass remaining lockout duration (`seconds`) in throttle response.
   - Display a live countdown timer and disabled submit button when rate-limited.

### Phase 3: Backend Onboarding Telemetry & Status API
1. **Create `TenantOnboardingStatusController`:**
   - Route: `GET /onboarding/status` (session-authenticated).
   - Returns JSON payload:
     ```json
     {
       "status": "provisioning|ready|failed",
       "current_stage": "workspace|sms|license",
       "completed_steps": ["identity", "workspace"],
       "attempts": 1,
       "failure_code": null,
       "failure_message": null,
       "stages": [
         { "key": "identity", "title": "Account & Tenant Identity", "status": "completed" },
         { "key": "workspace", "title": "ISP Starter Workspace", "status": "in_progress" },
         { "key": "sms", "title": "SMS Allowance Ledger", "status": "pending" },
         { "key": "license", "title": "14-Day Evaluation License", "status": "pending" }
       ]
     }
     ```
2. **Standardize `TenantOnboardingController::retry`:**
   - Support both Inertia redirects and JSON responses for seamless asynchronous retries from the client.

### Phase 4: Frontend Reactive Stepper & Real Loaders
1. **Modernize `Register.vue` Provisioning View:**
   - Transition form into a live multistage stepper upon submission.
   - Poll `GET /onboarding/status` at 750ms intervals while `status === 'provisioning'`.
   - Bind active spinner (`Loader2`) to the actual `current_stage` reported by the server.
   - Render completed stages with green `CheckCircle2` badges and timestamps.
   - Automatically redirect to `/dashboard` upon receiving `status === 'ready'`.

### Phase 5: Error States, Field Guidance & Retry Controls
1. **Contextual Inline Error Guidance:**
   - Display real-time validation badges for email, phone format, and 4-tier password strength (length, uppercase, number, symbol).
   - Show organization slug preview under `business_name` (`alphaconnect.co.ke/portal/{slug}`).
2. **Provisioning Failure Error Boundary:**
   - If `/onboarding/status` reports `status === 'failed'`, stop polling and render a failure diagnostic banner.
   - Display the specific error message (e.g., "Workspace database initialization timed out").
   - Provide an immediate **"Retry Provisioning"** button calling `/onboarding/provisioning/retry`.
   - Include a "Contact Support" secondary action with tenant UUID and error code pre-filled.

### Phase 6: Automated Testing & Verification
1. **Feature Tests:**
   - Verify input icon clearance and CSS attributes via DOM assertions.
   - Test honeypot rejection in `RegistrationTest.php`.
   - Test stage-by-stage onboarding state transitions in `TenantOnboardingTest.php`.
   - Test retry endpoint idempotent recovery from partial failure states.
   - Test login rate-limiting lockout response.
2. **Manual Regression & Browser Verification:**
   - Verify on desktop and mobile viewports that typed text never collides with input icons.
   - Verify password visibility toggling works cleanly across all auth views.

---

## 4. Edge Cases to Handle

1. **Stale Provisioning Lock:** If a worker or server restarts during provisioning, `TenantOnboarding` marks jobs older than 10 minutes as stale and allows safe retry without hitting the 5-attempt ceiling.
2. **Network Disconnection During Polling:** If the client loses internet while polling `/onboarding/status`, the UI must show an "Attempting to reconnect..." notice and retry with exponential backoff rather than throwing a false failure.
3. **Duplicate Submission / Double-Clicking:** Disable submit buttons immediately upon click and debounce form actions.
4. **Phone Number Formatting Variations:** Automatically normalize `0712345678`, `254712345678`, and `+254 712 345 678` into standard international format before backend validation.
5. **Non-Blocking SMS Gateway Errors:** Ensure third-party SMS gateway timeouts never cause the tenant onboarding status to fail; mark SMS dispatch as pending or non-fatal so dashboard access is granted.

---

## 5. Open Questions for Review

1. **Status Transport:** Should the onboarding status be polled via lightweight HTTP polling (`GET /onboarding/status` every 750ms) or delivered via Server-Sent Events (SSE)? *Recommendation: HTTP polling is significantly more reliable across varied proxy and XAMPP environments.*
2. **Welcome SMS Policy:** Should the welcome SMS be attempted immediately in the background or delayed until the user logs into the dashboard for the first time? *Recommendation: Attempt immediately once `ready`, with non-blocking error capture in `tenant_onboardings.welcome_sms_error`.*

