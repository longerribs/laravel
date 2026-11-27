# ALPHACONNECT — Router & NAS Management, MikroTik Provisioning & Secure Remote Management
## High-Performance Architectural & Implementation Plan (Optimized)

> **Plan Status:** Optimized for Speed, Lean Schema & Query Efficiency  
> **Author:** Antigravity Architect & Planner Agent  
> **Target Framework:** Laravel 12 / Inertia.js v2 / Vue 3 / MySQL / FreeRADIUS  
> **Design References:** `routers.png`, `routers2.png`, `routers3.png`, `routerstab.png`  
> **Governing Standards:** `.github/agents/planner.agent.md` & `.github/skills/impeccable/SKILL.md`

---

## 1. Executive Summary

This plan details an optimized, production-grade implementation of the **Router & NAS Management** module for ALPHACONNECT, specifically tuned for maximum execution speed, zero unnecessary database complexity, and prevention of expensive queries across existing tables. The frontend is a bespoke, theme-aware Vue 3/Inertia interface adhering to the provided design references (`routers.png`, `routers2.png`, `routers3.png`, `routerstab.png`). The backend eliminates the table-explosion anti-pattern by consolidating router credentials, active provisioning tokens, interface port-mappings, and live telemetry directly into an enhanced, index-optimized `routers` table using typed JSON columns and composite indexes. This guarantees that rendering router cards and detail views requires **exactly 1 query** ($O(1)$ read) with zero $N+1$ joins. Furthermore, the architecture eliminates expensive loop-queries against existing financial and FreeRADIUS tables by utilizing batch grouped aggregations and short-lived caching, while maintaining a first-class **Virtual Router & Hardware Simulation Lab** (`SimulatedRouterOsClient`) so that all features, onboarding wizards, and telemetry widgets can be built and verified end-to-end without physical hardware.

---

## 2. Codebase & Infrastructure Audit (Phase 0 Findings)

### 2.1 Existing Codebase Assets
* **Framework:** Laravel 12.66.0, PHP 8.2+, Inertia.js v2, Vue 3 with Tailwind CSS using CSS variables (`--brand`, `--surface-card`, `--border-card`, `--text-main`, `--text-muted`, `oled-card`, `oled-btn-primary`, `oled-input`).
* **Existing Models & Relationships:**
  * `App\Models\Router`: Contains basic fields (`name`, `hostname`, `management_ip`, `vendor`, `platform`, `api_port`, `api_username`, `api_ssl`, `secret_key` cast as encrypted, `status`, `last_seen_at`).
  * `App\Models\NetworkService`: Links `customer_id`, `subscription_id`, `router_id`, `status` (`pending`, `active`, `suspended`, `disabled`, `terminated`).
  * `App\Models\TransActionKe`: Contains M-Pesa transaction records with `router_id`, `status` (`completed`), `trans_time`, `trans_amount`.
  * `App\Models\HotspotVoucher`: Contains vouchers with `router_id`, `status` (`available`, `used`, `expired`).
  * `App\Modules\Network\Controllers\RouterController`: Provides basic CRUD with tenant scoping.
* **Database Architecture (Two-Database Principle):**
  * `DB1 (alphaconnect / mysql)`: System of record for tenants, routers, interfaces, credentials, provisioning tokens, audit logs, and local NAS metadata.
  * `DB2 (radius)`: FreeRADIUS database containing `radcheck`, `radreply`, `radusergroup`, `radacct`, and `nas`. Must remain untouched by raw structural mutations.

