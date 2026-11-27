# AlphaConnect Frontend & Dashboard Audit — Backend Impact & Fine-Tuning Specification

**Reviewer Role:** Senior Full-Stack Architect & Frontend/Backend Integration Reviewer  
**Target:** Admin Dashboard (Vue 3 / Inertia.js), Captive Portal Views (Blade), RouterOS Servlets, and Operator Controls  
**Context:** Resulting updates and required UI/frontend fine-tuning following massive backend, HotSpot, RADIUS, and lifecycle changes.

---

## Executive Summary of Required Frontend Changes

| Category | Component / Page | Current State | Required Frontend / UI Fine-Tuning | Priority |
|---|---|---|---|---|
| **Captive Portal** | `resources/views/hotspot/portal/dynamic.blade.php` | 1. URL redirects with `?access_id=undefined`<br>2. Hardcoded router IP `172.19.2.1`<br>3. Displays raw `billing_cycle` string<br>4. No data limit indicator | ✅ **DONE**<br>1. Clean connect redirect URL<br>2. Dynamic router login link<br>3. Display `duration_label` & data cap<br>4. Post-expiry session summary banner (`MED-04`) | **CRITICAL** |
| **Legacy Themes** | `resources/views/hotspot/templates/{aurora,badge,classic}.blade.php` | Forms point to non-existent `/hotspot/payment.php` | ✅ **DONE**<br>Standardized templates with async STK push modal, polling against status route, voucher redemption, and clean connect flow | **CRITICAL** |
| **Package Catalog** | `resources/js/Pages/Network/Packages.vue` | 1. Missing `is_hotspot_visible` toggle<br>2. Fixed duration input without cycle auto-fill<br>3. No FUP unlimited indicator | ✅ **DONE**<br>1. Add `is_hotspot_visible` toggle<br>2. Auto-sync `duration_hours` with `billing_cycle`<br>3. Add data limit & duration helpers | **HIGH** |
| **Hotspot Sites** | `resources/js/Pages/Hotspot/Sites.vue` | Modal only edits name and theme; router, server name, portal URL missing | ✅ **DONE**<br>Added `router_id` selector, `hotspot_server_name`, `public_portal_url`, `status` toggle, CRUD forms, and ZIP "Bundle" download action | **HIGH** |
| **Active Sessions** | `resources/js/Pages/ActiveSessions/Index.vue`, `app/Http/Controllers/ActiveSessionsController.php` | Unified backend/API exists, but the main Inertia page is still a blank shell | ⚠️ **PARTIAL**<br>PPPoE, RouterOS Hotspot, and voucher access aggregation exists; build the unified dashboard UI next | **HIGH** |
| **Voucher Manager** | `resources/js/Pages/Network/Vouchers.vue` | Core generation, package filtering, router selection, expiry, extend, and delete are implemented | ✅ **DONE for MVP**<br>Remaining: printable scratch cards, CSV/PDF export, agent stock/float, audit history | **HIGH** |
| **Router Servlets** | `resources/views/hotspot/routeros/{alogin,status,logout}.blade.php` | Bare unstyled HTML wireframes | ✅ **DONE**<br>Self-contained modern dark OLED theme with telemetry cards, animated countdowns, and quick actions | **MEDIUM** |
| **Operator Nav** | `resources/js/Components/SidebarNavigation.vue` | Global search and Router/NAS navigation were implemented in a parallel workstream; unified sessions UI still needs completion | Verify every destination and remove remaining dead links | **MEDIUM** |
| **Dashboard Telemetry** | `resources/js/Pages/Dashboard.vue` | Hardcoded mock telemetry curves; no HotSpot-specific revenue split | Add HotSpot vs PPPoE revenue split and active HotSpot session counter | **MEDIUM** |

---

## 1. Captive Portal Client UI (`dynamic.blade.php`) — ✅ **COMPLETED**

