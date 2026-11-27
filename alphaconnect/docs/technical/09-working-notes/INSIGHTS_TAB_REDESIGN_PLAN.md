# AlphaConnect Insights Tab Implementation Plan (Non-Conflicting with /retention)

**Reference Document:** Derived from UI designs in `analytics/` (`analyticskpi.png`, `analytics1.png`–`analytics9.png`)  
**Context:** AlphaConnect Multi-Tenant ISP Management Platform (Laravel 12 / Inertia.js / Vue 3 / ECharts / Tailwind CSS / FreeRADIUS / MikroTik RouterOS)  
**Agent Role:** Planning Agent (Architectural Design & Step-by-Step Implementation Roadmap; No application code execution in this phase)

> [!IMPORTANT]
> **Non-Conflict Routing Architecture:**  
> The existing `/retention` route (and its underlying `AnalyticsController::index` rendering `Analytics/Index.vue` for cohort retention and churn curves) remains completely untouched and dedicated to subscriber retention. This new comprehensive network, revenue, and router intelligence suite is isolated cleanly under the **`Insights`** namespace:
> - **Web Route:** `/insights` (`insights.index`)
> - **Controller:** `App\Http\Controllers\InsightsController`
> - **Inertia View:** `resources/js/Pages/Insights/Index.vue`
> - **API Endpoints:** `/insights/targets`, `/insights/export`, `/insights/top-packages`, `/insights/top-customers`
> - **Sidepanel:** `INSIGHTS` → `Insights` (linking to `/insights`, distinct from `/retention`)

---

## 1. Executive Summary & Architecture Overview

The new **Insights** tab establishes an ISP-grade Executive & Network Intelligence Command Center matching the dark-themed designs in `analytics/`. While `/retention` focuses on subscriber cohort retention matrices, **Insights** unifies commercial operations (MRR, ARPU, gross revenue, monthly target tracking, pace projections), subscriber demographics (Hotspot vs. PPPoE distribution, new additions), network telemetry (concurrency, upload/download split, 7×24 hourly traffic heatmaps, top talkers), value rankings (top-paying customers, top packages), and per-MikroTik performance benchmarking into a responsive, filterable single-pane dashboard.

All telemetry strictly respects tenant isolation, provides dual-period historical comparisons (current period bars with previous period line overlays), derives network volume from authoritative FreeRADIUS `radacct` records, adapts dynamically to light and dark themes, and handles unassigned router traffic gracefully without synthetic demo data.

---

## 2. Design System & Component Layout Analysis

Based on the 9 screenshot mockups in `analytics/`, the Insights dashboard is organized into seven distinct, sequential visual zones:

### 2.1 Zone 1: Header, Context & Global Filter Bar (`analytics7.png`, `analyticskpi.png`)
* **Breadcrumb & Title:** `INSIGHTS` over `Your network.` (accented orange highlight on "network.").
* **Context Subtitle:** Dynamic summary string: `All MikroTik routers · [Date Range] · Updated [Timestamp] Learn more ↗`.
* **Action Tools:**
  * Global Search Bar (`Search subscribers, routers, payments...` with `Ctrl+K` hotkey badge).
  * `Ask AI` button with sparkle icon.
  * `Export CSV` button with download tray icon (triggers `GET /insights/export`).
* **Filter Controls:**
  * Period Pills: `Daily`, `Weekly`, `Monthly` (default), `Yearly`, `Last Year`, `Custom` (with calendar picker icon).
  * Router Dropdown: `All routers` with options to filter by individual tenant MikroTik NAS devices.
  * Instant Refresh Action.

