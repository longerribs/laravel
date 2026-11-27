First, fix the Docs Center (same `Sidepanel` bug), then I'll lay out a full roadmap from the scraped data.

Viewed DocsExplorer.vue:1-320

Confirmed â€” same bug. Now I'll fix it and then plan what to build next:

Edited DocsExplorer.vue
Ran command: `npm run build 2>&1`

âœ… Build clean. Now here's what the scraped docs tell us to build next:

---

## ðŸ—ºï¸ What to Build Next â€” Based on Scraped Centipid Docs

The scraped catalog has **52 pages** across 8 sections. Here's a gap analysis of what's missing vs what exists:

### ðŸ”´ Not Built Yet (High Impact)

| Feature | Centipid Doc Source | What it needs |
|---|---|---|
| **Routers & NAS Management** | `network/routers.md` | CRUD page: add NAS, view status, `online/offline/pending`, `last_seen_at`, `management_ip`, `api_port` |
| **Payment Gateway Config** | `billing/payment-gateways/` | M-Pesa Daraja settings UI (paybill, shortcode, keys) |
| **SMS / Communications** | `communications/sms.md` | Compose + send one-off SMS to subscribers |
| **Subscriber Profile Page** | `subscribers/profile.md` | Full detail view: subscription, invoices, sessions, notes per subscriber |
| **Captive Portal Settings** | `network/captive-portal.md` | Portal branding, walled garden URLs config |

### ðŸŸ¡ Partially Built

| Feature | Status | Gap |
|---|---|---|
| **Dashboard** | âœ… Built | Missing: live session count, router health status indicator |
| **Subscribers** | âœ… Built | Missing: Binding type, profile detail page |
| **Invoices** | âœ… Built | Missing: PDF receipt download |

---

**Which should I build first?** I'd recommend starting with:

1. **Routers & NAS page** â€” operators need to add NAS before provisioning
2. **Subscriber Profile page** â€” the most-used detail view in Centipid

---

## ðŸ” Recent Evolutions (verified)

- Packages / Plans CRUD: âœ… implemented and loaded inside the authenticated layout; frontend pages compile and route correctly.
- PPPoE package defaults, subscriber protocol filtering, NAS assignment, and operation-specific toasts: âœ… implemented.
- Voucher generation & redemption: âœ… MVP implemented with active Hotspot package filtering, tenant-scoped routers, unique five-character codes, package-derived expiry, extend/delete actions, and RouterOS synchronization attempts.
- Unified sessions API: âœ… combines PPPoE, RouterOS Hotspot, and active voucher access records. Unified sessions frontend: âš ï¸ still pending because `ActiveSessions/Index.vue` is currently a blank shell.
- Docs Center `Sidepanel` fix: `DocsExplorer.vue` patched and `Sidepanel` reuse prevents blank screens.  
- Frontend build: `npm run build` completes without template errors (verified).

These changes remove `Packages` and `Vouchers` from the high-priority build list â€” we now focus on provisioning and operational tooling.

---

## ðŸš€ Updated Build Order After Current Work

The package and voucher flows are now in place, so the next build priority is the real provisioning backbone rather than more CRUD screens.

### Priority 1 â€” Routers & NAS Management
Build the add/edit/delete router page next.

Required fields:
- router name
- status (`online`, `offline`, `pending`)
- management IP and API port
- last seen timestamp
- notes / access comments
- optional radius sync flag

Page behavior:
- list routers in a table with health pills
- filter by online/offline/pending
- quick search by name or IP
- create/edit modal using the shared `Sidepanel` pattern
- status actions tied to real system health value

### Priority 2 â€” Subscriber Profile Page
After routers are ready, build the one-page subscriber detail screen.

Sections:
- account overview
- active package / billing plan
- connection details and binding type
- active sessions
- invoices and payment history
- notes and activity timeline

This is the highest-value operational page for daily support work.

### Priority 3 â€” Payment Gateway Configuration
Add M-Pesa / Daraja settings screen once subscriber profile is live.

Fields:
- app name
- consumer key
- consumer secret
- short code / paybill
- initiator name
- security credential
- callback URL

### Priority 4 â€” SMS & Communication Center
Create a communication page for one-off sends and bulk messaging.

Features:
- choose subscriber or group
- message template selection
- send status tracking
- delivery result history

### Priority 5 â€” Captive Portal Settings
Only after the core billing + topology flows are working.

