Yes. For **ALPHACONNECT's hybrid MikroTik integration**, I would break the system into four product areas and deliberately assign either **REST**, **Native API**, or **both** to each feature.

The underlying principle is:

> **REST is your default management/control interface. Native API is your specialist operational interface.**

MikroTik's REST API is a JSON wrapper around the RouterOS API and supports CRUD operations plus arbitrary console commands, making it a strong fit for Laravel's HTTP client. The `evilfreelancer/routeros-api-php` package is a Native API client, not a REST client: use it for RouterOS CLI-style operational commands such as live HotSpot sessions and disconnects. Keep REST behind a separate Laravel HTTP adapter for configuration and provisioning. ([MikroTik Manual][1])

## AlphaConnect package boundary

`evilfreelancer/routeros-api-php` is used through `RouterOS\\Client` and `RouterOS\\Query` with the native API, normally on port `8728` or TLS port `8729`. In AlphaConnect:

- Native API: `/ip/hotspot/active/print` and `/ip/hotspot/active/remove` for live HotSpot session operations.
- REST API: future router/profile, IP pool, RADIUS, DNS, walled-garden, and provisioning CRUD through Laravel's HTTP client.
- AlphaConnect DB: customers, plans, payments, vouchers, and access entitlements.
- FreeRADIUS: authentication, authorization, and accounting tables; schema unchanged.
- File deployment: generated HotSpot HTML bundles require FTP/SFTP/manual upload or a separately designed RouterOS file transport. The Native API package does not make an arbitrary local directory upload operation equivalent to REST CRUD.

# 1. Hotspot Features

MikroTik HotSpot supports remote RADIUS authentication and accounting, walled-garden access, customizable login pages, active-session visibility, and dynamic rate limits. ([MikroTik Help][2])

## A. Hotspot Infrastructure & Provisioning — REST

These are relatively predictable CRUD/configuration operations.

| Feature                         | Hybrid API | Why                               |
| ------------------------------- | ---------- | --------------------------------- |
| Add Hotspot router              | **REST**   | Standard onboarding/configuration |
| Create Hotspot server           | **REST**   | Configuration resource            |
| Configure Hotspot interface     | **REST**   | Standard provisioning             |
| Create IP pool                  | **REST**   | CRUD operation                    |
| Configure DNS name              | **REST**   | Configuration                     |
| Configure Hotspot profile       | **REST**   | Easy JSON-based provisioning      |
| Configure RADIUS server         | **REST**   | Standard router configuration     |
| Configure RADIUS accounting     | **REST**   | Standard configuration            |
| Create walled garden rules      | **REST**   | CRUD-friendly                     |
| Configure payment-domain bypass | **REST**   | Provisioning/configuration        |
| Configure login method          | **REST**   | Static configuration              |
| Configure session timeout       | **REST**   | Configuration                     |
| Configure shared users          | **REST**   | Configuration                     |

### ALPHACONNECT flow

```text
Tenant clicks "Add Hotspot"
            ↓
Laravel validates router
            ↓
REST API
            ↓
Configure MikroTik
├── Hotspot Server
├── IP Pool
├── RADIUS
├── Accounting
├── Walled Garden
└── Hotspot Profile
```

This should be **queued**, not executed directly in the web request.

---

## B. Captive Portal Management — REST + ALPHACONNECT

I would separate the **portal application** from MikroTik configuration.

```text
MikroTik
   │
   │ Redirect
   ▼
ALPHACONNECT Captive Portal
   │
   ├── Theme
   ├── Packages
   ├── Payment
   ├── Voucher
   └── Authentication
```

### ALPHACONNECT features

* Tenant branding
* Logo
* Colours
* Portal themes
* Packages
* M-Pesa payment
* Voucher redemption
* Promotional packages
* Free trial
* Customer phone capture
* Device detection
* Login redirect handling

### API usage

