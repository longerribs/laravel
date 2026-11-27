
Below is a ready-to-use prompt designed around your architecture: **DB1 = custom billing/SaaS database**, **DB2 = `radius_db` managed by FreeRADIUS**, with **zero schema modification to DB2**. The prompt tells the AI to inspect your existing tables first, then design the theme-to-NAS mapping around them rather than inventing a parallel system.

:::writing{variant="document" id="58321" title="Captive Portal Themes ↔ NAS/MikroTik Database Architecture Prompt"}
# Captive Portal Themes ↔ NAS/MikroTik Mapping — Database Design & Implementation Prompt

## Role

Act as a senior backend architect and ISP/RADIUS systems engineer with strong experience in:

- MikroTik HotSpot
- FreeRADIUS
- MySQL/MariaDB
- PHP 8.x
- SaaS multi-tenancy
- captive portal architecture
- ISP billing systems
- database normalization
- secure NAS identification and anti-spoofing

Use first-principles thinking. Prefer a simple, maintainable architecture over complex abstraction.

---

# Existing Architecture

The system has two databases:

## DB1 — Custom SaaS / Billing Database

This is my application database.

It contains custom business/application tables such as:

- tenants
- hotspot sites
- customers/users
- plans/packages
- vouchers
- payments
- sessions
- captive portal themes
- portal theme settings
- usage/business records
- other existing application tables

The exact existing schema is already implemented or partially implemented.

## DB2 — `radius_db`

This is the FreeRADIUS database created from the official FreeRADIUS SQL schema.

It contains FreeRADIUS-owned tables such as:

- `nas`
- `radcheck`
- `radreply`
- `radgroupcheck`
- `radgroupreply`
- `radusergroup`
- `radacct`
- `radpostauth`
- and any other tables provided by the installed FreeRADIUS schema/version.

### Critical constraint

**DO NOT MODIFY, ALTER, RENAME, DROP, or redesign any FreeRADIUS table.**

I will keep `radius_db` compatible with the official FreeRADIUS schema.

Do not add custom columns to:

- `nas`
- `radcheck`
- `radreply`
- `radgroupcheck`
- `radgroupreply`
- `radusergroup`
- `radacct`
- `radpostauth`

Do not create application-specific columns inside the FreeRADIUS tables.

If additional application relationships are required, create them in **DB1 only**.

---

# Primary Feature

I want to implement:

> **Different captive portal themes can be assigned to different tenants, hotspot sites, and/or MikroTik NAS devices.**

Example:

```text
Molo MikroTik
    ↓
Theme: AlphaWave

Nakuru MikroTik
    ↓
Theme: Premium

Kisumu MikroTik
    ↓
Theme: Student
```

The user connects to a specific MikroTik HotSpot.

MikroTik redirects the user to the central PHP captive portal.

The PHP application identifies the correct hotspot/NAS/site.

The application then determines the active captive portal theme from DB1.

The selected theme is rendered automatically on the front end.

---

# Core Requirement

Design the database so the relationship is conceptually:

```text
FreeRADIUS DB2
        |
        | existing `nas`
        |
        v
DB1 hotspot_sites
        |
        +---- tenant
        |
        +---- active captive portal theme
        |
        +---- billing configuration
        |
        +---- plans
        |
        +---- vouchers
        |
        +---- portal configuration
```

The `nas` table remains owned by FreeRADIUS.

DB1 should reference the FreeRADIUS NAS identity rather than modifying the NAS table.

---

# Important Security Requirement — Avoid NAS Spoofing

Do NOT trust a browser-supplied `nas_id` or arbitrary NAS identity.

Do not implement:

```text
?nas_id=5
```

and blindly trust that value.

The portal must establish the hotspot/site using a trusted mechanism.

Design the solution so that the relationship between:

```text
MikroTik
    ↓
FreeRADIUS NAS
    ↓
DB1 hotspot site
    ↓
Portal theme
```