Required settings:
- portal branding
- login page copy
- walled garden domains
- hotspot redirect and welcome page fields

---

## âœ… Current Recommended Sequence

1. Routers & NAS Management â€” infrastructure first to enable provisioning and device onboarding.
2. Subscriber Profile Page â€” high-value operational view for support staff.
3. Payment Gateway Configuration â€” M-Pesa / Daraja settings and test flow.
4. SMS / Communications Center â€” messaging for operations and marketing.
5. Captive Portal Settings â€” themes, walled garden, and portal copy.

This order keeps the app aligned with the real Centipid flow: infrastructure â†’ subscribers â†’ billing â†’ communications â†’ portal branding.

----

## ðŸ“ TODO (active roadmap)

Updated: 2026-08-16

- [ ] Routers & NAS Management â€” build add/edit/delete NAS, health pills, `management_ip`, `api_port`, `last_seen_at`. (Priority: P0) â€” in-progress
- [ ] Subscriber Profile Page â€” account overview, active plan, sessions, invoices, notes. (P0)
- [ ] Theme Admin UI (HotspotTheme) â€” logo upload, primary color, welcome text, preview & apply. (P1)
- [ ] Payment Gateway (M-Pesa / Daraja) Config UI â€” secure key entry, callback URL, test mode. (P1)
- [ ] SMS / Communications Center â€” compose/send, templates, delivery history. (P1)
- [ ] Captive Portal Settings â€” walled garden list, portal copy, per-site mapping. (P2)
- [ ] Router Health + Live Sessions â€” heartbeat endpoint or polling, dashboard indicators. (P0)

Completed (do not build):
- [x] Packages / Plans CRUD
- [x] Voucher manager (generation & redemption)

Notes:
- Start implementation with `Routers & NAS Management` to unblock provisioning workflows.
- Reuse `Sidepanel` component for create/edit flows to avoid blank-page bugs across admin pages.
- Keep migrations idempotent and avoid recreating existing tables.

## Recommendations (based on recent evolutions)

- **Stability:** Increase `max_execution_time` in local PHP (or move heavy tasks to queued jobs) to avoid hotspot preview timeouts observed in server logs.
- **Patterns:** Enforce the `AuthenticatedLayout` + `Sidepanel` pattern for all new admin pages to prevent blank-page issues.
- **Testing:** Add at least one end-to-end CI job that runs `npm run build` and `php artisan migrate --env=testing` to catch build/migration regressions early.
- **Observability:** Add a lightweight heartbeat endpoint for each NAS/router and surface `last_seen_at` on the Routers page with health pills (online/offline/pending).
- **UX:** Match form validation/UX to existing subscriber pages (inline errors, success toasts, and consistent sidepanel controls) to reduce support friction.
- **Export/Print:** For vouchers, consider adding a PDF/PNG batch-printing endpoint that runs as a queued job and returns signed temporary download URLs.
- **Security:** Store gateway credentials encrypted (use `encrypt()` helpers) and restrict access to payment config to tenant admins only.

---

If you want, I can now scaffold the `Routers` CRUD (migration, model, controller, routes, and `resources/js/Pages/Network/Routers.vue` using the `Sidepanel` pattern) â€” shall I proceed?
---

## ðŸ”Ž Captive Portal / Themes / Packages â€” Gaps Found (codebase scan)

Summary: I reviewed the hotspot templates and related controllers/scripts. The project already includes theme models, Blade templates, a preview controller, and export scripts, but several UX, data, and operational gaps remain to make the portal match a production ISP hotspot page.