| Operation                              | API                   |
| -------------------------------------- | --------------------- |
| Configure Hotspot redirect environment | REST                  |
| Configure walled garden                | REST                  |
| Manage portal content                  | ALPHACONNECT database |
| Payment processing                     | ALPHACONNECT          |
| RADIUS authorization                   | FreeRADIUS            |
| Session authentication                 | RADIUS/MikroTik       |

---

## C. Active Hotspot Sessions — Native API

This is one of the places where I would strongly consider the native API.

MikroTik exposes active authenticated HotSpot users through `/ip/hotspot/active`, including user, IP address, MAC address, login method, uptime, and idle time. Users can also be disconnected through this area. ([MikroTik Help][2])

### Features

* Live online users
* Current session duration
* IP address
* MAC address
* Active router
* Login method
* Idle time
* Disconnect customer
* Detect duplicate sessions

### Architecture

```text
Dashboard
    │
    ▼
Active Hotspot Sessions
    │
    ▼
Native API
    │
    ▼
/ip/hotspot/active
```

### Why native API?

Potentially more suitable when you need:

* frequent polling
* larger active-session datasets
* fast operational queries

However, benchmark before committing to this assumption.

---

## D. Hotspot Session Control — Both

| Feature               | Preferred                 |
| --------------------- | ------------------------- |
| Read active users     | Native API                |
| Disconnect user       | Native API                |
| Force session refresh | Native API                |
| Router configuration  | REST                      |
| Package configuration | ALPHACONNECT + FreeRADIUS |
| Session accounting    | FreeRADIUS                |
| Historical usage      | FreeRADIUS database       |
| Live router state     | Native API                |

---

# 2. PPPoE Features

RouterOS provides PPP AAA functionality and an active-user view through `/ppp/active`. PPP/PPPoE profiles can define rate limits, session limits, remote addresses, and other subscriber properties. ([MikroTik Help][3])

## A. PPPoE Infrastructure — REST

| Feature                         | API  | Why                         |
| ------------------------------- | ---- | --------------------------- |
| Configure PPPoE server          | REST | Router configuration        |
| Create PPP profiles             | REST | CRUD                        |
| Configure IP pools              | REST | CRUD                        |
| Configure RADIUS                | REST | Static configuration        |
| Configure accounting            | REST | Static configuration        |
| Configure VLANs                 | REST | Infrastructure provisioning |
| Configure PPP secrets if needed | REST | CRUD                        |
| Configure DNS                   | REST | Standard configuration      |

### Flow

```text
Tenant creates PPPoE Service
           ↓
ALPHACONNECT
           ↓
REST API
           ↓
MikroTik
├── PPPoE Server
├── PPP Profiles
├── IP Pool
├── RADIUS
└── Accounting
```

---

## B. PPPoE Subscriber Provisioning — Primarily FreeRADIUS

This is an important architectural distinction.

I would **not primarily create every subscriber as a MikroTik PPP secret**.

Instead:

```text
ALPHACONNECT
      │
      ▼
Customer + Package
      │
      ▼
FreeRADIUS Database
      │
      ▼
MikroTik PPPoE
```

### ALPHACONNECT manages

* Customer
* Username
* Password
* Package
* Speed
* Expiration
* Suspension
* Billing status

### FreeRADIUS manages

* Authentication
* Authorization
* Accounting

### MikroTik manages

* PPPoE session
* IP assignment
* Network enforcement

This reduces duplication.

---

## C. Active PPPoE Sessions — Native API

MikroTik's `/ppp/active` shows currently connected users and can provide connection details such as IP address, traffic statistics, and—for PPPoE—the caller ID/MAC address. ([MikroTik Manual][4])

### ALPHACONNECT live features

* Online subscribers
* Offline subscribers
* Assigned IP
* MAC address
* Connection duration
* Upload/download bytes
* Current router
* Session monitoring
* Disconnect subscriber