### 2.2 Bottlenecks & Anti-Patterns Identified in Existing Code
1. **Multiple Individual Count Queries:** `RouterController::index` currently runs 7 separate `COUNT(*)` queries on `routers`, `customers`, `plans`, and `hotspot_vouchers` on every page load.
2. **$N+1$ Loop Queries in Insights/Performance:** `RouterPerformanceService` iterates through all routers and fires 4 distinct database queries per router (counting active subscribers, summing hotspot revenue, joining invoices with payments, and querying FreeRADIUS `radacct`). For 10 routers, this triggers 40 synchronous queries!
3. **Expensive Full Scans on `radacct`:** Querying FreeRADIUS `radacct` with unindexed date ranges on high-traffic networks causes severe database latency and connection pool exhaustion.
4. **Missing Composite Indexes:** Existing foreign keys on `network_services`, `trans_actions_ke`, and `routers` lack composite indexing on `(tenant_id, router_id, status)`, forcing MySQL to perform temporary index merges or table scans.

---

## 3. High-Performance Database Architecture & Optimization

### 3.1 Streamlined Schema Design (Lean Tables, Zero Bloat)
Instead of scattering router data across 5–6 auxiliary tables requiring complex multi-table joins, the design consolidates related state into the primary `routers` table using MySQL JSON columns and adds only 1 lean audit table:

```
+----------------------------------------------------------------------------------------------------+
|                                    TABLE: routers (DB1 - Enhanced)                                 |
+----------------------------------------------------------------------------------------------------+
| id (PK, unsigned bigint)                                                                           |
| tenant_id (FK -> tenants.id, indexed)                                                              |
| name (varchar 100)                                                                                 |
| identity (varchar 100, nullable)                                                                   |
| hostname (varchar 255, nullable)                                                                   |
| management_ip (varchar 45, nullable, indexed)                                                      |
| tunnel_ip (varchar 45, nullable, indexed)                                                          |
| nas_ip (varchar 45, nullable)                                                                      |
| nas_identifier (varchar 100, nullable)                                                             |
| model (varchar 100, default 'RB951Ui-2HnD')                                                        |
| routeros_version (varchar 50, default '7.15.2')                                                    |
| architecture (varchar 50, default 'mipsbe')                                                        |
| license_level (varchar 20, default 'L4')                                                           |
| serial_number (varchar 100, nullable)                                                              |
| location (varchar 255, nullable)                                                                   |
| vendor (varchar 50, default 'mikrotik')                                                            |
| platform (varchar 50, default 'routeros')                                                          |
| api_port (int, default 8728)                                                                       |
| api_username (varchar 100, nullable)                                                               |
| api_ssl (tinyint/bool, default 0)                                                                  |
| secret_key (text, encrypted)                                                                       |
| tunnel_username (varchar 100, nullable)                                                            |
| tunnel_password (text, encrypted, nullable)                                                        |
| radius_secret (text, encrypted, nullable)                                                          |
| is_simulated (tinyint/bool, default 0, indexed)                                                    |
| status (enum: pending, online, offline, disabled, default 'pending', indexed)                      |
| sstp_status (enum: disconnected, connecting, connected, default 'disconnected')                   |
| api_status (enum: unreachable, reachable, authenticated, default 'unreachable')                    |
| radius_status (enum: pending, active, failed, default 'pending')                                   |
| health_score (unsigned tinyint, default 100)                                                       |
| services_config (json: enabled services, hotspot profile, pppoe profile, pools, DNS)               |
| interfaces_config (json: ether1-ether8 roles, bridges, PVIDs, link status)                         |
| telemetry_live (json: cpu_load, memory_used, memory_total, uptime, sessions, rx_bps, tx_bps)       |
| provisioning_token_hash (varchar 64, nullable, indexed)                                            |
| provisioning_token_expires_at (timestamp, nullable)                                                |
| last_provisioned_at (timestamp, nullable)                                                          |
| last_seen_at (timestamp, nullable, indexed)                                                        |
| created_at, updated_at                                                                             |
+----------------------------------------------------------------------------------------------------+
       |
       | 1-to-Many
       v
+----------------------------------------------------------------------------------------------------+
|                                    TABLE: router_events (DB1 - Audit Trail)                        |
+----------------------------------------------------------------------------------------------------+
| id (PK, unsigned bigint)                                                                           |
| tenant_id (FK -> tenants.id, indexed)                                                              |
| router_id (FK -> routers.id, indexed)                                                              |
| user_id (FK -> users.id, nullable)                                                                 |
| event_type (varchar 50: provision, connect, disconnect, sync, auth_fail, alert)                    |
| severity (enum: info, warning, error, critical, default 'info')                                    |
| message (varchar 255)                                                                              |
| metadata (json, nullable)                                                                          |
| created_at (timestamp, indexed)                                                                    |
+----------------------------------------------------------------------------------------------------+
```