High-level gaps
- Branding & theme management UX: `HotspotTheme.config` supports `primary_color`, `logo_url`, `welcome_text` but the admin UI should expose all common fields (logo upload, hero text, contact phone, footer copy, custom CSS) so non-devs can brand themes. See [alphaconnect/app/Models/HotspotTheme.php](../../../app/Models/HotspotTheme.php#L1) and templates in [alphaconnect/resources/views/hotspot/templates](../../../resources/views/hotspot/templates/classic.blade.php#L1).
- Package data shape: Blade templates expect `price` (numeric) and `duration_hours`. Packages currently exist but admin UI and API must clearly expose `speed_mbps`, `data_limit_mb`/FUP, `billing_cycle`, and `access_type`. See model [alphaconnect/app/Models/Package.php](../../../app/Models/Package.php#L1) and migrations in [alphaconnect/database/migrations](../../../database/migrations/2026_08_13_000004_create_plans_table.php#L1).
- Voucher & purchase flows: voucher generation, batch printing, and redemption flows exist partially (`HotspotVoucher`, voucher controller) but need UI for printing formats (MikroTik voucher cards), redemption analytics, and integration with packages. See [alphaconnect/app/Models/HotspotVoucher.php](../../../app/Models/HotspotVoucher.php#L1) and controllers in [alphaconnect/app/Modules/Network/Controllers/VoucherController.php](../../../app/Modules/Network/Controllers/VoucherController.php#L1).
- Per-site settings & walled garden: `HotspotSite` exists but admin screens should expose per-site `site_code`, `html-directory` mapping, walled garden domains, and tenant contact override. See [alphaconnect/app/Models/HotspotSite.php](../../../app/Models/HotspotSite.php#L1) and exporter [alphaconnect/scripts/hotspot_export.php](../../../scripts/hotspot_export.php#L1).
- Live session / router health: dashboard is missing live session counts and router/NAS health indicators (heartbeat, last_seen). Add a lightweight websocket or polling endpoint plus NAS health table. See `Router` model and NAS migrations: [alphaconnect/app/Models/Router.php](../../../app/Models/Router.php#L1) and migrations under [alphaconnect/database/migrations](../../../database/migrations/2026_08_13_000007_create_network_services_tables.php#L1).
- Payment & M-Pesa: Daraja settings stored but need secure admin UI to set keys and a flow to purchase packages from the portal. See `billing/payment-gateways` notes in docs and look at seeders/migrations for gateway storage.

Concrete implementation tasks (prioritized)
1. Theme UX improvements (high)
	- Add admin form to edit `HotspotTheme.config` fields: `logo_url` (upload), `primary_color`, `welcome_text`, `contact_phone`, `footer_text`, custom CSS. (Files: add views/controllers under `alphaconnect/app/Http/Controllers/HotspotThemeController.php` and `alphaconnect/resources/views/hotspot/admin/`)
	- Add preview/action: reuse `HotspotPreviewController::themePreview` and add "Apply to site" button that calls `applyThemeToSite`.

2. Package model + UI polish (high)
	- Ensure `price` is numeric; expose `duration_hours`, `speed_mbps`, `data_limit_mb`, `billing_cycle`, `access_type` in the Package form (`alphaconnect/app/Modules/Network/Controllers/PackageController.php` and front-end `Packages` page under `public/build/assets/Packages-*.js`).
	- Add ability to mark a package as "Hotspot-visible" and attach packages to themes (many-to-many exists via `hotspot_theme_plan`).

3. Voucher & redemption UX (high)
	- Add batch voucher generator with printable PDF/PNG voucher sheet and CSV export. Add redemption audit trail and filtering by router/site/package. Use `HotspotVoucher` model and `VoucherController`.

4. Per-site portal settings (medium)
	- Expose `HotspotSite` settings: `site_code`, `active_theme_id`, `walled_garden` list, `portal_domain`, and tenant contact overrides. Update export to write to `public/hotspot/{site_code}` (export already does this in `HotspotPreviewController::applyThemeToSite` and `scripts/hotspot_export.php`).

5. Router / NAS management & live health (medium)
	- Add Router/NAS list with health pills (`online/offline/pending`), last_seen timestamp, and quick actions (ping/recheck). Implement a background worker or heartbeat endpoint that updates `last_seen`.

6. Login UX & purchase flow (medium)
	- Support voucher redemption input, username/password, and an in-portal purchase flow that triggers M-Pesa payment and activates package on payment callback. Ensure `hotspot.templates.*` include both voucher input and Buy buttons.

7. Export, packaging & testing (low)
	- Add tests for `scripts/hotspot_export.php` and `HotspotPreviewController::renderTemplate`. Add a command to regenerate exports per-site.

Security & operational notes
- Sanitize theme config values when rendering (Blade already does, but review any raw HTML in `config` fields). 
- Cache exported static HTML per-site and invalidate when theme or packages change.
- Ensure uploaded assets (logos) are stored under tenant-scoped storage and served with correct URLs.

Action: I appended these items here so they appear with the rest of your roadmap. If you want, I can now:
- create the admin forms and controllers for theme fields and logo upload, or
- wire the preview page to load live DB packages/themes into the `hotspot.preview` view, or
- implement the voucher batch-printing PDF generator.

Tell me which of the three to start with and I'll add the exact code changes and PR-style patch.