cannot be changed by simply modifying query parameters in the browser.

Explain the safest practical approach for this architecture.

Where appropriate, use a combination of:

- registered NAS information
- trusted site identifiers
- MikroTik configuration
- server-side lookup
- signed/tamper-resistant portal context
- IP/network validation where appropriate
- HTTPS
- database relationships

Avoid unnecessary complexity.

---

# Existing Tables Requirement

Before proposing new tables:

1. Inspect the existing DB1 schema.
2. Identify tables that already represent:
   - tenants
   - sites
   - MikroTik routers
   - hotspot locations
   - users
   - plans
   - vouchers
   - payments
   - sessions
   - themes
   - portal settings
3. Reuse existing tables wherever possible.
4. Do NOT create duplicate tables merely because a common architecture example uses them.
5. Clearly state:
   - which existing table should be reused
   - which new table is genuinely required
   - which existing table should receive a new foreign key
   - which relationships are one-to-one
   - which are one-to-many
   - which are many-to-many

---

# FreeRADIUS NAS Relationship

Use the existing FreeRADIUS `nas` table from `radius_db`.

Do NOT modify it.

Determine the cleanest DB1 relationship to it.

Possible design direction:

```text
DB2.radius_db.nas
        ↑
        |
        | reference/mapping
        |
DB1.hotspot_sites
```

Brainstorm whether DB1 should store:

```text
radius_nas_id
```

or another stable NAS identifier.

Explain the trade-off between:

- referencing the numeric `nas.id`
- referencing `nas.nasname`
- storing another immutable application-side NAS identifier

Choose one and explain why.

Do not create a foreign key across databases unless the selected MySQL/MariaDB environment makes this practical and desirable.

If cross-database foreign keys are not advisable, use an application-level reference and explain how integrity is maintained.

---

# Captive Portal Theme Requirements

Create a normalized theme architecture in DB1.

At minimum consider:

## `portal_themes`

Potential fields:

```text
id
tenant_id
name
slug
description
status
logo_url
favicon_url
primary_color
secondary_color
background_color
background_image_url
welcome_text
button_text
created_at
updated_at
```

Do not blindly use these exact fields.

Evaluate which should belong in the main theme table versus a settings table.

---

# Theme Settings

Brainstorm whether a separate table such as:

```text
portal_theme_settings
```

is appropriate.

For example:

```text
id
theme_id
setting_key
setting_value
created_at
updated_at
```

Consider whether a key/value table is appropriate or whether strongly typed columns are better.

Choose the simpler approach that is maintainable for this ISP platform.

---

# Theme Assignment Model

Determine the cleanest way to support:

```text
Tenant → Theme
Site → Theme
NAS → Theme
```

Do NOT introduce unnecessary duplication.

Think through these possibilities:

### Model A

```text
hotspot_sites.active_theme_id
```

### Model B

```text
nas_portal_themes
```

### Model C

```text
tenant_portal_themes
```

### Model D

A single generalized assignment table.

Compare the approaches and choose the simplest architecture suitable for my platform.

Consider inheritance:

```text
Tenant default theme
        ↓
Site override
        ↓
Specific NAS override
```

But do not implement inheritance if it creates unnecessary complexity.

---

# Recommended Principle

The preferred outcome should be:

```text
Identify site/NAS
       ↓
Find active theme
       ↓
Load theme configuration
       ↓
Render portal
```

The portal should NOT contain logic such as:

```php
if ($nas == 1) {
    include 'theme1.php';
}

if ($nas == 2) {
    include 'theme2.php';
}
```

Instead:

```text
database configuration
        ↓
theme lookup
        ↓
template rendering
```

Use data-driven configuration.

---

# URL / Portal Context

Design the architecture around a captive portal URL similar to:

```text
https://portal.example.com/hotspot/login.php
    ?site=MOLO01
    &mac=AA:BB:CC:DD:EE:FF
    &ip=192.168.88.25
    &dst=https%3A%2F%2Fgoogle.com
    &link_login_only=...
    &chap_id=...
    &chap_challenge=...
```