### 2.2 Zone 2: Top-Level KPI Summary (8-Metric Grid) (`analyticskpi.png`, `analytics1.png`, `analytics7.png`)
An 8-card grid (4 columns × 2 rows on desktop):
1. **Total / Active Subscribers:** Total count, subtitle breakdown `[X] PPPoE · [Y] Hotspot` and `+[Z] new · [Period]`.
2. **Active PPPoE / Online Now:** Real-time online count (`[X] online now`).
3. **MRR (Recurring) / Revenue:** Current revenue formatted in tenant currency (`Ksh [X]`), with subtext `ARPU Ksh [Y]`.
4. **Revenue This Month / Pace:** Current month total, projection indicator (`≈ Ksh [X] projected`), and pace vs last month (`▲/▼ [%] pace vs last mo`).
5. **New Additions (30 days):** Gross additions count with `gross additions` subtext.
6. **Churned (30 days):** Churn count with percentage `[X]% churn rate`.
7. **Net Growth (30 days):** `+[X]` with subtext `new minus churned`.
8. **Expiring in 7 Days / Overdue:** Upcoming expirations count with subtext `active, renew soon` and overdue invoice amount.

### 2.3 Zone 3: Goal Tracking (`THIS MONTH'S TARGETS`) (`analytics1.png`, `analytics7.png`)
Two prominent goal tracking cards with rolling 3-month context and modal setters:
* **Revenue Collected Target:** Displays progress against operator target (e.g., `Ksh 3,085 so far this month`), context: `You averaged Ksh 4,000 a month over the last 3 months`, with `[Set target]` button and editable target progress bar.
* **New Subscribers Target:** Displays acquired count vs goal (e.g., `16 so far this month`), context: `You averaged 5 a month over the last 3 months`, with `[Set target]` button.

### 2.4 Zone 4: Revenue & Billing Deep-Dive (`analytics1.png`, `analytics2.png`)
* **Payments Trend Chart:**
  * Service filter pills: `All`, `Hotspot`, `PPPoE`.
  * Dynamic delta badge: `▲ [X]%` growth vs previous period.
  * Dual-series composite EChart: Current period bars (orange gradient) superimposed over Previous period line (dotted/marked gray line).
  * Footer summary: `This period Ksh [X]` vs `Prev Ksh [Y]`.
* **Top Packages (Value Ranking):**
  * Horizontal ranked progress bars with revenue and subscriber counts.
  * Interactive hover card tooltip showing rank, package name, revenue, and subscriber volume.
  * `View top 50` button linking to a slide-over drawer or modal (`/insights/top-packages`).
* **Top Customers (Value Ranking):**
  * Ranked list of highest-paying customers with handle/phone, payment count, and total spend bars.
  * `View top 50` button (`/insights/top-customers`).
* **Revenue Mix Donut Chart:**
  * Center total: `Ksh [X] TOTAL`.
  * Breakdowns: Hotspot vs. PPPoE with percentage, transaction count, and average transaction amount.
* **Payment Methods Donut Chart:**
  * Center total with breakdown: Mobile Money (M-Pesa) vs. Voucher vs. Cash/Direct.

### 2.5 Zone 5: Subscribers Breakdown (`analytics3.png`)
* **Subscribers by Type Donut:** Hotspot vs. PPPoE share with center total.
* **New Subscribers Trend Chart:** Dual-series bar + line chart showing customer acquisition trajectory over the selected period with growth percentage and previous period comparison.

### 2.6 Zone 6: Network Telemetry & Utilization (`analytics4.png`, `analytics5.png`, `analytics9.png`)
* **Active Sessions Trend:** Concurrency over time (bars for current, line for previous) with `peak [X]` sessions indicator.
* **Data Usage Trend:** Bandwidth consumed over time (GB/TB scale) with current vs. previous period comparison line and percentage growth.
* **Upload vs. Download Donut:** Total GB in center, breakdown showing Download GB vs Upload GB with percentage shares.
* **Usage by Plan:** Bandwidth consumption distributed across package profiles (with explicit empty state: `No per-plan traffic recorded.`).
* **Top Talkers Ranking:** Highest bandwidth consuming subscribers ranked with horizontal data bars (in GB).
* **Traffic Heatmap (7 × 24 Matrix):**
  * Y-axis: Days of week (`Mon` to `Sun`).
  * X-axis: Hours of day (`00` to `23`).
  * Shaded grid cells reflecting user concurrency / traffic intensity with color scale from subtle dark charcoal to high-intensity neon orange.

