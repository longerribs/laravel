# AlphaConnect HotSpot — Connection Sequence

## Mental Model

The router is the gatekeeper. The browser never chooses what it sees first — the HotSpot state machine does.

```
Client device                MikroTik Router           AlphaConnect Laravel          FreeRADIUS
     |                             |                           |                         |
     |--- HTTP request ----------->|                           |                         |
     |                             | (not authenticated)       |                         |
     |<-- serves rlogin.html ------|                           |                         |
     |    (fallback: redirect.html)|                           |                         |
     |                             |                           |                         |
     |--- JS redirect: GET /portal/login?site=$(hotspot)&site_code=MOLO01&mac=$(mac)&ip=$(ip)&dst=$(link-orig)&link_login_only=$(link-login-only)&chap_id=$(chap-id)&chap_challenge=$(chap-challenge) ---->|
     |                             |                           |                         |
     |                             |             PortalController@login                  |
     |                             |             1. resolveSite() via site_code,         |
     |                             |                hotspot_server_name, or id           |
     |                             |             2. stores session('hotspot_context')    |
     |                             |             3. loads plans + theme from DB1         |
     |<-----------------------------------------------------------dynamic.blade.php -----|
     |   (M-Pesa tab / Voucher tab)                            |                         |
     |                             |                           |                         |
     |--- POST /hotspot/payment/initiate (plan_id, msisdn, site_code) ------------------>|
     |                             |                     PaymentController@initiate      |
     |                             |                     - validates plan scoped to tenant|
     |                             |                     - loads authoritative price     |
     |                             |                     - creates TransActionKe (pending)|
     |                             |                     - creates HotspotAccess (pending)|
     |                             |                     - Daraja STK Push ←→ Safaricom |
     |<-----------------------------------------------------------{ checkout_request_id }|
     |   (PIN prompt on phone)                                 |                         |
     |                             |                           |                         |
     |--- polling GET /hotspot/payment/status?checkout_id=... ->|                         |
     |                             |                           |                         |
     |   (user pays on phone)                    Safaricom callback                      |
     |                             |             POST /payment/callback/mpesa            |
     |                             |             CallbackController (HTTP 200 after processing)|
     |                             |             PaymentCallbackProcessor                |
     |                             |               - validates receipt & amount          |
     |                             |               - marks TransActionKe = completed     |
     |                             |               - creates Payment audit record        |
     |                             |               - after DB commit, activates inline  |
     |                             |                           |                         |
     |                             |               AccessActivationService               |
     |                             |                 status: pending → provisioning      |
     |                             |                 HotspotRadiusSyncService            |
     |                             |                   generates random 16-char password |
     |                             |                   stores encrypted_radius_password  |
     |                             |                   writes radcheck (Cleartext-Password)-->|
     |                             |                   writes radreply (Session-Timeout,     |
     |                             |                     Mikrotik-Rate-Limit) ------------->|
     |                             |                   writes radusergroup (plan group)--->|
     |                             |                 status: provisioning → active        |
     |                             |        (if sync fails: remains provisioning; retry   |
     |                             |         via manual action or scheduled reconciliation)|
     |                             |                           |                         |
     |--- GET /hotspot/payment/status -------------------------------- access_ready:true -|
     |<-----------------------------------------------------------{ status: completed }  |
     |   (portal JS redirects to /hotspot/connect)             |                         |
     |                             |                           |                         |
     |--- GET /hotspot/connect (access ID is in the Laravel session) --->ConnectController|
     |                             |                           |  verify active access   |
     |                             |                           |  verify site ownership  |
     |                             |                           |  Crypt::decryptString() |
     |<-----------------------------------------------------------connect_handoff.blade  |
     |   (JS detects chap_id/challenge)                        |                         |
     |   [if http-chap]: password = hexMD5(chap_id + password + chap_challenge)          |
     |   [if http-pap]:  password = cleartext                  |                         |
     |                             |                           |                         |
     |--- POST $(link-login-only) username=hs_1_42 password=<hash or cleartext> -------->|
     |                             | RouterOS calls FreeRADIUS |                         |
     |                             |   Access-Request -------->|                         |
     |                             |   Access-Accept <---------|                         |
     |                             | (session started, Session-Timeout enforced by router)|
     |<-- HTTP redirect to dst ----|                           |                         |
     |   (internet access granted) |                           |                         |
     |                             |--- Accounting-Start ----->|                         |
     |   ...session in progress... |--- Accounting-Update ---->|   (radacct updated)     |
     |                             |--- Accounting-Stop  ----->|   (session complete)    |
```