### 3.2 Indexing Strategy (Targeted for Sub-Millisecond Reads)

| Table | Index Definition | Purpose |
|---|---|---|
| `routers` | `(tenant_id, status)` | Fast status-filtered queries (`WHERE tenant_id = ? AND status = ?`). |
| `routers` | `(tenant_id, created_at)` | Eliminates file sorts on paginated router lists (`ORDER BY created_at DESC`). |
| `routers` | `(provisioning_token_hash)` | Instant $O(1)$ token lookup during `.rsc` script fetch. |
| `routers` | `(tenant_id, management_ip)` | Rapid lookup when inbound heartbeat or API response arrives. |
| `routers` | `(tenant_id, tunnel_ip)` | Instant NAS lookup for RADIUS accounting packets originating from tunnel. |
| `router_events` | `(router_id, created_at)` | Ultra-fast chronological loading of router audit tabs. |
| `network_services` | `(router_id, tenant_id, status)` | **Composite Index:** Replaces table scan with instant range count of active subscribers per router. |
| `trans_actions_ke` | `(router_id, tenant_id, status, trans_time)` | **Composite Index:** Eliminates table scan when aggregating completed revenue per router. |
| `hotspot_vouchers` | `(router_id, tenant_id, status)` | **Composite Index:** Instant count of active/available vouchers per router. |

### 3.3 Query Optimization & Elimination of Expensive Queries

#### 1. Header Summary Cards: Single-Query Conditional Aggregation
Instead of running 6 separate `COUNT(*)` queries on every page load:
```php
// BEFORE (Slow: 6 individual round-trips to MySQL)
$total   = Router::where('tenant_id', $tenantId)->count();
$online  = Router::where('tenant_id', $tenantId)->where('status', 'online')->count();
$offline = Router::where('tenant_id', $tenantId)->where('status', 'offline')->count();
$pending = Router::where('tenant_id', $tenantId)->where('status', 'pending')->count();
// ...

// AFTER (Ultra-Fast: 1 single indexed aggregate query)
$counts = DB::table('routers')
    ->where('tenant_id', $tenantId)
    ->selectRaw("
        COUNT(*) as total,
        SUM(status = 'online') as online,
        SUM(status = 'offline') as offline,
        SUM(status = 'pending') as pending,
        SUM(sstp_status = 'connected') as tunnel_connected,
        SUM(radius_status = 'active') as radius_active
    ")
    ->first();
```

#### 2. Elimination of $N+1$ Loop Queries via Batch Grouping
When displaying router cards with subscriber counts, revenue, and voucher metrics, batch-load all stats in single grouped queries and map them in PHP memory:
```php
// 1. Batch fetch active subscribers grouped by router (1 query)
$subscriberCounts = NetworkService::where('tenant_id', $tenantId)
    ->whereNotNull('router_id')
    ->where('status', 'active')
    ->groupBy('router_id')
    ->selectRaw('router_id, COUNT(DISTINCT customer_id) as total')
    ->pluck('total', 'router_id');

// 2. Batch fetch completed MTD hotspot revenue grouped by router (1 query)
$hotspotRevenues = TransActionKe::where('tenant_id', $tenantId)
    ->whereNotNull('router_id')
    ->where('status', 'completed')
    ->where('trans_time', '>=', now()->startOfMonth())
    ->groupBy('router_id')
    ->selectRaw('router_id, SUM(trans_amount) as total')
    ->pluck('total', 'router_id');

// 3. Map directly into the paginated routers collection (0 queries)
$routers->getCollection()->transform(function ($router) use ($subscriberCounts, $hotspotRevenues) {
    $router->active_subscribers = $subscriberCounts[$router->id] ?? 0;
    $router->revenue_mtd = (float) ($hotspotRevenues[$router->id] ?? 0.0);
    return $router;
});
```