### 2.7 Zone 7: MikroTik Router Performance (`analytics6.png`)
* **Router Performance Table:**
  * Header note: `Revenue, sessions, and data per router · Ksh [X] not linked to a router`.
  * Columns: `ROUTER`, `STATUS` (Online/Offline), `SUBS`, `REVENUE`, `SESSIONS`, `DATA`, `SHARE`.
  * Unassigned Row: `Not linked to a router` capturing revenue and traffic from unassigned vouchers or headless gateways, ensuring total mathematical reconciliation with tenant aggregates.

---

## 3. Data Flow & Authoritative Sources

| Metric / Section | Primary Data Source | Secondary / Correlation Source | Logic & Boundary Rules |
| :--- | :--- | :--- | :--- |
| **Active Subscribers** | `customers` table scoped to `tenant_id` | `subscriptions` (PPPoE) & `hotspot_accesses` (Hotspot) | Deduplicated by verified customer identity; distinguish Hotspot vs. PPPoE. |
| **Online Now** | RouterOS live API via `ActiveSessionsController` | FreeRADIUS `radacct` (`acctstoptime IS NULL`) | Live socket check is authoritative; FreeRADIUS provides fallback; zero if router unreachable. |
| **Revenue & MRR** | `payments` & `trans_actions_ke` tables | `subscriptions.plan_id` (PPPoE recurring) | Sum completed payments within date window; MRR calculated from active recurring PPPoE subscriptions. |
| **Monthly Targets** | `tenant_insights_targets` table | 3-month trailing rolling average from `payments` & `customers` | Persist operator targets per tenant/month/year; compute 3-month historical benchmark automatically. |
| **Data Usage (Total/Up/Down)** | FreeRADIUS `radacct` table on `radius` connection | `v_active_radius_sessions` view | `SUM(acctinputoctets)` for upload, `SUM(acctoutputoctets)` for download. Scale dynamically (MB/GB/TB). |
| **Active Sessions & Peak** | FreeRADIUS `radacct` (`acctstarttime`, `acctstoptime`) | RouterOS historical snapshots | Group active timestamps into period intervals; determine maximum concurrent sessions for the period. |
| **Traffic Heatmap** | FreeRADIUS `radacct` session interval overlaps | `acctstarttime` and `acctstoptime` | Calculate distinct active usernames bucketed into day-of-week (0–6) and hour-of-day (0–23). |
| **Top Packages** | `trans_actions_ke` / `hotspot_accesses` / `subscriptions` | `plans` table | Group by `plan_id`, sum revenue and count unique customer IDs. |
| **Top Customers** | `payments` joined with `customers` | `trans_actions_ke` | Group by `customer_id`, sum `amount`, count payments, sort descending, limit 6 (or 50 in modal). |
| **Top Talkers** | FreeRADIUS `radacct` grouped by `username` | `radius_identities` / `customers` | Correlate `username` to customer handle/name, sum octets, sort descending. |
| **MikroTik Performance** | `routers` joined with `network_services`, `hotspot_accesses`, and `radacct.nasipaddress` | `routers.management_ip` | Match `radacct.nasipaddress` or service `router_id`; report unmatched records under "Not linked to a router". |

---

## 4. Step-by-Step Implementation Roadmap

```mermaid
flowchart TD
    Step1["Step 1: Database & Model Support for Targets (tenant_insights_targets)"] --> Step2["Step 2: Insights Data Aggregation Services"]
    Step2 --> Step3["Step 3: InsightsController & Routes (/insights)"]
    Step3 --> Step4["Step 4: CSV Export & Drill-down Endpoints"]
    Step4 --> Step5["Step 5: Theme-Aware Architecture & Sidepanel (INSIGHTS)"]
    Step5 --> Step6["Step 6: Vue Component Implementation (Pages/Insights/Index.vue)"]
    Step6 --> Step7["Step 7: Automated Feature Tests"]
```

