# MikroTik HotSpot Servlet Pages & AlphaConnect Integration

In AlphaConnect, the MikroTik router serves minimal static HTML servlet pages from its `hotspot/` directory to intercept unauthenticated users and forward them to the central Laravel portal.

---

## 1. The Core Servlet Files Managed by AlphaConnect

The `App\Services\RouterOs\HotspotBundleGenerator` defines these 9 files for each site bundle (`public/hotspot/{site_code}/`). It renders a file only when the corresponding Laravel view exists:

| File | When MikroTik Serves It | Role in AlphaConnect Flow |
|---|---|---|
| **`rlogin.html`** | Unauthenticated user requests an **external/remote host** (primary trigger). | Standardizes router variables (`site`, `site_code`, `mac`, `ip`, `dst`, `link_login_only`, `chap_id`, `chap_challenge`) and JS-redirects to `/portal/login`. |
| **`redirect.html`** | RouterOS fallback redirect page. | Uses the same JS redirect when RouterOS serves it; this does not guarantee every possible client entry point is captured. |
| **`login.html`** | User explicitly navigates to `/login` on the router host. | Local fallback form posting to `$(link-login-only)`. |
| **`error.html`** | RouterOS HotSpot auth error. | Displays the router error and a link back to the portal. |
| **`md5.js`** | Included when `http-chap` is enabled on the HotSpot Server Profile. | Standalone MD5 helper for calculating `hexMD5(chap-id + password + chap-challenge)`. |
| **`alogin.html`** | Displayed immediately after successful authentication. | Auto-redirects client to their original destination (`$(link-orig)`). |
| **`status.html`** | Authenticated user visits status servlet (`/status`). | Displays live uptime, IP, MAC, bytes used, and a Logout button. |
| **`logout.html`** | User logs out or session is terminated. | Confirms session termination and offers a link to log back in. |
| **`radvert.html`** | RouterOS HotSpot advertisement page. | Generated as part of the static bundle. |

---

## 2. Router Substitution Variables

RouterOS replaces `$(...)` tokens at runtime before sending the HTML to the client:

- `$(hotspot)`: Hotspot server name (matches `hotspot_sites.hotspot_server_name`).
- `$(link-orig)`: The original URL the user attempted to visit (`dst`).
- `$(link-login-only)`: The internal RouterOS login servlet URL (e.g. `http://172.19.2.1/login`).
- `$(chap-id)`: Hexadecimal CHAP session ID.
- `$(chap-challenge)`: Hexadecimal CHAP challenge string.
- `$(mac)`: Client hardware MAC address.
- `$(ip)`: Client DHCP IP address.
- `$(username)`: Authenticated RADIUS username (in `status.html` / `alogin.html`).
- `$(uptime)`: Active session duration (in `status.html`).

---

## 3. How the Servlet Files Connect to Laravel

```text
1. Router serves rlogin.html
         ↓
2. JavaScript redirects to Laravel:
   GET /portal/login?site=hotspot1&site_code=MOLO01&mac=...&ip=...&dst=...
       &link_login_only=...&chap_id=...&chap_challenge=...
         ↓
3. PortalController stores variables in session('hotspot_context')
         ↓
4. Customer completes M-Pesa STK payment or Voucher redemption
         ↓
5. Laravel activates access and writes to FreeRADIUS (radcheck, radreply)
         ↓
6. Customer device reaches /hotspot/connect (ConnectController)
         ↓
7. connect_handoff.blade.php auto-submits POST back to $(link-login-only)
   (uses hexMD5 for http-chap, or cleartext for http-pap)
         ↓
8. Router serves alogin.html → User is connected to the Internet!
```

`site_code` is a public site identifier, not an authorization secret. The redirect
also places MAC/IP, destination, RouterOS login URL, and CHAP values in the URL; these
values may appear in browser history or request logs.

---

## 4. Deployment Instructions

1. Generate the site bundle using:
   ```bash
   php artisan app:refresh-hotspot-files
   ```
2. Upload the generated files from `public/hotspot/{site_code}/` to the router flash storage under `hotspot/` (via Winbox Files or FTP).
3. In RouterOS:
   ```routeros
   /ip hotspot profile set [find default=yes] html-directory=hotspot login-by=http-pap,http-chap,mac-cookie use-radius=yes
   ```