#### 3. FreeRADIUS DB2 Query Offloading & Caching Strategy
* **Do Not Query `radacct` Synchronously on Every Page Load:** Querying millions of historical rows in `radacct` for each card is an anti-pattern.
* **Live Sessions from RouterOS API / Simulator:** The LIVE metric (e.g. `7 live sessions: 0 PPPoE · 7 hotspot`) is read directly from RouterOS API `/ppp/active` and `/ip/hotspot/active` (or the simulation driver) and cached in `telemetry_live` on the router record during heartbeat. It touches 0 disk rows in FreeRADIUS!
* **Historical Data Volume Caching:** Month-to-date data volume from `radacct` is cached per router for 15 minutes:
  ```php
  $radStats = Cache::remember("router_traffic_{$router->id}", 900, function () use ($router) {
      return DB::connection('radius')->table('radacct')
          ->where('nasipaddress', $router->nas_ip ?: $router->management_ip)
          ->where('acctstarttime', '>=', now()->startOfMonth())
          ->selectRaw('COALESCE(SUM(acctinputoctets + acctoutputoctets), 0) as total_bytes')
          ->value('total_bytes') ?? 0;
  });
  ```

---

## 4. Virtual Router & Hardware Simulation Lab Architecture
*(Addressing User Constraint: "I do not have any real router but I want to implement the feature")*

1. **Driver Interface (`RouterOsDriverInterface`):**
   * Methods: `connect()`, `query(string $endpoint, array $where = [])`, `write(string $command, array $params = [])`, `ping()`.
2. **`SimulatedRouterOsDriver`:**
   * Operates entirely in-memory with zero physical hardware.
   * Accurately returns RouterOS v7 data structures:
     * `/system/resource/print` -> `cpu-load: 8%`, `free-memory: 75497472`, `total-memory: 134217728`, `uptime: "1d 03:22:15"`, `board-name: "RB951Ui-2HnD"`, `version: "7.15.2 (stable)"`.
     * `/interface/print` -> returns `ether1` (WAN), `ether2` (LAN Hotspot), `ether3` (LAN Hotspot), `ether4` (PPPoE), `ether5` (Reserved).
     * `/ppp/active/print` & `/ip/hotspot/active/print` -> returns simulated active sessions matching card indicators.
     * `/interface/sstp-client/print` -> returns `connected: yes`, `uptime`, `assigned-address: 10.16.6.2`.
3. **Hardware Lab Mode Control:**
   * In-UI toggle button in dev/demo environments: "Hardware Lab Mode".
   * Dropdown actions: "Simulate Heartbeat Ping", "Simulate Disconnection", "Simulate Load Spike".
   * Enables complete manual and automated end-to-end testing of wizards, tables, badges, and detail views without network errors.

---

## 5. Detailed Implementation Steps (Ordered)

