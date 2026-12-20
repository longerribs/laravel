# Settings Consolidation and Expansion Feature Request

**Status:** Proposal / brainstorming  
**Date:** 2026-12-20  
**Scope:** Tenant-facing AlphaConnect settings

## 1. Purpose

Create a clearer, more complete settings experience by consolidating settings that users
currently encounter across several locations, while keeping operational and sensitive
configuration appropriately scoped.

This document proposes what could be added to Settings and what could be moved there.
It is a feature request, not an implementation specification or approval to change routes,
permissions, or persistence.

## 2. Current Settings Surfaces in the Codebase

### Central System Settings

[Settings/Index.vue](../../../resources/js/Pages/Settings/Index.vue) is linked by the
top bar and the SYSTEM sidebar section. It currently has:

- Technician management: create, edit, activate/deactivate, delete, search, and filter.
- A General Settings tab that displays read-only tenant name, account number, and phone.
- Links to SMS Gateway & Wallet Settings and Platform Licensing & Billing.

The page is backed by [SettingsController.php](../../../app/Http/Controllers/SettingsController.php),
which loads tenant/technician data and technicians' ticket counts.

### SMS / Outreach Settings

[Outreach/Settings.vue](../../../resources/js/Pages/Outreach/Settings.vue) is a separate
OUTREACH page. It contains:

- AlphaConnect tenant API key label, value, copy, save, and regenerate actions.
- Default SMS sender ID.
- Automatic subscription-expiry, payment-received, and invoice SMS toggles.
- SMS wallet ledger and top-up audit.

It is linked from the sidebar and from the central Settings General tab.

### Appearance Settings

[SettingsDrawer.vue](../../../resources/js/Components/SettingsDrawer.vue) is opened from
the sidebar “Theme & Settings” action. It provides light/dark mode, brand accent presets,
primary UI font, monospace font, and reset defaults. Preferences are stored in
`localStorage` by the browser.

The central top-bar Settings link, instead, navigates to the System Settings page; this
means “Settings” and “Theme & Settings” are currently distinct entry points.

### Profile and Account Settings

[Profile/Edit.vue](../../../resources/js/Pages/Profile/Edit.vue) contains profile
information, password, and account deletion.

### Module/Domain Settings Elsewhere

Settings and configuration are also exposed in specialized pages or flows, including:

- Hotspot themes and sites.
- Router and network configuration.
- Package and voucher configuration.
- Platform billing and license configuration.
- ELARA AI tenant settings exposed through `PATCH /api/ai/tenant-settings`, including
  monthly budget ceiling, free-tier credits, and metered-billing enablement.
- Tenant, domain, licensing, onboarding, and provisioning configuration in backend
  models/controllers.

## 3. Problems the Consolidation Should Address

- “Settings” is overloaded: one route manages staff and tenant summary, while another
  route manages SMS; appearance has a third drawer.
- Users must remember whether a setting belongs in General, Outreach, Billing, Profile,
  or a specialized module.
- The General Settings tab is mostly a read-only tenant summary and fast links.
- Cross-cutting account preferences and tenant administration are not represented in one
  coherent hierarchy.
- Appearance preferences are browser-local, while tenant/module settings are server-side;
  these should not necessarily share persistence or authorization semantics.
- Moving settings wholesale can obscure module workflow context. For example, hotspot
  theme editing is best kept alongside hotspot preview and sites.

## 4. Proposed Information Architecture

A central Settings destination should use sections rather than one large page:

1. **Organization**
   - Organization/ISP profile
   - Account number and tenant/domain details
   - Contact details and support information
2. **People and Access**
   - User and role management
   - Technician management
   - Invitations and account status
3. **Billing and Subscription**
   - Plan/license summary
   - Billing contacts
   - Invoices and payment preferences
4. **Communications**
   - SMS gateway/API credentials
   - Sender ID
   - SMS notification triggers
   - SMS wallet and top-up access
5. **ELARA AI**
   - Metered billing enablement
   - Monthly budget ceiling
   - Free-tier allowance
   - Usage and alerts
6. **Notifications and Alerts**
   - Notification channels
   - Operational alert recipients
   - Quiet hours and severity preferences