```text
ALPHACONNECT Dashboard
          │
          ▼
Native API
          │
          ▼
/ppp/active
```

---

## D. PPPoE Control Features

| Feature                   | Preferred         |
| ------------------------- | ----------------- |
| PPPoE server setup        | REST              |
| PPP profile creation      | REST              |
| IP pool management        | REST              |
| RADIUS configuration      | REST              |
| Subscriber authentication | FreeRADIUS        |
| Package enforcement       | FreeRADIUS        |
| Live sessions             | Native API        |
| Disconnect subscriber     | Native API        |
| Historical sessions       | RADIUS accounting |
| Router provisioning       | REST              |

---

# 3. Dashboard Features

This is where the hybrid approach becomes particularly valuable.

I would divide the dashboard into **three types of data**.

## A. Business Data — ALPHACONNECT Database

This should not come from MikroTik.

```text
ALPHACONNECT Database
│
├── Revenue
├── Payments
├── Packages
├── Customers
├── Tenants
├── Expenses
├── SMS
├── Vouchers
├── Profit
└── Growth
```

### Dashboard cards

* Revenue today
* Revenue this month
* New customers
* Total customers
* ARPU
* Package performance
* Payment success rate
* Failed payments
* Expired subscriptions
* Suspended customers
* Churn
* Tenant growth

**Source:** MySQL/MariaDB.

---

## B. Live Network Data — Hybrid

```text
                    Dashboard
                        │
            ┌───────────┴───────────┐
            │                       │
            ▼                       ▼
        REST API               Native API
            │                       │
            ▼                       ▼
      Router Health          Live Sessions
```

### REST Dashboard Features

| Feature                 | API  |
| ----------------------- | ---- |
| Router online status    | REST |
| Router identity         | REST |
| RouterOS version        | REST |
| CPU                     | REST |
| RAM                     | REST |
| Storage                 | REST |
| Uptime                  | REST |
| Interfaces              | REST |
| Interface configuration | REST |

MikroTik's REST documentation specifically demonstrates access to `/system/resource`, returning router architecture, board name, CPU information, memory, storage, uptime, and RouterOS version. ([MikroTik Manual][1])

### Native API Dashboard Features

| Feature                          | API    |
| -------------------------------- | ------ |
| Active Hotspot users             | Native |
| Active PPPoE users               | Native |
| Live sessions                    | Native |
| High-frequency operational reads | Native |
| Session disconnect actions       | Native |

---

## C. Historical Network Analytics — FreeRADIUS + ALPHACONNECT

Do not continuously query MikroTik to build historical reports.

Instead:

```text
Customer Session
       │
       ▼
MikroTik
       │
       ▼
FreeRADIUS Accounting
       │
       ▼
ALPHACONNECT Analytics
```

### Features

* Daily usage
* Monthly usage
* Peak concurrent users
* Session duration
* Data consumption
* Customer activity
* Router utilization trends
* Peak hours
* Customer retention

This architecture is much more scalable.

---

# 4. Router Management Features

## REST API

I would make this almost entirely REST.

### Router inventory

* Router name
* Model
* Serial number
* RouterOS version
* Architecture
* CPU
* RAM
* Storage
* Uptime

### Router configuration

* Interfaces
* Bridges
* VLANs
* IP addresses
* DHCP
* DNS
* Firewall
* NAT
* Queues
* PPPoE
* Hotspot
* RADIUS

### Router lifecycle

```text
Add Router
    ↓
Connection Test
    ↓
Read Identity
    ↓
Verify RouterOS Version
    ↓
Verify Capabilities
    ↓
Install/Configure Service
    ↓
Health Monitoring
```

---

# 5. Network Monitoring Features

I would add a dedicated monitoring module.

## REST

Use for periodic snapshots:

* CPU
* RAM
* Disk
* uptime
* interface state
* interface configuration

## Native API

Use for operational/live information where necessary.

## Independent heartbeat