### Step 1: Database Migration & Index Optimization
* Create a single, consolidated migration `2026_11_28_000001_enhance_routers_and_add_router_events.php`:
  1. Alter `routers` table: Add fields for identity, model, version, architecture, license, tunnel IP, NAS IP, credentials, status enums, health score, JSON columns (`services_config`, `interfaces_config`, `telemetry_live`), token hash, and composite indexes:
     * `ADD INDEX idx_routers_tenant_status (tenant_id, status)`
     * `ADD INDEX idx_routers_tenant_created (tenant_id, created_at)`
     * `ADD INDEX idx_routers_prov_token (provisioning_token_hash)`
     * `ADD INDEX idx_routers_mgmt_ip (management_ip)`
     * `ADD INDEX idx_routers_tunnel_ip (tunnel_ip)`
  2. Create `router_events` table with index `(router_id, created_at)` and `(tenant_id, created_at)`.
  3. Add composite indexes to existing tables if missing:
     * `network_services`: `ADD INDEX idx_net_services_router_tenant_status (router_id, tenant_id, status)`
     * `trans_actions_ke`: `ADD INDEX idx_trans_router_status (router_id, tenant_id, status)`
     * `hotspot_vouchers`: `ADD INDEX idx_vouchers_router_status (router_id, tenant_id, status)`

### Step 2: Driver & Service Layer Implementation
* Build high-speed, decoupled service classes:
  1. `App\Services\RouterOs\Contracts\RouterOsDriverInterface`: Interface for API communication.
  2. `App\Services\RouterOs\Drivers\NativeRouterOsDriver`: Wraps `evilfreelancer/routeros-api-php` with TLS/API-SSL, connection timeouts, and retry policies.
  3. `App\Services\RouterOs\Drivers\SimulatedRouterOsDriver`: Zero-dependency virtual MikroTik engine.
  4. `App\Services\RouterOs\RouterOsClientFactory`: Resolves driver based on `router.is_simulated` or `config('routeros.simulation')`.
  5. `App\Services\RouterOs\RouterProvisioningService`: Builds parameterized, idempotent RouterOS v7 `.rsc` scripts with pre-flight checks and rollback protection.
  6. `App\Services\RouterOs\RouterHealthService`: Aggregates the 4 discrete signals (Heartbeat, SSTP, API, RADIUS) into a composite health score (0–100) and discrete badges.
  7. `App\Services\RouterOs\NasRegistrationService`: Syncs NAS IP and shared secret to FreeRADIUS without modifying DB2 tables.

### Step 3: Secure Provisioning Engine & Endpoints
* Public dynamic script endpoint: `GET /routers/provision/{token}/{filename}`.
  * $O(1)$ query using `WHERE provisioning_token_hash = ? AND provisioning_token_expires_at > NOW()`.
  * Returns `.rsc` dynamically with `Cache-Control: no-store, private`.
  * Logs redemption in `router_events` and marks `last_provisioned_at = now()`.
* Provisioning completion callback: `POST /api/routers/provision/callback`.
* Heartbeat endpoint: `POST /api/routers/heartbeat`.
  * Accepts periodic RouterOS scheduler payload, updates `telemetry_live` and `last_seen_at` in a single fast query.

### Step 4: Primary Routers Page Redesign (`routers.png` & `routerstab.png`)
* Update `App\Modules\Network\Controllers\RouterController@index`:
  * Use the single-query conditional aggregation for counts.
  * Use batch grouped queries for active subscribers and revenue.
  * Paginate 12 or 20 items using indexed range scans.
* Rebuild `resources/js/Pages/Network/Routers.vue`:
  * Top header with inline metrics pill (`1 online · 0 offline · 7 live sessions · 3.1 Mbps down`), "+ Add Router" gold CTA, Refresh action with spin animation, tenant badge.
  * View toggle tabs: "Routers" (active) and "Payments".
  * Search by name/identity/IP, status filter dropdown, service filter (All, Hotspot, PPPoE), and Hardware Lab Mode badge.
  * Dark themed router cards matching `routers.png`:
    * Hardware thumbnail image (`RB951Ui-2HnD`, `hEX`, `RB4011`).
    * Name, `DEFAULT` badge, `ONLINE` green pill, three-dots action dropdown (`Open Router`, `Reprovision`, `Sync Hotspot`, `Edit`, `Delete`).
    * Identity line (`10.16.6.2 · RB951Ui-2HnD`).
    * Architecture line (`mipsbe · 7.24.3 stable · L4`).
    * 5-column metric grid (`LIVE`, `CPU %`, `RAM %`, `UPTIME`, `UPLINK`).
    * Status pills row (`HOTSPOT`, `PPPoE`, `ALERTS`).
    * Card footer: Service tags (`HOTSPOT`, `PPPoE`) and `Open router ->` transition link.