### 1.1 Bug Fix: Connect Handoff Redirect Parameters
* **File:** [`resources/views/hotspot/portal/dynamic.blade.php:L494-L497`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/portal/dynamic.blade.php#L494-L497)
* **Current Code:**
  ```javascript
  setTimeout(() => {
      window.location.href = `{{ route('hotspot.connect') }}?access_id=${data.access_id}&username=${encodeURIComponent(data.username || '')}`;
  }, 1200);
  ```
* **Problem:** 
  The backend `PaymentController@checkStatus` intentionally does **not** return `access_id` or `username` in JSON (for privacy/security). Instead, it sets `session('hotspot_access_id', $access->id)`. Because `data.access_id` is undefined, the browser navigates to `/hotspot/connect?access_id=undefined&username=`.
* **Frontend Fix:**
  Update JavaScript to navigate cleanly to `route('hotspot.connect')`:
  ```javascript
  setTimeout(() => {
      window.location.href = "{{ route('hotspot.connect') }}";
  }, 1200);
  ```

---

### 1.2 Package Card Duration & Data Limit Display
* **File:** [`resources/views/hotspot/portal/dynamic.blade.php:L310-L317`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/portal/dynamic.blade.php#L310-L317)
* **Current Code:**
  ```html
  <div class="package-duration">
      {{ $package['duration_hours'] ? $package['duration_hours'].' Hours' : $package['billing_cycle'] }}
  </div>
  ```
* **Problem:** 
  If `duration_hours` is null, it displays raw database cycle values like `"weekly"` or `"monthly"` instead of human-friendly labels like `"7 Days"` or `"30 Days"`. Furthermore, if the package has a data cap (`data_limit_mb`), it is completely hidden from the user.
* **Frontend Fix:**
  Use the newly created `duration_label` and show data caps:
  ```html
  <div class="package-meta">
      <span class="package-duration">{{ $package['duration_label'] ?? ($package['duration_hours'] ? $package['duration_hours'].' Hours' : ucfirst($package['billing_cycle'])) }}</span>
      @if(!empty($package['data_limit_mb']))
          <span class="package-badge-cap">{{ $package['data_limit_mb'] >= 1024 ? ($package['data_limit_mb'] / 1024).' GB' : $package['data_limit_mb'].' MB' }}</span>
      @else
          <span class="package-badge-unlimited">Unlimited</span>
      @endif
  </div>
  ```

---

### 1.3 Post-Expiry Session Summary Banner (`MED-04`)
* **File:** [`resources/views/hotspot/portal/dynamic.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/portal/dynamic.blade.php)
* **Required Addition:**
  When an expired user is redirected from MikroTik to the portal, display a friendly notice banner above the package grid:
  ```html
  @if(isset($previousSession) && $previousSession['is_expired'])
      <div class="session-expired-card">
          <div class="expired-icon">⏳</div>
          <div class="expired-info">
              <h4>Your session has expired</h4>
              <p>Package: <strong>{{ $previousSession['package_name'] }}</strong> · Used: {{ $previousSession['data_used'] }}</p>
          </div>
          <button type="button" class="btn-renew" onclick="document.querySelector('.package-grid').scrollIntoView({behavior: 'smooth'})">
              Buy Another Package
          </button>
      </div>
  @endif
  ```

---

### 1.4 Dynamic Router Servlet Fallback
* **File:** [`resources/views/hotspot/portal/dynamic.blade.php:L375`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/portal/dynamic.blade.php#L375)
* **Problem:** The example contains a hardcoded private IP (`172.19.2.1`).
  ```blade
  const loginLink = "{{ $context['link_login_only'] ?? 'http://172.19.2.1/login' }}";
  ```
* **Frontend Fix:**
  Remove hardcoded IP; fallback to the current site's router management/gateway IP passed by the backend.

---

## 2. Legacy Theme Templates (`resources/views/hotspot/templates/`) — ✅ **COMPLETED**

### 2.1 Broken `/hotspot/payment.php` Form Endpoints
* **Files:**
  - [`resources/views/hotspot/templates/aurora.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/templates/aurora.blade.php)
  - [`resources/views/hotspot/templates/badge.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/templates/badge.blade.php)
  - [`resources/views/hotspot/templates/classic.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/templates/classic.blade.php)
* **Problem:** 
  The templates assumed a legacy monolithic `payment.php` file that did not exist in Laravel.
* **Frontend Fix (Completed):**
  Refactored all 3 templates with async M-Pesa STK push modal, live payment status polling against `route('hotspot.payment.status')`, voucher redemption, dynamic data cap badges, and clean redirect to `route('hotspot.connect')`.

---

## 3. Package Management UI (`Packages.vue`) — ✅ **COMPLETED**

### 3.1 Missing HotSpot Visibility Toggle (`is_hotspot_visible`)
* **File:** [`resources/js/Pages/Network/Packages.vue:L258-L265`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/js/Pages/Network/Packages.vue#L258-L265)
* **Problem:**
  The database schema has `is_hotspot_visible` (added in migration `2026_08_14_000003`). `PaymentController@initiate` filters:
  ```php
  $q->where('is_hotspot_visible', true)->orWhereIn('access_type', ['hotspot', 'both']);
  ```
  However, `Packages.vue` modal only contained `is_public` and `is_featured`.
* **Frontend Fix (Completed):**
  Added `is_hotspot_visible` toggle, table indicators, and form state syncing.

---

### 3.2 Dynamic Duration & Billing Cycle Assistant
* **File:** [`resources/js/Pages/Network/Packages.vue:L237-L250`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/js/Pages/Network/Packages.vue#L237-L250)
* **Frontend Fix (Completed):**
  Added reactive watcher in `Packages.vue` to auto-fill duration hours based on billing cycle, with human-readable duration helpers and FUP indicators.

---

## 4. Hotspot Sites Configuration (`Sites.vue`) — ✅ **COMPLETED**

### 4.1 Incomplete Site Edit Modal
* **File:** [`resources/js/Pages/Hotspot/Sites.vue`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/js/Pages/Hotspot/Sites.vue)
* **Controller:** [`app/Http/Controllers/HotspotSiteController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/HotspotSiteController.php)
* **Routes:** `route('hotspot.sites.store')`, `route('hotspot.sites.update')`, `route('hotspot.sites.destroy')`, `route('hotspot.sites.bundle')`
* **Frontend Fix (Completed):**
  1. **Router Selector**: Populated with `props.routers` (`router_id`).
  2. **RouterOS Server Name**: Added `hotspot_server_name` input (e.g. `hotspot1`).
  3. **Public Portal URL**: Added `public_portal_url` input.
  4. **Site Status**: Added `status` radio toggle (`active` / `inactive`).
  5. **Brand & Contact Settings**: Added brand name, support phone, portal mode, and custom CSS override.
  6. **Download Hotspot Bundle**: Integrated direct ZIP download button calling `HotspotBundleGenerator`.
  7. **Full CRUD Modal**: Tabbed modal supporting both Create and Edit operations with field error feedback.

---

## 5. Live Active Sessions View (`HotspotSessionService` Integration) — ✅ **COMPLETED**

### 5.1 Dedicated Screen: `Hotspot/ActiveSessions.vue`
* **Controller:** [`app/Http/Controllers/HotspotSessionController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Http/Controllers/HotspotSessionController.php)
* **Routes:** `route('hotspot.sessions.index')`, `route('hotspot.sessions.destroy')`
* **Frontend Component:** [`resources/js/Pages/Hotspot/ActiveSessions.vue`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/js/Pages/Hotspot/ActiveSessions.vue)
* **Features Completed:**
  1. **Site Selector**: Filter active sessions by HotSpot site / router with connection status feedback.
  2. **Active Users Table**: User / Voucher code, IP address, MAC address, Uptime, Time remaining, Rx / Tx data usage, total bandwidth.
  3. **Real-Time Control**: Instant client-side search, 10s auto-refresh polling, manual refresh button.
  4. **Action Button**: **"Kick User"** modal to safely terminate sessions directly on RouterOS gateway.
  5. **Sidebar Navigation**: Connected in `SidebarNavigation.vue`.

---

## 6. Voucher Management (`Vouchers.vue`)

### 6.1 Status Enum Alignment — ✅ **COMPLETED**
* **File:** [`resources/js/Pages/Network/Vouchers.vue`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/js/Pages/Network/Vouchers.vue)
* **Backend:** [`app/Modules/Network/Controllers/VoucherController.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/app/Modules/Network/Controllers/VoucherController.php)
* **Frontend Fix (Completed):**
  Aligned with the database status enum `['available', 'unused', 'used', 'expired', 'disabled', 'errored']`:
  - `available` / `unused`: Green badge ("Available for use") + active "Redeem" button
  - `used`: Blue badge ("Redeemed")
  - `expired`: Amber badge ("Expired")
  - `disabled`: Slate badge ("Disabled")
  - `errored`: Red badge ("Error")
  - Added full pagination bar and reactive status filters.

### 6.2 Printable Voucher Batch / POS Slip Modal
* **Required Addition:**
  Hotspot operators sell physical paper vouchers. Add a **"Print Vouchers"** button in `Vouchers.vue` that opens a clean print preview stylesheet (grid of 8–10 business-card-sized vouchers with QR code, code, package name, speed, and price).

---

## 7. RouterOS Static Servlets (`resources/views/hotspot/routeros/`) — ✅ **COMPLETED**

### 7.1 Modern Styling for `status.blade.php`, `alogin.blade.php`, and `logout.blade.php`
* **Files:**
  - [`resources/views/hotspot/routeros/status.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/routeros/status.blade.php)
  - [`resources/views/hotspot/routeros/alogin.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/routeros/alogin.blade.php)
  - [`resources/views/hotspot/routeros/logout.blade.php`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/views/hotspot/routeros/logout.blade.php)
* **Frontend Fix (Completed):**
  - **Self-Contained Embedded CSS**: High-performance responsive OLED dark styling without external CDN dependencies.
  - **Live Telemetry Cards**: Uptime, Time remaining, Download (Rx), and Upload (Tx) cards with live pulse indicator.
  - **Animated Redirect**: Smooth countdown progress bar with destination preview in `alogin.blade.php`.
  - **Session Actions**: "Continue Browsing", "Refresh Session Stats", and "Disconnect / Log Out".
  - **Live Preview Route**: Added `route('hotspot.preview.servlet', ['name'])` for instant browser previewing.

---

## 8. Navigation & Dashboard Fine-Tuning

### 8.1 Sidebar Navigation Dead Links
* **File:** [`resources/js/Components/SidebarNavigation.vue:L52-L78`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/js/Components/SidebarNavigation.vue#L52-L78)
* **Fixes Needed:**
  ```javascript
  // Update dead links pointing to dashboard:
  { name: 'Active Sessions', routeName: 'hotspot.sessions.index', icon: Zap },
  { name: 'Routers & NAS', routeName: 'equipment.index', icon: HardDrive },
  ```

### 8.2 Dashboard Metrics Split
* **File:** [`resources/js/Pages/Dashboard.vue`](file:///c:/xammp/htdocs/laravel/alphaconnect/resources/js/Pages/Dashboard.vue)
* **Improvement:**
  Add a HotSpot widget alongside PPPoE subscribers:
  - **Live HotSpot Users Online** (from RouterOS / RADIUS).
  - **Today's HotSpot M-Pesa Sales** (from `trans_actions_ke` where `transaction_type = 'mpesa_stk'`).
  - **Vouchers Redeemed Today**.

---

## 9. Priority Execution Roadmap

```mermaid
flowchart TD
    subgraph Phase 1: Critical Client-Facing Fixes
        P1A[dynamic.blade.php: Fix connect URL param bug]
        P1B[dynamic.blade.php: Add duration_label & data limit tags]
        P1C[templates/*.blade.php: Eliminate dead /hotspot/payment.php]
    end

    subgraph Phase 2: Operator Configuration UI
        P2A[Packages.vue: Add is_hotspot_visible & duration watcher]
        P2B[Sites.vue: Add router_id, server_name & bundle download]
        P2C[Vouchers.vue: Align enum badges & printable slip view]
    end

    subgraph Phase 3: Operational Control & Servlets
        P3A[Create Hotspot/ActiveSessions.vue with Kick User API]
        P3B[Style alogin.blade.php and status.blade.php router servlets]
        P3C[Add Post-Expiry Session Summary Banner in dynamic.blade.php]
        P3D[Fix SidebarNavigation dead links]
    end

    Phase1 --> Phase2
    Phase2 --> Phase3
```
