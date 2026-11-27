# Dashboard JSON Cache Plan

## Summary

Add a lightweight cache layer in front of the expensive dashboard aggregation queries while preserving the current Laravel + Inertia model. The dashboard will remain server-rendered, but the expensive payload will be cached as a JSON snapshot and refreshed on a controlled TTL. This keeps the dashboard fast, reduces database pressure, and avoids the complexity and UI churn of client-side polling while still keeping the numbers current enough for real production use.

This is the right production pattern for this project: keep the current server-side dashboard design, add cache-first data loading, and invalidate aggressively on meaningful mutation events.

## Goal

Preserve the current design and performance characteristics while improving responsiveness:

- keep the dashboard on the web route using Laravel + Inertia
- reduce repeated expensive DB queries
- keep the dashboard fresh enough for day-to-day admin decisions
- avoid client-side polling loops and DOM churn
- prevent stale or inconsistent data after updates
- maintain clean invalidation logic with minimal operational surprises

## Why this is the best pattern for this codebase

This app already follows a server-rendered admin dashboard pattern, not a live telemetry dashboard model. That means the most efficient production improvement is not a new `fetch()` polling system; it is a disciplined cache layer at the dashboard data boundary.

This approach improves:

- repeat page load speed
- database throughput under steady traffic
- server stability during peak usage
- predictability of freshness and invalidation
- compatibility with the current Inertia props contract

The design remains simple, debuggable, and aligned with the existing architecture.

## Production design

### 1. Cache boundary

Put the cache in front of the expensive aggregation logic inside the dashboard request pipeline. The ideal location is at the controller/service boundary, before the heavy dashboard queries run.

Responsibilities:

- build a tenant-scoped cache key
- read JSON from the local filesystem cache store
- validate the cache payload shape
- check freshness and stale windows
- write a new snapshot atomically after rebuild
- invalidate cache on write events that affect dashboard numbers

### 2. Storage model

Use Laravel’s file-based storage layer, not a custom app-wide storage hack. Store JSON snapshots under a controlled path such as:

- `storage/app/cache/dashboard/`
- or a dashboard-specific subfolder within the local app storage area

Keep the cache data out of the public directory and keep one snapshot per tenant/view.

Example cache keys:

- `dashboard:tenant:{tenantId}:overview`
- `dashboard:tenant:{tenantId}:full`
- `dashboard:tenant:{tenantId}:summary`

This avoids a single global cache file and prevents cross-tenant bleed.

### 3. Payload shape

Store the payload in the same JSON shape expected by the current dashboard component so the controller can return it directly to Inertia without front-end changes.

Example structure:

```json
{
  "generated_at": "2026-11-01T12:00:00Z",
  "expires_at": "2026-11-01T12:01:00Z",
  "tenant_id": 1,
  "licenseState": { "status": "active" },
  "stats": { "totalCustomers": 120 },
  "activityFeed": [],
  "recentInvoices": [],
  "plans": [],
  "revenueChart": [],
  "revenueCharts": {}
}
```

This keeps the controller logic and Vue props contract stable.

## Refresh policy

Use a simple but realistic production rule:

- fresh cache: serve cached payload immediately
- stale-but-acceptable cache: serve cache while scheduling a refresh
- expired cache: rebuild synchronously before responding

Recommended defaults:

- TTL: 30–60 seconds for summary metrics
- stale grace: 2–5 minutes
- hard expiry: beyond grace period, rebuild immediately

This gives a stable dashboard while still keeping the numbers close to current.

## Implementation steps

### Step 1: Identify the expensive dashboard payload

Audit the current `BillingController::dashboard()` method and isolate the expensive query blocks that are repeated and reused across page loads.

Primary candidates:

- customer totals and statuses
- payment revenue aggregates
- invoice summaries
- plan and router counts
- chart month/week/day series
- recent invoice mapping and activity feed generation

These are the most suitable for the cache layer.

### Step 2: Add a dedicated cache service

Create a dedicated dashboard cache service in the current Laravel app structure, for example under the services layer.

Responsibilities:

- resolve a tenant- and view-specific cache key
- read and decode the cached JSON snapshot
- validate structure and freshness
- decide whether to serve, refresh, or rebuild
- write updated snapshots atomically
- expose explicit invalidation methods

Keep this service narrow and purpose-specific; do not turn it into a general cache abstraction.

### Step 3: Apply the cache check before the expensive queries

At the start of `BillingController::dashboard()`, call the cache service before running the heavy aggregation logic.

Flow:

1. Resolve tenant
2. Generate cache key
3. Load JSON snapshot
4. If valid and fresh, return cached payload
5. If stale but within grace, serve stale data and trigger refresh
6. If expired or invalid, rebuild and save

This preserves the existing server-side flow and avoids changing the front-end contract.

### Step 4: Write the rebuilt payload atomically

After the dashboard payload is built, write JSON to disk in a safe, production-grade way:

- write to a temp file in the same folder
- flush and close the file
- move it into place atomically
- validate the output before returning it

This avoids corrupt or partially-written cache files.

### Step 5: Keep invalidation event-driven

The cache should be cleared immediately when business data changes. This is essential so the dashboard does not serve stale numbers after a payment, invoice, or customer change.

Mutation events that should invalidate the dashboard cache:

- payment completed / failed / refunded / reversed
- invoice created, updated, paid, or cancelled
- customer created, updated, suspended, or reactivated
- plans/packages changed
- router or session-level network metrics updated
- hotspot voucher redemption or generation changes
- support ticket or operational changes included in the dashboard
- tenant/license state changes

Use explicit invalidation methods instead of sweeping time-based deletes.

Recommended API style:

- `clearTenantDashboard($tenantId)`
- `clearDashboardView($tenantId, 'overview')`
- `clearDashboardForMutation($tenantId, $eventType)`

### Step 6: Handle stale-but-acceptable responses carefully

If a cache snapshot is slightly stale, the system should still return something useful without blocking the user. This is a valid production pattern for summary dashboards.

Recommended behavior:

- stale within grace period: serve cache immediately
- schedule a background refresh, if the system supports it
- if background refresh is unavailable: rebuild on next request once expired

This prevents jitter without letting the dashboard become noticeably stale.

### Step 7: Keep the Inertia contract unchanged

Do not change the Vue component contract unless absolutely required. The controller should still return the same payload structure that the component already expects.

The current object keys should remain stable:

- `licenseState`
- `stats`
- `activityFeed`
- `recentInvoices`
- `plans`
- `revenueChart`
- `revenueCharts`

This keeps the app design cohesive and avoids front-end rework.

## Operational edge cases

### 1. Corrupted or unreadable cache files

If the cache file exists but is invalid JSON, unreadable, or malformed:

- treat the cache as a miss
- rebuild from the database
- overwrite the invalid file safely

This avoids fatal errors and keeps the app resilient.

### 2. Partial writes during rebuild

The main production risk is an interrupted write creating a half-written file.

Mitigation:

- write to a tmp file
- validate the content
- atomically move to final path

### 3. Concurrent request storms

If several users hit the dashboard at once after expiry, the app can trigger multiple expensive rebuilds.

Mitigation:

- use a per-tenant lock or file lock during rebuild
- keep rebuild time as short as possible
- avoid broad cache invalidation when a single widget changes

This is a standard single-flight problem and should be solved simply.

### 4. Multi-tenant correctness

Never use a single global dashboard file.

Use tenant-aware keys and ensure that license-gated and expired-license states are also isolated per tenant.

### 5. License state responses

The dashboard has a special expired-license path. This response must not accidentally reuse the standard metrics snapshot after a license change.

That means the cache key or invalidation path must include the relevant license state so stale “active” data is not served after expiry or renewal.

### 6. High-churn metrics

Some dashboard values change quickly: payments, invoice status, customer activity, new vouchers, and live session counts.

Production guidance:

- keep summary metrics cached for a short TTL
- use tighter invalidation for high-churn areas
- only use longer cache windows for less volatile blocks

### 7. File system permissions and storage errors

The app must degrade gracefully if the cache folder is not writable.