7. **Appearance**
   - Mode, accent, and fonts
   - Browser/device preferences or tenant defaults, clearly labeled
8. **Security**
   - Password and active sessions
   - API key management
   - Audit log access
9. **Data and Integrations**
   - Integration connections
   - Webhooks
   - Export/retention controls

Not every section needs to be implemented at once. A phased settings shell can ship first,
with links to specialized pages if the underlying forms are not ready to migrate.

## 5. Candidates to Add

### High-value additions

- Editable organization/tenant profile: name, public display name, phone, email/address,
  support contact, timezone, currency, and locale.
- Timezone and regional defaults: date format, locale, and billing currency/display
  conventions.
- Technician operational fields: availability, shift/coverage, skills/department,
  capacity, and preferred ticket categories.
- Notification recipients and policies: which operational events go to which roles or
  channels.
- System defaults: default package/service selections, subscriber status behavior, and
  invoice/receipt defaults where tenant-specific.
- ELARA AI tenant controls and usage summary, with owner/admin authorization.
- API key/integration inventory: labels, scopes, created/last-used data, revoke/rotate,
  and warning states.
- Security overview: password, active sessions, MFA if available, and sensitive-action
  reauthentication.
- Audit/activity log for important tenant configuration changes.
- Safe dangerous-action controls: confirmation, export, or data retention controls.

### Useful follow-ons

- Search within settings.
- Deep links to individual settings sections.
- Unsaved-change warning and per-section save state.
- Role-based section visibility and read-only summaries.
- Import/export of tenant configuration.
- Environment-appropriate feature availability and plan-limit explanations.
- Change history for important settings.

## 6. Candidates to Move into Central Settings

| Current location | Recommendation | Notes |
|---|---|---|
| General tenant read-only summary | **Move/expand** into Organization | Add editing and server persistence instead of a static card. |
| Technician management | **Move** into People and Access/Support Staff | Keep ticket assignment links and counts intact. |
| SMS sender ID, notification triggers, API key | **Move** into Communications (SMS) | Keep module-level quick links for discoverability; central page becomes canonical. |
| SMS wallet ledger/top-up audit | **Reference or keep** in Communications/Billing | Audit/history may remain in Outreach and be linked, rather than duplicated. |
| Profile: personal information/password/delete account | **Move account/user items** to Account & Security | Personal tenant profile should remain distinguishable from organization profile. |
| Appearance drawer | **Move controls** into Appearance section | Consider keeping a sidebar quick-launch drawer for convenience, but avoid two competing canonical implementations. |
| ELARA AI tenant controls | **Move** into ELARA AI | Usage/billing status can be linked from chat or Billing. |
| Platform Billing and licensing | **Move summary/links** into Billing and Subscription | Detailed invoice/payment workflows can remain specialized. |
| SMS sidebar/module settings | **Link to centralized settings** | Remove as a duplicate destination once migration is complete, or preserve as contextual shortcut. |

## 7. Candidates to Keep Where They Are

These should not automatically move just because they are configurable:

- Hotspot theme editor and captive-portal preview: strongly tied to design and preview
  workflow.
- Hotspot sites: tied to site/domain mapping and deployment workflow.
- Routers/NAS: operational network configuration belongs near network inventory.
- Packages and vouchers: product/service management belongs near billing and subscriber
  operations.
- Invoice generation and payment workflows: keep as business operations, with a Settings
  link for defaults.
- Appearance quick drawer: if retained, it should act as a shortcut into shared
  Appearance settings, not a separate implementation.

## 8. Proposed Move Strategy - Critical to Low Priority

The phases below are ordered from highest risk/criticality to lowest. A later phase should
not bypass requirements established by an earlier phase.

### Phase 0 - Critical: authorization, sensitive configuration, and safety

**Priority:** Critical; foundation for all settings work.

- Inventory every existing settings write operation and its intended role/permission.
- Establish tenant-scoped server-side authorization for organization, SMS, API key,
  ELARA AI, and other sensitive settings.
- Preserve owner/admin-only behavior for ELARA AI tenant controls and sensitive credential
  actions.
