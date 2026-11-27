# Dashboard Performance & LCP Optimization Plan

## Summary

This plan outlines a comprehensive, end-to-end performance overhaul of the `/dashboard` route to reduce the Largest Contentful Paint (LCP) from **8.3s** to **< 1.5s**, slash server Time to First Byte (TTFB) to **< 100ms**, and eliminate database strain. The approach combines backend SQL query consolidation (replacing 40+ sequential queries and looped table scans with 3–4 batched queries), a tenant-isolated file-backed JSON snapshot cache layer (as established in `dashboard-json-cache-plan.md`), client-side bundle slimming (tree-shaking ECharts and lazy-loading secondary widgets via `defineAsyncComponent`), and rendering a lightweight initial shell inside `<div id="app">` to ensure immediate visual paint before client-side hydration.

---

## 1. Problem Analysis & Root Cause

| Area | Current State | Impact on Performance & LCP |
|---|---|---|
| **Backend TTFB** | Executes **35–40+ synchronous SQL queries** per request in `BillingController::dashboard()`: 6 customer counts, 5 payment sums, 2 invoice sums, and **23 loop queries** for month, week, today, and year charts using unindexed SQL date functions (`MONTH()`, `whereDate()`). | Server takes 1.5s–3.5s just to assemble data before sending the first byte of HTML to the browser. |
| **Data Caching** | Zero caching layer; every page refresh re-queries the entire dataset from MySQL/MariaDB. | Repeated database load, vulnerability to traffic spikes, and slow navigation. |
| **Payload Size** | Full JSON payload containing all historical series, recent invoices, and activity feed is rendered into the `<div id="app" data-page="...">` HTML attribute. | Inflates initial HTML document size and delays DOM parsing. |
| **JS Bundle & LCP** | Full Apache ECharts (`import * as echarts from 'echarts'`) is imported synchronously at the top of the component bundle (~800KB–1MB uncompressed). All child components (`ElaraChatWidget`, `DashboardHeroCard`, `Sidepanel`) mount synchronously. | DevTools marks `<div id="app">` as LCP (8.3s) because the browser screen is blank until the entire JavaScript bundle downloads, executes, and mounts. |
| **External Network** | `DashboardHeroCard.vue` fires an un-cached external API request to Open-Meteo on mount. | Competes with client-side thread resources during initial rendering. |

---

## 2. Implementation Steps (Ordered)

### Phase 1: Backend Query Consolidation & Scoping

1. **Consolidate Customer Telemetry into a Single Conditional Aggregation**:
   - Replace 6 separate `Customer::where(...)->count()` queries with 1 grouped/conditional SQL query:
     - `total_customers`, `active_customers`, `suspended_customers`, `pending_customers`, `pppoe_customers`, `hotspot_customers`.
2. **Consolidate Live Revenue Aggregates**:
   - Query `Payment` table for `tenant_id` within the bounding date range (start of year to now) in a single query with conditional sums for `today`, `yesterday`, `this_week`, `this_month`, and `this_year`, instead of 5 separate full table queries.
3. **Eliminate the 23 Looped Chart Queries**:
   - **Month Chart (last 6 months)**: Execute a single query grouped by `DATE_FORMAT(created_at, '%Y-%m')` for the 6-month window; map results to month labels in PHP memory.
   - **Week Chart (Mon–Sun)**: Execute a single query grouped by `DATE(created_at)` for the current week window; map to days in memory.
   - **Today Chart (hourly slices)**: Execute a single query grouped by `HOUR(created_at)` for today's date; bucket into the 4-hour slices in memory.
   - **Year Chart (Q1–Q4)**: Compute from the monthly grouped dataset or a single `QUARTER(created_at)` query.
4. **Fix Potential N+1 Queries & Scoping Leaks**:
   - Eager-load `subscription.plan` directly alongside `customer.subscriptions.plan` in recent invoices.
   - Scope `SupportTicket` queries strictly to the active `$tenantId` (resolving a cross-tenant data leak).

---

### Phase 2: File-Backed JSON Snapshot Cache Layer (`dashboard-json-cache-plan.md`)

5. **Create `DashboardCacheService` (`app/Services/Dashboard/DashboardCacheService.php`)**:
   - **Tenant-Scoped Storage**: Store JSON files in `storage/app/cache/dashboard/tenant_{tenantId}.json`.
   - **Cache Key Differentiation**: Distinguish active vs. expired license states to prevent serving stale active metrics to expired accounts.
   - **TTL & Stale Grace Policy**:
     - Fresh TTL: 45–60 seconds.
     - Stale Grace: 180 seconds (serve stale data while rebuilding asynchronously or rebuild if expired).
   - **Atomic Writes**: Write to a temporary file (`tenant_{tenantId}.json.tmp`) and atomically rename to avoid corrupted partial reads.
   - **Graceful Degradation**: If storage is unwritable or JSON is corrupted, catch the exception, log a warning, and fall back directly to database computation.
6. **Hook Invalidation into Mutation Lifecycle**:
   - Create a central invalidator method: `DashboardCacheService::invalidateTenant($tenantId)`.
   - Trigger invalidation on:
     - Payment completion/reversal (`Payment` model observer / webhook / controller).
     - Invoice creation or status update (`Invoice`).
     - Customer creation, status update, or suspension (`Customer`).
     - Plan changes or license updates.