Behavior should be:

- log a warning
- fall back to direct DB computation
- continue serving the dashboard without crashing

### 8. Cache staleness after mutation

The biggest real-world issue is stale data after a mutation. This is prevented by aggressive invalidation on business write paths. If invalidation is missed, the dashboard becomes unreliable.

Therefore, invalidation must be treated as a required part of the write flow, not a nice-to-have.

## Recommended cache policy

### Default policy

- cache key: `dashboard:tenant:{tenantId}:overview`
- TTL: 45 seconds
- stale grace: 180 seconds
- invalidation: event-driven and explicit
- write mode: atomic JSON snapshot

### For high-churn subsets

If certain blocks are more sensitive, split them into separate cache entries rather than forcing the entire dashboard to refresh together.

Examples:

- `dashboard:tenant:{tenantId}:revenue`
- `dashboard:tenant:{tenantId}:activity`
- `dashboard:tenant:{tenantId}:invoice-summary`

This reduces unnecessary rebuilds while keeping the core dashboard response fast.

## Invalidation strategy

The dashboard cache should be cleared whenever the numbers behind it change. These are the most important triggers:

- payment lifecycle updates
- invoice lifecycle updates
- customer lifecycle updates
- plan/package changes
- router and network status changes
- voucher generation and redemption changes
- support data included in the dashboard
- tenant or license status changes

Build a dashboard invalidation helper and call it centrally from those mutation flows so you do not forget a path.

## Testing plan

### Unit tests

- valid cache writes and reads correctly
- invalid JSON triggers rebuild
- stale snapshots obey the grace period
- tenant-specific keys do not collide
- invalidation clears the correct tenant cache

### Feature tests

- dashboard loads from cache on repeat requests
- expired cache rebuilds successfully
- license-gated dashboard states still behave correctly
- payment or invoice mutation invalidates dashboard cache

### Integration checks

- repeated dashboard page loads show lower database query count
- payload structure remains compatible with the Vue component
- no regression in dashboard rendering or prop requirements

## Rollout plan

### Phase 1: Safe rollout

- add the cache service and file-based storage path
- keep the existing dashboard logic intact
- use conservative TTL values and explicit invalidation
- monitor page load latency and query count

### Phase 2: Tune operational values

- adjust TTL for invoice, revenue, and summary-heavy sections
- refine stale grace windows based on real traffic
- detect whether some connected widgets need narrower cache scopes

### Phase 3: Tighten and simplify

- keep cache invalidation centralized
- remove any redundant rebuilds or duplicate data paths
- keep the design simple and predictable for future developers

## Risks and mitigations

### Risk: stale dashboard numbers
Mitigation: short TTL and explicit invalidation on write paths.

### Risk: cache stampede
Mitigation: per-tenant lock and single-flight rebuild guard.

### Risk: cache corruption
Mitigation: atomic writes and validation before serving.

### Risk: file permission issues
Mitigation: fail open to direct DB query and log the warning.

### Risk: over-caching too much data
Mitigation: cache the expensive dashboard payload only, not every tiny widget independently unless the metric is highly volatile.

## Recommendation

Implement a file-backed JSON cache at the dashboard payload layer, not a client-side polling system. This preserves the existing Laravel + Inertia app design and gives the production benefits you want:

- fewer DB queries
- faster loads
- lower server pressure
- stable behavior
- no UI flicker from client refetch loops
- strong invalidation control

This is the right production compromise for a summary/admin dashboard that is mostly read-heavy and only needs freshness in the tens-of-seconds range.

## Open questions

1. Should the initial implementation cache only the full dashboard payload, or also split high-churn sections like revenue and recent activity into separate cache entries?
2. What is the acceptable freshness target in production: 30 seconds, 60 seconds, or 120 seconds?
3. Are all write paths that affect dashboard numbers already centralized enough to invalidate the cache reliably?
4. Is the project ready to use the local file-based cache without needing any external system?

## Suggested next step

Implement the cache service around `BillingController::dashboard()` first, then validate the dashboard still renders correctly and that repeated page loads produce measurably fewer database queries.