- Define reauthentication requirements for password, account deletion, API key
  reveal/rotate/revoke, and destructive actions.
- Prevent sensitive values from being returned unnecessarily in Inertia props or logs.
- Add or confirm audit records for important settings changes.
- Add route/controller and tenant-isolation tests before moving forms.

**Exit criteria:** Existing sensitive settings cannot be changed or exposed outside their
authorized tenant and role; tests cover allowed and denied behavior.

### Phase 1 - High: compatibility shell and navigation

**Priority:** High; do not start broad form migration before the safety foundation is in place.

- Introduce stable central Settings sections and deep links.
- Separate organization/tenant settings from signed-in-user/account settings.
- Preserve existing settings routes or provide intentional redirects during transition.
- Add contextual links from specialized modules without forcing them to move.
- Ensure navigation reflects role and feature availability.
- Adopt consistent loading, save, validation, success, and failure patterns.

**Exit criteria:** Users can reach all Settings sections and existing routes remain usable
or redirect predictably.

### Phase 2 - High: organization and support staff

**Priority:** High for tenant correctness and daily operations.

- Expand Organization from read-only tenant cards to validated editable organization fields.
- Decide explicitly which fields are tenant-editable versus provisioned/managed externally.
- Move Technician management under People and Access/Support Staff.
- Preserve technician search/filter/count behavior and ticket assignment links.
- Add role-aware read-only summaries where appropriate.

**Exit criteria:** Organization and technician changes are tenant-scoped, authorized,
validated, and persistent; no existing technician workflow is lost.

### Phase 3 - High: communications and AI configuration

**Priority:** High because credentials and spend controls are sensitive.

- Make central Communications/SMS the canonical location for sender ID, notification
  triggers, and tenant API key configuration.
- Keep `/outreach/settings` as a redirect or contextual shortcut until migration is complete.
- Decide whether wallet ledger/top-up audit is embedded or linked canonically; do not
  duplicate write or audit logic.
- Move ELARA AI tenant controls and usage summary into ELARA AI Settings.
- Surface monthly budget, free-tier, metered enablement, current usage, and warning states
  with owner/admin controls.
- Keep module-level SMS and AI entry points only as contextual shortcuts.

**Exit criteria:** SMS and ELARA AI have one canonical configuration implementation,
authorized access, and no accidental credential or budget exposure.

### Phase 4 - Medium: account and security

**Priority:** Medium; important for a complete settings experience but should follow
authorization hardening.

- Consolidate personal profile, password, active-session, MFA (if available), and account
  deletion controls under Account and Security.
- Keep organization profile distinct from signed-in-user profile.
- Decide whether `/profile` redirects to Account and Security or remains a compatibility
  entry point.
- Add sensitive-action reauthentication and security status information.

**Exit criteria:** Account changes remain correctly scoped to the signed-in user and
sensitive actions follow the shared authorization policy.

### Phase 5 - Medium: billing and operational links

**Priority:** Medium; mostly consolidation and discoverability.

- Add a Billing and Subscription Settings summary and links to platform licensing,
  invoices, and payments.
- Keep detailed invoice/payment workflows specialized.
- Establish tenant notification and billing contacts.
- Surface plan limits and feature availability in Settings.
- Add API key/integration inventory and audit visibility where backend support exists.

**Exit criteria:** Central Settings accurately summarizes billing state and links to
canonical operational workflows without duplicating them.

### Phase 6 - Medium/low: appearance and preferences

**Priority:** Medium/low; user experience value with limited safety risk.

- Canonicalize appearance controls in central Settings.
- Retain the sidebar drawer only as a quick-launch shortcut to the shared appearance
  implementation.
- Explicitly decide tenant defaults versus user/device preferences.
- Clarify browser-local `localStorage` preferences versus server-side persisted values.
- Reset and preview behavior should have one implementation.

**Exit criteria:** One canonical Appearance implementation exists and persistence scope
is clear; no drawer/page duplication remains.

### Phase 7 - Low: usability and advanced consolidation

**Priority:** Low; implement after core settings are stable.

- Search within Settings.
- Unsaved-change warnings and per-section save state.
- Change history for important settings.
- Import/export of tenant configuration, if supported and safely scoped.
- Advanced notification recipients, quiet hours, operational defaults, and tenant
  configuration.