Keep your planned heartbeat system separate.

```text
MikroTik
   │
   ├── WireGuard tunnel
   │
   ├── HTTPS Heartbeat
   │
   └── ICMP check
          │
          ▼
ALPHACONNECT Monitoring
```

### Features

* Router online/offline
* Last seen
* Latency
* Packet loss
* API availability
* VPN availability
* Heartbeat status
* Service health

---

# 6. Package & Bandwidth Management

This should be split carefully.

## ALPHACONNECT — Source of Truth

```text
Package
├── Name
├── Price
├── Duration
├── Download Speed
├── Upload Speed
├── Data Limit
├── Device Limit
└── Service Type
```

## FreeRADIUS — Authorization

```text
Package
    ↓
RADIUS Attributes
    ↓
MikroTik
```

## MikroTik — Enforcement

MikroTik HotSpot and PPP profiles support rate limiting and session controls. HotSpot can dynamically create queues for authenticated users, while PPP profiles can define subscriber rate limits and session parameters. ([MikroTik Help][2])

### API role

| Feature                      | System       |
| ---------------------------- | ------------ |
| Create package               | ALPHACONNECT |
| Assign package               | ALPHACONNECT |
| Convert to RADIUS attributes | FreeRADIUS   |
| Enforce speed                | MikroTik     |
| Configure queues             | REST         |
| View live sessions           | Native       |
| Historical usage             | RADIUS       |

---

# 7. Customer Management Features

These should primarily remain inside ALPHACONNECT.

```text
Customer
│
├── Profile
├── Contacts
├── Service
│   ├── Hotspot
│   └── PPPoE
├── Package
├── Payments
├── Sessions
├── Devices
├── Invoices
└── Support History
```

### Hybrid API involvement

| Customer Action     | System       |
| ------------------- | ------------ |
| Create customer     | ALPHACONNECT |
| Assign package      | ALPHACONNECT |
| Activate            | FreeRADIUS   |
| Suspend             | FreeRADIUS   |
| Disconnect now      | Native API   |
| Historical sessions | RADIUS       |
| View online status  | Native API   |

---

# 8. Automation & Provisioning

This is a major module I would add.

```text
User clicks "Provision"
          │
          ▼
Create Provisioning Job
          │
          ▼
Laravel Queue
          │
    ┌─────┴─────┐
    │           │
    ▼           ▼
REST        Native API
    │           │
    └─────┬─────┘
          ▼
      MikroTik
          │
          ▼
       Result
          │
          ▼
Provisioning Log
```

### Features

* Automatic router setup
* Hotspot provisioning
* PPPoE provisioning
* RADIUS configuration
* Package synchronization
* Queue configuration
* Retry failed provisioning
* Rollback
* Provisioning logs

**Default transport: REST.**

---

# Complete Hybrid Feature Matrix

| ALPHACONNECT Module                |          REST |  Native API |         FreeRADIUS | ALPHACONNECT DB |
| ---------------------------------- | ------------: | ----------: | -----------------: | --------------: |
| Router onboarding                  |   **Primary** |      Backup |                  – |        Metadata |
| Router configuration               |   **Primary** |    Optional |                  – |    Config state |
| Hotspot setup                      |   **Primary** |    Optional |               Auth | Business config |
| Hotspot live sessions              |             – | **Primary** |         Accounting |   Cached status |
| PPPoE setup                        |   **Primary** |    Optional |               Auth | Business config |
| PPPoE live sessions                |             – | **Primary** |         Accounting |   Cached status |
| Customer management                |             – |           – |      Authorization |     **Primary** |
| Packages                           | Router config |           – |         Attributes |     **Primary** |
| Billing                            |             – |           – |                  – |     **Primary** |
| M-Pesa                             |             – |           – |                  – |     **Primary** |
| SMS                                |             – |           – |                  – |     **Primary** |
| Historical usage                   |             – |           – |        **Primary** |       Analytics |
| Router health                      |   **Primary** |    Optional |                  – |      Monitoring |
| High-frequency operational queries |      Optional | **Primary** |                  – |           Cache |
| Disconnect subscriber              |             – | **Primary** | Session accounting |           Audit |
| Queues                             |   **Primary** |    Optional |      Authorization |  Package config |
| Provisioning automation            |   **Primary** |  Specialist |       RADIUS setup |       Job state |