For the normal M-Pesa path, RADIUS provisioning runs synchronously after the payment
database transaction commits; it is not dispatched to `ActivateHotspotAccess`. If
provisioning fails, `hotspot:reconcile` retries pending/provisioning accesses associated
with completed transactions. It is scheduled every minute, so the Laravel scheduler
must be running for this fallback. The session-guarded manual force-activation endpoint
is another retry path.

The standard portal redirect includes `site_code`, MAC/IP, original destination,
RouterOS login URL, and CHAP values in the `/portal/login` query string. `site_code`
is a public site identifier, not a credential. The other values can reveal device or
network context and may appear in browser history or request logs. The portal URL does
not carry the RADIUS password or M-Pesa PIN.

---

## Voucher Redemption Path

```
     |--- POST /hotspot/voucher/redeem (voucher_code, phone, site_code) -------------->|
     |                             |             VoucherController@redeem              |
     |                             |             VoucherRedemptionService@redeem        |
     |                             |               1. lockForUpdate() on voucher row   |
     |                             |               2. require status available/unused |
     |                             |               3. mark voucher = 'used'            |
     |                             |               4. create HotspotAccess             |
     |                             |               5. AccessActivationService          |
     |                             |               6. HotspotRadiusSyncService         |
     |                             |               7. stores access ID in session       |
     |<--------------------------------------{ success, access_id, username, expires_at }|
     |   (portal JS redirects to /hotspot/connect)             |                       |
     |--- GET /hotspot/connect -------------------------------------------->             |
     |   (same CHAP/PAP handoff as M-Pesa path above)                                  |
```

Voucher redemption calls `AccessActivationService` synchronously. On success, the
controller stores the access ID in the Laravel session for the connection handoff.

---

## MikroTik HotSpot Files — Role of Each

| File | When MikroTik Serves It | What It Does |
|---|---|---|
| `rlogin.html` | Unauthenticated client requests a **remote** host | JS redirect → `/portal/login` with all session vars |
| `redirect.html` | Fallback: root `/` request, or `rlogin.html` absent | Same JS redirect as above |
| `login.html` | Client requests `/login` directly on the HotSpot host | Local fallback form (not the main path) |
| `alogin.html` | After successful authentication | Auto-redirect to `$(link-orig)` |
| `logout.html` | After session ends | Logout confirmation |
| `error.html` | Authentication or router error | Error message |
| `radvert.html` | RouterOS HotSpot advertisement page | Generated as part of the site bundle |
| `status.html` | Authenticated client requests `/status` | Uptime, bytes in/out, Logout button |
| `md5.js` | Included in `login.html` for CHAP hashing | `hexMD5(chap-id + password + chap-challenge)` |

> **Bundle generated by**: `App\Services\RouterOs\HotspotBundleGenerator`
> **Blade templates at**: `resources/views/hotspot/routeros/`

---

## Variables MikroTik Substitutes

RouterOS replaces `$(...)` at runtime when serving `.html` files:

| Variable | Sent to Laravel as | Purpose |
|---|---|---|
| `$(hotspot)` | `site` | HotSpot server name → resolves `hotspot_sites.hotspot_server_name` |
| `$(link-orig)` | `dst` | Original destination URL |
| `$(link-login-only)` | `link_login_only` | RouterOS login servlet POST target |
| `$(chap-id)` | `chap_id` | CHAP session ID |
| `$(chap-challenge)` | `chap_challenge` | CHAP challenge bytes |
| `$(mac)` | `mac` | Client MAC address |
| `$(ip)` | `ip` | Client DHCP IP address |

---

## Deployment Checklist

Before a site goes live, for each router:

- [ ] Generate the router bundle: `php artisan app:refresh-hotspot-files`
- [ ] Upload `public/hotspot/{site_code}/` contents to router flash: **Files → hotspot/**
- [ ] Set `hotspot_sites.hotspot_server_name` in DB to match `/ip hotspot print` server name
- [ ] Set RouterOS HotSpot Profile: `html-directory=hotspot login-by=http-pap,http-chap,mac-cookie use-radius=yes`
- [ ] Verify `routers.management_ip`, `api_username`, `secret_key` in DB for Native API access
- [ ] Verify FreeRADIUS `radius` DB connection in `.env` (`DB_RADIUS_*` keys)
- [ ] Verify NAS entry in `radius_db.nas` for each router IP and shared secret
- [ ] Run `php artisan migrate` against live MariaDB
- [ ] Test Daraja sandbox callback flow end-to-end
- [ ] Test voucher redemption end-to-end
- [ ] Test RouterOS `/ip/hotspot/active` session listing via `HotspotSessionService`