7. **Integrate Cache Layer in `BillingController::dashboard()`**:
   - Check `DashboardCacheService` at the start of the action; if a valid snapshot exists, return immediately, skipping all DB aggregation logic.

---

### Phase 3: Frontend Bundle, LCP & Asset Optimization

8. **Tree-Shake & Modularize ECharts**:
   - Refactor `resources/js/Components/EChart.vue`:
     - Replace `import * as echarts from 'echarts'` with granular imports from `echarts/core`:
       - `CanvasRenderer`
       - `LineChart`, `BarChart`, `PieChart`
       - `GridComponent`, `TooltipComponent`, `LegendComponent`
     - Reduces ECharts chunk size by ~60–70%.
9. **Code-Split Non-Critical Dashboard Components**:
   - In `Dashboard.vue`, convert auxiliary components to dynamic asynchronous imports:
     ```js
     const EChart = defineAsyncComponent(() => import('@/Components/EChart.vue'));
     const ElaraChatWidget = defineAsyncComponent(() => import('@/Components/ElaraChatWidget.vue'));
     const Sidepanel = defineAsyncComponent(() => import('@/Components/Sidepanel.vue'));
     ```
   - Allows the critical above-the-fold hero card and KPI tiles to render without waiting for chart/chat scripts to parse.
10. **Defer External API Calls in `DashboardHeroCard.vue`**:
    - Wrap the Open-Meteo weather fetch in a `requestIdleCallback` or run after initial mount, and cache the temperature in `sessionStorage` (30-minute expiration) to avoid redundant third-party network overhead on each navigation.
11. **Initial Layout Shell / Skeleton in Blade**:
    - In `resources/views/app.blade.php`, render a lightweight CSS skeleton/brand placeholder inside `<div id="app">`:
      - Provides an immediate First Contentful Paint (<200ms).
      - Eliminates the white screen flash while Vue initializes, significantly improving perceived performance and Core Web Vitals.
12. **Leverage Inertia v2 Deferred Props for Heavy Subsets (Optional/Progressive)**:
    - Utilize `Inertia::defer()` for `revenueCharts` and `activityFeed` so that the primary KPI cards and Hero Card render in the very first paint frame, with chart payloads streamed immediately afterward.

---

### Phase 4: Testing, Benchmarking & Safety

13. **Benchmark Query Count & TTFB**:
    - Verify database queries drop from ~40 to 3–4 on cache miss/rebuild, and **0 queries** on cache hits.
    - Confirm TTFB drops to < 100ms.
14. **Measure Core Web Vitals in Chrome DevTools**:
    - Re-run Lighthouse / Performance profiler on `/dashboard`.
    - Verify Largest Contentful Paint (LCP) drops from **8.3s** to **< 1.5s**.
15. **Verify Multi-Tenant Isolation & Mutation Invalidation**:
    - Confirm Tenant A cannot access Tenant B's cache files.
    - Test payment creation to verify immediate cache invalidation and updated KPI numbers.

---

## 3. Operational Edge Cases to Handle

1. **Cache Stampede (Thundering Herd)**:
   - If multiple operators or tabs request `/dashboard` when the cache expires, all could trigger an expensive rebuild simultaneously.
   - *Mitigation*: Implement a per-tenant mutex lock (`Cache::lock("dashboard_lock_{$tenantId}", 10)`) during the rebuild process.
2. **License Status Transitions**:
   - When a tenant's license expires or is renewed, the dashboard UI changes completely (blocking modal vs unlocked dashboard).
   - *Mitigation*: Ensure the cache key incorporates the license state or explicitly invalidate the cache upon license status changes.
3. **Read-Only / Permission-Restricted Storage**:
   - On some hosting environments, directory permissions on `storage/app/cache` may fail.
   - *Mitigation*: Wrap file operations in `try/catch`; log errors without terminating the request, falling back safely to direct SQL execution.
4. **Timezone Discrepancies**:
   - Grouping payments by date (`DATE(created_at)`) using MySQL server time may misalign with the tenant's local business day.
   - *Mitigation*: Align SQL queries with the tenant's configured timezone or Carbon timezone bounds.
5. **Zero / Sparse Data Scenarios**:
   - New tenants with 0 customers or 0 payments should not encounter division-by-zero errors when calculating ARPU or percentages in memory.

---

## 4. Open Questions

1. **Inertia v2 Deferred Props vs. Unified Cached Snapshot**:
   - Should we keep the single cached payload structure (returning everything at once from the fast JSON snapshot), or split the charts into `Inertia::defer()`?
   - *Recommendation*: Start with the fast unified JSON snapshot. Serving a pre-computed JSON file from disk takes <15ms, which may render deferred props unnecessary while avoiding multiple roundtrips.
2. **Weather Telemetry in Dashboard Hero Card**:
   - Is external weather telemetry essential, or should it be cached locally in `sessionStorage` with a 30-minute TTL to prevent third-party network blocking?
3. **Invalidation Scope**:
   - Are payments and customer registrations centralized through standard Laravel events/models, or are there direct raw DB inserts (e.g. M-Pesa IPN callbacks) that need explicit invalidation hooks added?