### Step 1: Database & Model Support for Monthly Targets
* **Goal:** Enable storing and retrieving operator revenue and subscriber goals per tenant and calendar month.
* **Tasks:**
  * Create migration for `tenant_insights_targets` table. Columns: `id`, `tenant_id`, `year`, `month`, `target_revenue` (decimal), `target_subscribers` (int), `timestamps`. Composite unique index on `(tenant_id, year, month)`.
  * Create Eloquent model `App\Models\InsightsTarget`.
  * Add API mutation route `POST /insights/targets` (`insights.targets.store`) to persist target changes made via the UI modal.

### Step 2: Insights Backend Aggregation Services (`app/Services/Insights/` or `app/Services/Analytics/`)
* **Goal:** High-performance, isolated domain services without touching or modifying `/retention` services:
  1. `NetworkTelemetryService`:
     * Queries FreeRADIUS `radacct` for bandwidth (upload vs download), concurrency counts, peak session calculation, and top talkers.
     * Computes the 7×24 hourly traffic heatmap (distinct users by weekday 0–6 and hour 0–23).
  2. `RevenueAnalyticsService`:
     * Computes gross revenue, MRR, ARPU, mid-month projected pace, payment method distribution, top packages, and top customers.
     * Builds the dual-series payments trend (current period daily/weekly bins vs previous period comparison bins).
  3. `RouterPerformanceService`:
     * Aggregates revenue, active subscriber counts, session totals, and data transfer per tenant MikroTik router.
     * Calculates the unlinked router delta (`Ksh [X] not linked to a router`) to guarantee mathematical parity.
  4. `InsightsTargetService`:
     * Computes trailing 3-month rolling averages for revenue and new additions to populate benchmark context cards.

### Step 3: Dedicated Controller & Isolated Routes (No Conflict with `/retention`)
* **Goal:** Create `InsightsController` under `app/Http/Controllers/InsightsController.php` with zero collision with `AnalyticsController` or `/retention`.
* **Tasks:**
  * In `routes/web.php`:
    ```php
    // Insights (Command Center & Network Telemetry)
    Route::get('/insights', [\App\Http\Controllers\InsightsController::class, 'index'])->name('insights.index');
    Route::post('/insights/targets', [\App\Http\Controllers\InsightsController::class, 'saveTargets'])->name('insights.targets.store');
    Route::get('/insights/export', [\App\Http\Controllers\InsightsController::class, 'export'])->name('insights.export');
    Route::get('/insights/top-packages', [\App\Http\Controllers\InsightsController::class, 'topPackages'])->name('insights.top-packages');
    Route::get('/insights/top-customers', [\App\Http\Controllers\InsightsController::class, 'topCustomers'])->name('insights.top-customers');
    ```
  * Note: The existing `/retention` route remains intact:
    ```php
    Route::get('/retention', [\App\Http\Controllers\AnalyticsController::class, 'index'])->name('analytics.retention');
    ```
  * The new controller handles parameters: `period` (`daily`, `weekly`, `monthly`, `yearly`, `last_year`, `custom`), `service` (`all`, `hotspot`, `pppoe`), and `router_id`.
  * Computes prior period window with `DateWindowHelper` and passes complete reactive props to Inertia.

### Step 4: CSV Export & Drill-down Endpoints
* **Goal:** Support data export and modal deep-dives.
* **Tasks:**
  * Implement `GET /insights/export` streaming formatted CSV with active filter metadata.
  * Implement `GET /insights/top-packages` and `GET /insights/top-customers` returning up to top 50 items for modal sheets.