Explain:

1. Which values originate from MikroTik.
2. Which values are application-generated.
3. Which values are safe to trust.
4. Which values must be validated.
5. Which values should only be carried through the request and should not be treated as identity.
6. Which values should be stored in a PHP session rather than repeatedly passed through URLs.

---

# PHP Theme Lookup Flow

Provide a complete but simple flow:

```text
MikroTik
   ↓
redirect.html
   ↓
portal/login.php
   ↓
read request context
   ↓
validate site
   ↓
identify associated NAS/site
   ↓
lookup active theme
   ↓
lookup theme settings
   ↓
render frontend
```

Provide PHP examples showing:

```php
$_GET['site']
$_GET['mac']
$_GET['ip']
$_GET['dst']
$_GET['link_login_only']
$_GET['chap_id']
$_GET['chap_challenge']
```

Then show how PHP performs the database lookups.

Use prepared statements.

Do not put SQL credentials directly inside the example controller.

---

# FreeRADIUS Authentication Separation

Clearly maintain this separation:

## DB1

Controls:

- tenants
- sites
- portal themes
- packages/plans
- vouchers
- payments
- portal configuration
- application sessions
- business rules

## DB2 / FreeRADIUS

Controls:

- NAS
- authentication attributes
- authorization attributes
- groups
- accounting
- authentication logging

Explain exactly where the theme relationship belongs.

The theme MUST NOT be stored in FreeRADIUS tables unless there is a genuine RADIUS protocol requirement.

---

# NAS Seeding Requirement

The FreeRADIUS SQL schema has already been installed.

I may provide the actual current `nas` rows/schema.

Generate **seed INSERT statements only where appropriate** to register my real MikroTik NAS devices in the existing FreeRADIUS `nas` table.

Example conceptual data:

```text
nasname
shortname
type
ports
secret
server
community
description
```

Do not change the table definition.

Clearly distinguish:

```text
SCHEMA CHANGES
```

from:

```text
DATA SEEDING
```

I am allowed to seed data into the existing FreeRADIUS tables.

I am NOT allowing structural modification of the FreeRADIUS database.

Do not invent real production secrets.

Use placeholders such as:

```text
REPLACE_WITH_SECURE_RADIUS_SECRET
```

Never hard-code a real secret.

---

# Required Database Deliverables

Produce:

## 1. Current-schema analysis

Show how existing DB1 tables should be reused.

## 2. New tables

Only create genuinely missing tables.

For each table provide:

- purpose
- columns
- primary key
- foreign keys
- indexes
- uniqueness constraints
- relationship to existing tables

## 3. Relationship map

Provide a clear ASCII ER diagram such as:

```text
radius_db.nas
       |
       | mapping
       v
DB1.hotspot_sites
       |
       +---- DB1.tenants
       |
       +---- DB1.portal_themes
       |
       +---- DB1.plans
       |
       +---- DB1.vouchers
       |
       +---- DB1.sessions
```

## 4. Cardinality

Explicitly state:

```text
Tenant 1 ─── N Sites
Site   N ─── 1 NAS
Site   N ─── 1 Theme
Theme  1 ─── N Settings
Plan   1 ─── N Vouchers
```

Adjust these based on the actual schema.

---

# SQL Deliverables

Generate SQL for:

1. DB1 custom tables that are missing.
2. DB1 foreign keys.
3. DB1 indexes.
4. Optional seed data for initial themes.
5. FreeRADIUS `nas` INSERT statements only.
6. NO ALTER TABLE statements against existing FreeRADIUS tables.
7. NO DROP statements against FreeRADIUS tables.
8. NO modifications to the FreeRADIUS schema.

Use MySQL/MariaDB syntax compatible with PHP 8.x development on XAMPP.

---

# Captive Portal Theme Example

Provide at least three example themes:

```text
default
premium
student
```

Example:

```text
Site: MOLO01
NAS: MikroTik-Molo
Theme: default
```

```text
Site: NAKURU01
NAS: MikroTik-Nakuru
Theme: premium
```

```text
Site: KISUMU01
NAS: MikroTik-Kisumu
Theme: student
```

Show how changing the DB assignment changes the portal without editing PHP templates.

---

# Frontend Rendering

Show a PHP example where:

```php
$theme['primary_color']
$theme['logo_url']
$theme['welcome_text']
```

are loaded from DB1 and rendered into the frontend.

Use output escaping.

Explain the difference between:

```text
theme data
```

and:

```text
theme template
```

Prefer:

```text
DB = configuration
PHP/templates = presentation structure
```

rather than storing entire HTML documents in the DB.

---

# MikroTik Integration

Show the minimum custom HotSpot files required:

```text
redirect.html
login.html
```

Explain whether each one is actually necessary in the proposed external portal architecture.

Show how MikroTik variables become PHP query parameters.

Example:

```text
$(mac)
$(ip)
$(link-orig)
$(link-login-only)
$(chap-id)
$(chap-challenge)
```

Then show how the resulting URL reaches:

```text
/login.php
```

Do not invent MikroTik variables that are not supported by the target RouterOS HotSpot implementation.

---

# Security Requirements

The design must address:

- NAS spoofing
- site spoofing
- malicious `site` parameter
- malicious `dst` parameter
- open redirect vulnerabilities
- SQL injection
- XSS
- session fixation
- exposing RADIUS secrets
- exposing database credentials
- trusting client IP/MAC blindly
- replaying portal URLs

Keep the implementation practical.

Avoid enterprise-level complexity unless necessary.

---

# Final Architecture

At the end provide one concise architecture diagram:

```text
                    ┌─────────────────────┐
                    │      MikroTik       │
                    │     HotSpot NAS     │
                    └──────────┬──────────┘
                               │
                               │ captive redirect
                               ▼
                    ┌─────────────────────┐
                    │  PHP Captive Portal │
                    │      login.php      │
                    └──────────┬──────────┘
                               │
                        site/NAS lookup
                               │
                               ▼
              ┌────────────────────────────────┐
              │             DB1                  │
              │        SaaS / Billing            │
              │                                  │
              │ tenants                          │
              │ hotspot_sites                    │
              │ portal_themes                    │
              │ theme_settings                   │
              │ plans                            │
              │ vouchers                         │
              │ payments                         │
              └───────────────┬────────────────┘
                              │
                         authentication
                              │
                              ▼
              ┌────────────────────────────────┐
              │             DB2                  │
              │          radius_db              │
              │                                  │
              │ nas                              │
              │ radcheck                         │
              │ radreply                         │
              │ radusergroup                     │
              │ radgroupcheck                    │
              │ radgroupreply                    │
              │ radacct                          │
              │ radpostauth                      │
              └────────────────────────────────┘
                              │
                              ▼
                       FreeRADIUS
                              │
                              ▼
                        MikroTik access
```

---

# Important Output Rules

Do not give me a generic textbook architecture.

Base the design on the actual existing tables I provide.

If an existing DB1 table already solves a problem, reuse it.

Never modify the FreeRADIUS schema.

Use the existing FreeRADIUS `nas` table as the source of truth for registered RADIUS clients.

Keep the portal theme relationship in DB1.

Keep FreeRADIUS authentication/accounting in DB2.

Do not duplicate FreeRADIUS functionality inside DB1.

Do not make the architecture unnecessarily complex.

Think in terms of:

```text
NAS identification
        ↓
site mapping
        ↓
theme mapping
        ↓
portal rendering
        ↓
billing/authentication
        ↓
FreeRADIUS
        ↓
MikroTik authorization
```

The final answer should include the schema, relationships, SQL, sample seed data, PHP lookup flow, MikroTik URL flow, security considerations, and a complete explanation of how everything fits together.
:::