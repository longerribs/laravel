# Router & NAS Management

This reference covers the architecture, service layer, database schema, and provisioning engine behind ALPHACONNECT's Router & NAS module.

## Overview

ALPHACONNECT manages MikroTik routers as first-class tenant-scoped resources. Each router record stores credentials, interface configuration, live telemetry, and provisioning tokens in a single, index-optimised `routers` table — avoiding the N+1 query patterns common in distributed router schemas.

A parallel **Virtual Router Lab** (`SimulatedRouterOsDriver`) provides a fully in-memory MikroTik RouterOS v7 engine so the entire module can be built, tested, and demonstrated without physical hardware.

---

## Database Schema

### `routers` table (enhanced)

All router state is consolidated into one table using typed JSON columns and composite indexes.

```sql
-- Key columns (abbreviated)
id                        BIGINT UNSIGNED PK
tenant_id                 FK → tenants.id
name                      VARCHAR(100)
identity                  VARCHAR(100) NULLABLE
management_ip             VARCHAR(45) NULLABLE  -- indexed
tunnel_ip                 VARCHAR(45) NULLABLE  -- indexed
model                     VARCHAR(100)          -- e.g. 'RB951Ui-2HnD'
routeros_version          VARCHAR(50)           -- e.g. '7.15.2'
architecture              VARCHAR(50)           -- e.g. 'mipsbe'
is_simulated              TINYINT(1)            -- indexed
status                    ENUM(pending,online,offline,disabled)
sstp_status               ENUM(disconnected,connecting,connected)
api_status                ENUM(unreachable,reachable,authenticated)
radius_status             ENUM(pending,active,failed)
health_score              TINYINT UNSIGNED      -- 0–100
services_config           JSON                  -- enabled services, pools, profiles
interfaces_config         JSON                  -- ether1–ether8 roles and bridge groups
telemetry_live            JSON                  -- cpu, memory, uptime, sessions, bps
provisioning_token_hash   VARCHAR(64) NULLABLE  -- indexed, SHA-256 of one-time token
provisioning_token_expires_at TIMESTAMP NULLABLE
secret_key                TEXT ENCRYPTED
radius_secret             TEXT ENCRYPTED NULLABLE
```

### `router_events` table (audit trail)

```sql
id          BIGINT UNSIGNED PK
tenant_id   FK → tenants.id
router_id   FK → routers.id
user_id     FK → users.id NULLABLE
event_type  VARCHAR(50)   -- provision | connect | disconnect | sync | auth_fail | alert
severity    ENUM(info,warning,error,critical)
message     VARCHAR(255)
metadata    JSON NULLABLE
created_at  TIMESTAMP     -- indexed with router_id for fast audit queries
```

### Composite Indexes

| Table | Index | Purpose |
|---|---|---|
| `routers` | `(tenant_id, status)` | Status-filtered list queries |
| `routers` | `(tenant_id, created_at)` | Paginated sorted lists |
| `routers` | `(provisioning_token_hash)` | O(1) token lookup |
| `router_events` | `(router_id, created_at)` | Chronological audit tab |
| `network_services` | `(router_id, tenant_id, status)` | Batch subscriber count |
| `trans_actions_ke` | `(router_id, tenant_id, status)` | Batch revenue aggregation |

---

## Service Layer

### Driver Abstraction

```
RouterOsDriverInterface
├── NativeRouterOsDriver      ← wraps routeros-api-php; real hardware
└── SimulatedRouterOsDriver   ← in-memory RouterOS v7 engine; zero hardware
```

**`RouterOsClientFactory`** resolves the correct driver at runtime:

```php
// Resolves based on router record or global config
$driver = RouterOsClientFactory::for($router);
$driver->connect();
$interfaces = $driver->query('/interface/print');
```

### Key Services

| Class | Responsibility |
|---|---|
| `RouterProvisioningService` | Builds idempotent `.rsc` scripts; generates provisioning tokens; handles callbacks |
| `RouterHealthService` | Aggregates 4 signals (heartbeat, SSTP, API, RADIUS) into a composite health score |
| `NasRegistrationService` | Syncs NAS IP and RADIUS secret to FreeRADIUS `nas` table (DB2) without table mutations |

---

## RouterOS Driver Interface

```php
interface RouterOsDriverInterface
{
    public function connect(): void;
    public function query(string $endpoint, array $where = []): array;
    public function write(string $command, array $params = []): array;
    public function ping(): bool;
}
```

### Simulated Driver Responses (v7-accurate)

```php
// /system/resource/print
[
    'cpu-load'      => '8',
    'free-memory'   => '75497472',
    'total-memory'  => '134217728',
    'uptime'        => '1d 03:22:15',
    'board-name'    => 'RB951Ui-2HnD',
    'version'       => '7.15.2 (stable)',
]

// /interface/print
[
    ['name' => 'ether1', 'type' => 'ether', 'running' => 'true', 'comment' => 'WAN'],
    ['name' => 'ether2', 'type' => 'ether', 'running' => 'true', 'comment' => 'Hotspot LAN'],
    // ...
]
```

---

## Provisioning Engine

### Token-Based Secure Script Delivery

```
GET /routers/provision/{token}/{filename}.rsc
```

- Token is a one-time, time-limited SHA-256 hash stored in `provisioning_token_hash`.
- Expires within **60 minutes** of generation.
- Returns the `.rsc` script with `Cache-Control: no-store, private`.
- Logs the redemption in `router_events` and sets `last_provisioned_at`.

### Generated `.rsc` Script (excerpt)

