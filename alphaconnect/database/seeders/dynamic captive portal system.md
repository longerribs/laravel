Build a dynamic captive portal system for the Laravel app in the alphaconnect project.

Goal:
Create a live, DB-driven captive portal that does not rely on hardcoded static HTML/CSS files as the primary source of truth. The portal should fetch config from the server and render a generic portal shell using theme settings, site overrides, and package data. Admin changes to a site or theme must reflect on the portal without manual HTML regeneration.

Project context:
- Laravel app structure already contains hotspot models, theme tables, and site/theme relationships.
- Existing relevant files:
  - app/Models/HotspotTheme.php
  - app/Models/HotspotSite.php
  - app/Models/HotspotThemeSetting.php
  - app/Http/Controllers/HotspotPreviewController.php
  - database/migrations/2026_08_14_000001_create_hotspot_sites_table.php
  - database/migrations/2026_08_14_000002_create_hotspot_theme_settings_table.php
- The app already stores:
  - theme via hotspot_themes
  - site active_theme_id via hotspot_sites
  - theme config as JSON or key/value settings

Core requirement:
Implement a dynamic portal architecture with DB-backed configuration and an API-based config source, while keeping compatibility with existing generated static hotspot pages as a fallback/legacy option.

System behavior:
1. A portal access request arrives like:
   https://portal.alphanet.co.ke/login?site_id=MOLO01&mac=...&ip=...&uamip=...&uamport=...&dst=...
2. The backend resolves site_id and loads the site.
3. The backend resolves the site's active theme and site-specific overrides.
4. The backend returns a portal config payload to the frontend or renders a generic portal shell from that config.
5. The frontend uses CSS variables and data values instead of hardcoded HTML/CSS.
6. If the admin changes the active theme or portal config, the page should reflect the new values on refresh and ideally via polling/SSE/WebSocket for live refresh while the page is open.

Implementation plan:
A. Database structure
Create or extend sensible tables to support robust theming:
- hotspot_themes:
  - id
  - tenant_id
  - name
  - slug
  - template (legacy fallback only)
  - layout
  - status
  - is_default
  - config (JSON optional)
  - timestamps
- hotspot_sites:
  - keep existing site_code, portal_id, router_id, active_theme_id
  - add support fields for:
    - brand_name
    - contact_phone
    - custom_css
    - portal_mode
    - config_overrides (JSON)
- hotspot_theme_settings:
  - keep key/value style and content settings
  - support groups like:
    - branding
    - colors
    - layout
    - ui
    - legal
    - packages
- Add new tables if needed:
  - hotspot_theme_tokens
  - hotspot_theme_assets
  - hotspot_theme_layouts
  - hotspot_portal_events or portal_config_cache if needed

B. Theme model design
Build a robust theming model:
- one theme has many settings and tokens
- site may override theme values
- support dynamic CSS variables
- support logos/backgrounds/assets
- support package/card layout and CTA configuration

C. API layer
Create endpoint(s):
- GET /api/portal-config?site_id=...
- GET /api/portal/stream?site_id=... (optional if live reload is included)
- Response should include:
  - site info
  - active theme
  - tokens (colors, fonts, radii, spacing)
  - branding (logo, welcome text, footer text, cta label)
  - packages
  - legal text / support text
  - feature flags
  - redirect target or uam parameters

D. Generic portal frontend
Build a single reusable portal shell without hardcoded theme HTML.
The portal should render from config:
- top banner / hero
- brand/logo
- welcome text
- package cards
- CTA button
- terms/legal block
- support/contact section
- footer
Use CSS variables:
:root {
  --primary-color: ...
  --secondary-color: ...
  --surface-color: ...
  --text-color: ...
  --radius: ...
  --font-family: ...
}
and inject values from theme tokens.

E. Dynamic overrides
Allow site-level overrides:
- site-specific brand_name
- support_phone
- custom welcome text
- custom logo
- custom CSS snippet
- different package list or pricing
If a site override exists, it should override theme defaults.

F. Live refresh
Implement a refresh mechanism without forcing static HTML export.
Recommended options:
- polling every 15-30 seconds for config refresh
- SSE or WebSocket if you want near-real-time updates
The admin update should trigger a config update event and the frontend should re-fetch or update DOM without full page reload.

G. Compatibility layer
Keep legacy static export support:
- existing code that writes theme html into public/hotspot/{site_code}
- keep it as fallback, but do not make it the primary source of truth
- mark old behavior as static export mode in portal_mode

H. Validation and tests
Add tests for:
- site theme resolution
- API config output
- site override precedence
- live refresh payload versioning
- default theme fallback
- invalid site_id handling

Acceptance criteria:
- Admin can change theme or site configuration from the system and the portal reflects it without editing HTML files manually.
- Portal config is loaded from server data, not hardcoded CSS/HTML.
- The system supports dynamic styling via theme tokens.
- Portal can render generic layout with DB data and CSS variables.
- The system can support both:
  - static export fallback
  - live portal config mode
- The portal can identify the site using site_id from the URL and resolve the correct theme.

Implementation notes:
- Use Laravel models and Eloquent relationships.
- Reuse existing hotspot theme/site model patterns instead of inventing a completely separate system.
- Keep generated static files only as a compatibility/export layer, not as the source of truth.
- Prefer typed config and token tables over free-form HTML hacks.
- Use clear separation:
  - site config
  - theme config
  - token values
  - assets
  - package info

Deliverables:
1. Migrations for the new schema or adjustments
2. Models + relationships
3. API controller and routes
4. Dynamic portal rendering logic
5. CSS variable-based theming
6. Admin UI controls for theme and site config
7. Tests for the new live config flow
8. Fallback support for static hotspot exports

Important:
Do not add manual template duplication per site. The portal must use a generic shell and server-sourced configuration.