- Reassess module-owned settings that may benefit from central links rather than moves.

**Exit criteria:** Core settings are stable and advanced features can be added without
reworking routes or authorization.

## 9. Authorization and Safety Requirements

- Central settings must not imply tenant-wide write access where a route is owner/admin
  only.
- Technician management and tenant configuration may have different roles.
- API key reveal, rotate/revoke, password, account deletion, and destructive tenant
  actions require appropriate authorization and, where appropriate, reauthentication.
- Appearance `localStorage` preferences are user/device preferences unless intentionally
  promoted to tenant defaults.
- Sensitive values should not be exposed in Inertia props or normal logs.
- Settings changes should have validation, audit trail, and clear success/failure states.
- Feature availability should reflect plan/license state rather than relying only on
  navigation visibility.

## 10. Recommended Release Sequence

The first releasable increment should cover **Phases 0-2**: security foundations,
compatibility/navigation, organization, and technician management. SMS and ELARA AI
configuration should follow in **Phase 3** only after authorization and sensitive-value
handling are verified. Account/security and billing can then be released in **Phases 4-5**,
appearance in **Phase 6**, and advanced usability work in **Phase 7**.

Detailed hotspot/network configuration, invoice operations, and wallet audit should remain
specialized or be linked initially. This sequencing creates a safe consolidated destination
without forcing high-risk workflow rewrites or delaying critical authorization work behind
lower-value UX improvements.

## 11. Codebase-Based Decisions

The following answers are recommendations based on the current implementation, not
confirmed product requirements.

### Appearance: user/device preferences first, optional tenant defaults later

**Decision:** Keep appearance as user/device preferences initially. Add tenant defaults
only as a separate, explicitly designed fallback if a tenant-wide product requirement is
confirmed.

[SettingsDrawer.vue](../../../resources/js/Components/SettingsDrawer.vue) currently persists
mode, brand accent, UI font, and monospace font in browser `localStorage`. That scope is
device/user-specific and should not silently become tenant-wide. Tenant-wide defaults would
need server persistence, authorization, and a clear override policy. A suitable future
model is: tenant default -> user preference override -> last resort application default.

### Roles: use the implemented tenant roles; do not add “operator” without a schema change

**Decision:** Use the tenant roles already modeled by the application:
`owner`, `admin`, `billing`, `network`, `support`, and `viewer`.

The tenant-user schema in
[2026_08_13_000002_create_tenant_users_table.php](../../../database/migrations/2026_08_13_000002_create_tenant_users_table.php)
does not currently include `operator`. The top bar's “Operator” label in
[AuthenticatedLayout.vue](../../../resources/js/Layouts/AuthenticatedLayout.vue) is display
copy and should not be treated as evidence of a tenant role unless the role model is
changed and migrated.

Recommended settings matrix:

- **Owner:** full tenant settings, sensitive credentials, account security, billing,
  organization, users, and support.
- **Admin:** organization and most operational settings, subject to explicit owner-only
  policy for sensitive tenant credentials and destructive actions.
- **Billing:** billing, subscription/invoice views, and configured billing contacts;
  no unrelated tenant configuration.
- **Network:** network/router/site operational settings; no billing or credential
  administration unless explicitly granted.
- **Support:** technician/support settings and relevant operational views; no organization,
  billing, or API credential administration unless explicitly granted.
- **Viewer:** read-only sections permitted for the role.

The ELARA AI implementation is already more specific: only active tenant owners and admins
may update tenant AI settings in
[AIController.php](../../../app/Http/Controllers/AIController.php). Other roles should not
inherit write access merely because Settings navigation is visible.

### SMS: centralize configuration, keep Outreach as workflow context

**Decision:** Make Communications/SMS in central Settings the canonical configuration
destination eventually, while retaining `/outreach/settings` as a redirect or contextual
shortcut during migration.