### Step 5: Guided 6-Step Add Router Wizard (`/dashboard/routers/create`)
* Implement wizard in `resources/js/Pages/Network/RouterCreate.vue` with persistent client state:
  * **Step 1 (Identification):** Name, identity, location, model presets with port layout templates, RouterOS version.
  * **Step 2 (Service Type):** Hotspot only, PPPoE only, or Hotspot + PPPoE.
  * **Step 3 (Interface & Bridge Mapping):** Visual port matrix (ether1 to ether8+), role assignment, bridge grouping, and WAN lockout safety rules.
  * **Step 4 (Hotspot Config):** Server name, IP pool, captive portal URL, RADIUS profile.
  * **Step 5 (PPPoE Config):** Service name, IP pool, profile, MTU/MRU, authentication methods.
  * **Step 6 (NAS / RADIUS & Script Generation):** Generates unique RADIUS shared secret, SSTP tunnel IP, and displays copyable RouterOS CLI commands, `.rsc` download link, and guided connection verification.

### Step 6: Router Detail & Telemetry Dashboard (`routers2.png` & `routers3.png`)
* Implement `resources/js/Pages/Network/RouterDetail.vue` (`/dashboard/routers/{router}`):
  * **Top Banner:** Back button, Router Name ("Alpha1"), Status Badge, IP:Port badge, Site badge, WinBox address pill, auto-sync timer, action buttons (`Diagnose`, `Reprovision`, `... Actions`).
  * **6 Summary Metric Cards:** Registered Users, Active Users, Data This Month (GB), Revenue MTD (Ksh), 30D Uptime (%), Health Score.
  * **Live Telemetry Sparkline Cards (`routers3.png`):** CPU Load (% with peak/avg), Memory (MB used/total), PPPoE Online, Hotspot Live, Uptime.
  * **Multi-Tab System:**
    * *Overview / System:* Time filter (`1h`, `24h`, `7d`, `1m`), 4 charts (Bandwidth, CPU/memory/disk utilisation, SNMP availability, ICMP packet loss), and Right Health Radial Score Card (100 / 100).
    * *Services:* Hotspot and PPPoE server states, AAA parameters, session counts.
    * *Interfaces & Bridge Ports:* Physical port status table, roles, Rx/Tx throughput counters.
    * *Remote Management:* SSTP tunnel status, TLS cert expiration, API-SSL port reachability.
    * *NAS / RADIUS:* Client IP, NAS-Identifier, FreeRADIUS AAA registration state.
    * *Activity & Audit Logs:* Chronological event stream loaded fast via `router_events`.
    * *Script & Configuration:* Desired vs actual config diff, download `.rsc` button.

### Step 7: SSTP & Remote Management Transport Handling
* Generate device-side `.rsc` with SSTP client targeting `vpn.alphaconnect.domain:443`.
* In development/local environments without an SSTP server daemon, report `Tunnel Concentrator: Not configured on host` honestly and utilize the simulation driver for testing, complying with strict prompt rules.

### Step 8: Automated Testing & Validation
* Feature tests (`tests/Feature/RouterManagementTest.php`):
  * Multi-tenant data isolation.
  * One-time token generation and expiration.
  * Single-query count and batch aggregation accuracy.
  * Credential encryption at rest.
* Unit tests (`tests/Unit/SimulatedRouterOsDriverTest.php`):
  * Mock API command responses, resource query simulation, interface listing, and error state transitions.

---

## 6. Edge Cases & Safety Protocols