### Step 5: Sidepanel Integration & Theme-Aware Architecture (Light & Dark Modes)
* **Goal:** Position the feature under `INSIGHTS` in the sidepanel and guarantee flawless theme switching.
* **Sidepanel Navigation Integration:**
  * **Section Header:** `INSIGHTS`
  * **Sidebar Item:** `Insights` (or `Network & Revenue`), linking to `route('insights.index')` with active route indicator.
  * Note: `/retention` can remain as `Retention & Growth` under `INSIGHTS` or as a sub-item, eliminating any confusion or routing conflicts.
* **Theme-Aware System:**
  * Extract root CSS tokens into reactive `themeTokens` (`--brand`, `--surface-card`, `--text-main`, `--text-muted`, `--border-card`).
  * Attach a `MutationObserver` on `document.documentElement` (`data-theme`) to dynamically re-render ECharts with new color options whenever dark/light mode toggles.
  * Enforce WCAG AA contrast standards across both light (`#ffffff` surfaces) and dark (`#0b1120` surfaces) modes.

### Step 6: Frontend Components & ECharts (`resources/js/Pages/Insights/`)
* **Goal:** Implement the new Vue 3 page in its own dedicated directory `resources/js/Pages/Insights/Index.vue`.
* **Component Breakdown:**
  1. `InsightsHeader.vue`: Filter pills, router dropdown, search input (`Ctrl+K`), export button.
  2. `InsightsKpiGrid.vue`: 8-metric responsive card grid with projected revenue and pace indicators.
  3. `InsightsTargets.vue`: Interactive monthly revenue and subscriber target progress cards with modal editor.
  4. `PaymentsTrendCard.vue` & `SessionTrendCard.vue`: Composite dual-series ECharts (orange gradient bars + previous-period comparison line).
  5. `RankedListCard.vue`: Reusable horizontal progress bar ranking list for top packages, customers, and top talkers.
  6. `DonutMetricCard.vue`: Reusable donut chart with center total for Revenue Mix, Payment Methods, Subscribers by Type, and Upload vs Download.
  7. `TrafficHeatmap.vue`: 7×24 hourly activity heatmap matrix with theme-adaptive intensity color scaling.
  8. `RouterPerformanceTable.vue`: Per-NAS performance table with online/offline status badges and percentage share progress bars.
  9. `TopItemsModal.vue`: Modal drawer displaying expanded top 50 packages or customers.

### Step 7: Automated Test Suite & Quality Assurance
* **Goal:** Ensure complete test coverage and verify non-interference with `/retention`.
* **Feature Tests (`tests/Feature/Insights/`):**
  * `InsightsRoutingNonConflictTest`: Verifies that `/insights` and `/retention` both return HTTP 200 with their respective distinct Inertia components (`Insights/Index` vs `Analytics/Index`).
  * `InsightsTenantIsolationTest`: Verifies strict tenant scoping across all KPI queries and router filters.
  * `InsightsMetricsCalculationTest`: Validates MRR, ARPU, 3-month trailing target averages, and unlinked router math.
  * `InsightsTargetsTest`: Verifies saving and retrieving monthly revenue and subscriber goals.
  * `InsightsExportTest`: Verifies CSV streaming output.

---

## 5. Edge Cases & Defensive Requirements

1. **Routing & Cache Collisions:**
   * `/analytics` previously redirected to `/retention`. Keep that redirect intact, and point new navigation explicitly to `/insights`.
2. **Unlinked Router Transactions:**
   * M-Pesa payments or captive portal purchases lacking a router assignment are bucketed into "Not linked to a router" so totals reconcile mathematically.
3. **Missing FreeRADIUS Accounting:**
   * Open sessions or unreachable NAS devices use `COALESCE` with 0 to prevent null errors; active sessions are cross-referenced with RouterOS live state where possible.
4. **Timezone Normalization:**
   * FreeRADIUS UTC timestamps are converted to `$tenant->timezone ?? 'Africa/Nairobi'` prior to daily bucketing or 7×24 heatmap slotting.
5. **Brand New Tenant Graceful Empty States:**
   * Clean empty states render across all cards (e.g. "No per-plan traffic recorded") with zero division-by-zero or NaN issues in ARPU and percentage deltas.