[Outreach/Settings.vue](../../../resources/js/Pages/Outreach/Settings.vue) already owns SMS
sender ID, notification triggers, tenant API-key actions, wallet, ledger, and top-ups.
[OutreachController.php](../../../app/Modules/Outreach/Controllers/OutreachController.php)
loads all of that under the Outreach route. Moving the form should therefore move or reuse
the existing controller data and not create parallel SMS configuration logic.

This recommendation separates configuration from workflow:

- **Outreach:** compose/send and inspect SMS operations.
- **Central Settings/Communications:** canonical sender, trigger, credential, and
  communication-policy configuration.

SMS settings should not remain duplicated in both places after migration.

### Wallet: canonical SMS/Outreach audit, billing summary can link it

**Decision:** Keep the SMS wallet balance, ledger, and top-up audit in the canonical
Communications/SMS area or Outreach's SMS operations area, and surface only a summary/link
in Billing/Subscription Settings.

The current [Outreach/Settings.vue](../../../resources/js/Pages/Outreach/Settings.vue)
already presents wallet ledger and top-up audit. Keeping the audit there avoids duplicating
SMS-specific records and operational context. A future Billing page can show balance due,
top-up status, or a link, but should not become a second write/audit implementation.

### Profile: redirect `/profile` to canonical Account and Security

**Decision:** Keep `/profile` as a compatibility redirect into the canonical
Account and Security Settings section. Do not maintain two independently authored account
forms indefinitely.

[ProfileController.php](../../../app/Http/Controllers/ProfileController.php) and
[Profile/Edit.vue](../../../resources/js/Pages/Profile/Edit.vue) currently implement personal
information, password, and account deletion. These are signed-in-user concerns and should
be distinguished from tenant organization profile. Account and Security can include these
forms; `/profile` should remain available temporarily to preserve bookmarks/routes, with
an intentional redirect rather than a second canonical implementation.

### Tenant fields: tenant-editable profile fields versus managed identity fields

**Decision:** Tenant owners/admins may edit a constrained organization profile, while
provisioning/identity/billing fields remain separately governed.

The tenant model and migration contain editable-looking organization fields:
`name`, `slug`, `account_number`, `email`, `phone`, `timezone`, and `currency`, plus status
and provisioned/AI fields. Based on current usage, a practical split is:

- **Organization profile, candidate for owner/admin editing:** `name`, `email`, `phone`,
  `timezone`, and `currency`, subject to validation and product approval.
- **Managed/provisioned or sensitive:** `uuid`, `slug`/domain routing, `account_number`,
  `status`, license/billing state, and provider/platform identifiers.
- **Specialized configuration:** ELARA AI controls follow owner/admin authorization;
  SMS credentials and provider configuration require dedicated sensitive-settings policy.

If `slug` or `account_number` are intended to be customer-editable, changing them must include
collision checks and migration/redirect or referential-impact rules. Until then, treat them
as managed fields rather than ordinary profile inputs.

### Settings structure: central shell with deep-linked sections

**Decision:** Use one central Settings shell/page with grouped sections and stable deep links,
with complex operational workflows remaining specialized and linked.

This fits [Settings/Index.vue](../../../resources/js/Pages/Settings/Index.vue), which is
already a central Inertia page and has tabs plus fast links. It does not require an
independent SPA framework. A recommended first structure is:

- one central `/settings` page/section shell;
- deep links or query/tab parameters for organization, people, communications, ELARA AI,
  billing, account/security, and appearance;
- redirects or contextual links for `/outreach/settings` and `/profile`;
- specialized hotspot/network/billing workflows that remain on their module pages.

Do not move every module form solely for navigation consistency. If a consolidated section
becomes complex, link to or embed the canonical specialized workflow rather than creating
another copy.

## 12. Acceptance Criteria for a Future Implementation

- Every central Settings section has a clear owner, route, and permission policy.
- Existing settings routes continue to work or redirect during migration.
- No duplicated SMS or appearance form remains without an explicitly documented canonical
  location and shortcut behavior.
- Organization profile changes are tenant-scoped and validated.
- Appearance persistence semantics are explicit for browser-local and server-side values.
- ELARA AI settings cannot be changed by unauthorized tenant users.
- Sensitive credentials are never logged or unnecessarily returned to the UI.
- Settings navigation is searchable or sufficiently grouped for common tenant roles.