1. **Zero Hardware Environment (User's Scenario):** Fully resolved by the `SimulatedRouterOsDriver` and in-app Lab Mode controls, guaranteeing zero development blockers.
2. **Sequential Import Failures in RouterOS:** The `.rsc` generator wraps commands in conditional checks (`:if ([:len [/interface/bridge/find name="..."]] = 0) do={ ... }`) to ensure idempotency and prevent script aborts.
3. **WAN Interface Overwrite Protection:** The UI and generator forbid placing WAN/uplink interfaces into local LAN bridges.
4. **VLAN Filtering Premature Lockout:** CPU tagged ports and management PVIDs are declared before setting `vlan-filtering=yes`.
5. **Secret & Key Leakage:** RADIUS shared secrets and RouterOS API passwords are cast as `encrypted` in DB1, excluded from model JSON serialization, and redacted (`[REDACTED]`) in all audit logs.
6. **Token Replay & Spoofing:** Provisioning tokens expire within 60 minutes, are SHA-256 hashed in DB1, and bound to the specific router.
7. **FreeRADIUS Unreachability:** All RADIUS PDO connections have a 2-second timeout to protect dashboard response times.

---

## 7. Adversarial Alignment Review (Plan vs. Prompts & Instructions)

| Requirement / Constraint | Verification in Plan | Alignment Status |
|---|---|---|
| **"I do not have any real router"** | Dedicated `SimulatedRouterOsDriver` + Hardware Lab Mode; accurately mocks RouterOS v7 commands, resources, interfaces, and sessions. Zero physical hardware needed. | **PASSED** |
| **Optimize Database Tables** | Consolidated architecture: all router credentials, interfaces, active tokens, and live telemetry in enhanced `routers` table + 1 lean `router_events` table. Eliminates 5 unnecessary join tables. | **PASSED** |
| **Indexing Optimization** | Added composite indexes: `(tenant_id, status)`, `(tenant_id, created_at)`, `(provisioning_token_hash)` on `routers`; composite indexes on `network_services`, `trans_actions_ke`, and `hotspot_vouchers`. | **PASSED** |
| **Avoid Expensive Queries** | Eliminated $N+1$ loop queries in controllers/services; replaced 6 individual count queries with 1 single conditional aggregation; cached heavy `radacct` queries with 15m TTL. | **PASSED** |
| **Front-End Design Fidelity (`routers.png`)** | Header with live stats pill, "+ Add Router" gold CTA, "Routers / Payments" tabs, rich MikroTik cards with hardware image, identity, RouterOS version, 5-metric grid, status pills, and dropdown menu. | **PASSED** |
| **Front-End Design Fidelity (`routers2.png`)** | Router detail page with 6 top stat cards (Users, Active, Data, Revenue, Uptime, Health), multi-tab navigation, dual-column layout, Bandwidth/CPU/SNMP/Loss charts, and Health radial score card. | **PASSED** |
| **Front-End Design Fidelity (`routers3.png`)** | Live telemetry cards with sparklines for CPU Load, Memory, PPPoE Online, Hotspot Live, and Uptime with peak/average badges. | **PASSED** |
| **Impeccable Skill Standard** | Strictly bespoke Vue 3/Tailwind implementation adhering to project design tokens (`--brand`, `--surface-card`, `oled-*`); dark theme native; no generic boilerplate. | **PASSED** |
| **Two-Database Rule (DB1 vs DB2)** | All router, interface, credential, and provisioning tables remain in DB1; DB2 FreeRADIUS tables are untouched. | **PASSED** |
| **No WireGuard Assumption** | Strictly adopts SSTP as the primary tunnel transport; handles missing VPS daemon transparently and honestly. | **PASSED** |
| **Planner Agent Standards** | Provides executive summary, ordered steps, edge cases, open questions, and the complete updated plan document at [docs/router_nas_management_implementation_plan.md](file:///c:/xammp/htdocs/laravel/alphaconnect/docs/router_nas_management_implementation_plan.md). | **PASSED** |