---

# My recommended final architecture

```text
                         ALPHACONNECT
                              │
              ┌───────────────┼────────────────┐
              │               │                │
              ▼               ▼                ▼
          Business         Network          Analytics
              │               │                │
              │       MikroTik Domain         │
              │               │                │
              │       ┌───────┴───────┐        │
              │       │               │        │
              ▼       ▼               ▼        ▼
         MySQL      REST API       Native API  FreeRADIUS
                     │               │          │
                     └───────┬───────┘          │
                             ▼                  │
                         MikroTik ◄─────────────┘
                             │
                  ┌──────────┴──────────┐
                  │                     │
                  ▼                     ▼
               Hotspot                PPPoE
```

# Additional considerations

## 1. Don't make the hybrid approach mandatory

A router should ideally work with:

```text
REST only
```

and then gain native API capabilities when needed.

This prevents a tenant from being unable to use the platform simply because API-SSL is unavailable.

---

## 2. Create a router capability model

Each router could have:

```text
REST: Enabled
REST Health: Healthy

Native API: Enabled
Native API Health: Healthy

RADIUS: Connected

WireGuard: Connected
```

Then ALPHACONNECT can intelligently decide which adapter to use.

---

## 3. Avoid querying routers directly for every dashboard refresh

For example, this is bad:

```text
User opens dashboard
        ↓
Query 10 routers
        ↓
Query 500 sessions
```

Instead:

```text
Background Worker
        ↓
Query Router
        ↓
Cache Result
        ↓
Dashboard reads cache
```

This becomes critical as the number of tenants and routers grows.

---

## 4. Your biggest architectural risk is state consistency

You will have at least four sources of operational information:

```text
ALPHACONNECT DB
FreeRADIUS DB
MikroTik
Payment Provider
```

You need to explicitly define which system owns each state.

My recommendation:

| State                         | Source of Truth |
| ----------------------------- | --------------- |
| Customer                      | ALPHACONNECT    |
| Package                       | ALPHACONNECT    |
| Payment                       | ALPHACONNECT    |
| Authorization                 | FreeRADIUS      |
| Live connection               | MikroTik        |
| Historical session/accounting | FreeRADIUS      |
| Router configuration          | MikroTik        |

That boundary is more important than whether you use REST or native API.

---

## My final choice for your SaaS

I would structure ALPHACONNECT around:

**REST → provisioning, configuration, router management**
**Native API → live sessions and specialist operational tasks**
**FreeRADIUS → authentication, authorization and accounting**
**ALPHACONNECT → customers, packages, billing, business logic and orchestration**

That gives you a clean hybrid architecture without unnecessarily duplicating responsibility.

[1]: https://manual.mikrotik.com/docs/developer-guides/rest-api/?utm_source=chatgpt.com "REST API | RouterOS Manual"
[2]: https://help.mikrotik.com/docs/spaces/ROS/pages/56459266/HotSpot%2B-%2BCaptive%2Bportal?utm_source=chatgpt.com "HotSpot - Captive portal - RouterOS - MikroTik Documentation"
[3]: https://help.mikrotik.com/docs/spaces/ROS/pages/132350049/PPP%2BAAA?utm_source=chatgpt.com "PPP AAA - RouterOS - MikroTik Documentation"
[4]: https://manual.mikrotik.com/docs/authentication-authorization-accounting/ppp-aaa/?utm_source=chatgpt.com "PPP AAA | RouterOS Manual"