```routeros
# ALPHACONNECT Provisioning Script
# Generated for: Office Main (alpha1)
# Tenant: My ISP  |  Expires: 2026-11-28 02:00 UTC

# --- RADIUS Client ---
/radius
:if ([:len [find address="10.0.0.1"]] = 0) do={
    add address=10.0.0.1 secret="<REDACTED>" service=hotspot,ppp timeout=5s
}

# --- Hotspot Server ---
/ip hotspot
:if ([:len [find name="alphaconnect-hotspot"]] = 0) do={
    add name="alphaconnect-hotspot" interface=bridge-lan address-pool=hotspot-pool
}

# --- Scheduler: Heartbeat ---
/system scheduler
:if ([:len [find name="alphaconnect-heartbeat"]] = 0) do={
    add name="alphaconnect-heartbeat" interval=5m \
        on-event="/tool/fetch url=\"https://app.alphaconnect.io/api/routers/heartbeat\" \
        http-method=post http-data=\"router_id=1&token=<REDACTED>\""
}
```

> [!IMPORTANT]
> Scripts are idempotent — each section checks if the resource already exists before creating it. Running the script twice on the same router is safe.

---

## Health Score Calculation

```
Score = Heartbeat (25) + SSTP (25) + API (25) + RADIUS (25)
```

| Signal | Full points | Degraded | Failed |
|---|---|---|---|
| Heartbeat | 25 | 10 (last seen > 10 min) | 0 (> 30 min) |
| SSTP Tunnel | 25 | 10 (connecting) | 0 (disconnected) |
| API Port | 25 | 10 (reachable, not authed) | 0 (unreachable) |
| RADIUS | 25 | 10 (pending) | 0 (failed) |

The score is stored in `routers.health_score` and updated on each heartbeat.

---

## Heartbeat Endpoint

```http
POST /api/routers/heartbeat
Content-Type: application/json

{
    "router_id": 1,
    "token": "<provisioning_token>",
    "cpu_load": 8,
    "memory_used": 58982400,
    "memory_total": 134217728,
    "uptime": "1d 03:22:15",
    "sessions": { "hotspot": 7, "pppoe": 0 }
}
```

The endpoint validates the token, updates `telemetry_live` and `last_seen_at` in a single fast query, and recalculates `health_score`.

---

## Query Optimisation Patterns

### Single-query status aggregation (router list header)

```php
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

### Batch subscriber count (zero N+1)

```php
$subscriberCounts = NetworkService::where('tenant_id', $tenantId)
    ->whereNotNull('router_id')
    ->where('status', 'active')
    ->groupBy('router_id')
    ->selectRaw('router_id, COUNT(DISTINCT customer_id) as total')
    ->pluck('total', 'router_id');
```

### Cached FreeRADIUS traffic (15-minute TTL)

```php
$radStats = Cache::remember("router_traffic_{$router->id}", 900, function () use ($router) {
    return DB::connection('radius')->table('radacct')
        ->where('nasipaddress', $router->nas_ip ?? $router->management_ip)
        ->where('acctstarttime', '>=', now()->startOfMonth())
        ->selectRaw('COALESCE(SUM(acctinputoctets + acctoutputoctets), 0) as total_bytes')
        ->value('total_bytes') ?? 0;
});
```

---

## Security Notes

| Concern | Mitigation |
|---|---|
| Credential storage | `secret_key` and `radius_secret` cast as `encrypted` in Eloquent; excluded from JSON serialisation |
| Audit log redaction | Credentials appear as `[REDACTED]` in all `router_events.metadata` |
| Token replay | Provisioning tokens expire in 60 minutes; SHA-256 hashed in DB |
| Token binding | Each token is bound to a specific `router_id`; mismatched lookups return 403 |
| FreeRADIUS timeout | All DB2 PDO connections have a 2-second timeout to protect dashboard latency |
| WAN interface safety | Provisioning script and UI forbid placing WAN port into LAN bridges |

---

## Related Files

| File | Purpose |
|---|---|
| [`app/Services/RouterOs/Contracts/RouterOsDriverInterface.php`](../../../alphaconnect/app/Services/RouterOs/Contracts/RouterOsDriverInterface.php) | Driver contract |
| [`app/Services/RouterOs/Drivers/SimulatedRouterOsDriver.php`](../../../alphaconnect/app/Services/RouterOs/Drivers/SimulatedRouterOsDriver.php) | Virtual RouterOS engine |
| [`app/Services/RouterOs/RouterProvisioningService.php`](../../../alphaconnect/app/Services/RouterOs/RouterProvisioningService.php) | `.rsc` script builder |
| [`app/Services/RouterOs/RouterHealthService.php`](../../../alphaconnect/app/Services/RouterOs/RouterHealthService.php) | Health score aggregator |
| [`app/Modules/Network/Controllers/RouterController.php`](../../../alphaconnect/app/Modules/Network/Controllers/RouterController.php) | CRUD and list endpoints |
| [`app/Modules/Network/Controllers/RouterProvisioningController.php`](../../../alphaconnect/app/Modules/Network/Controllers/RouterProvisioningController.php) | Token, script, heartbeat endpoints |
| [`database/migrations/2026_11_28_000001_enhance_routers_and_add_router_events.php`](../../../alphaconnect/database/migrations/2026_11_28_000001_enhance_routers_and_add_router_events.php) | Schema migration |
| [`tests/Feature/RouterManagementTest.php`](../../../alphaconnect/tests/Feature/RouterManagementTest.php) | Feature test suite |

