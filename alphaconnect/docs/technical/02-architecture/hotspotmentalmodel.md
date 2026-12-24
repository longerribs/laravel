# AlphaConnect HotSpot — Mental Model

> **The fundamental distinction:** The MikroTik router intercepts first. Laravel only sees the browser *after* the router has attached its context to the URL.

---

## 1. The Complete Customer Journey

```text
1. Customer connects to the MikroTik HotSpot Wi-Fi SSID.
         ↓
2. MikroTik DHCP assigns IP; router detects the device is unauthenticated.
         ↓
3. Customer opens a browser or OS triggers captive portal detection
   (e.g. requests http://connectivitycheck.gstatic.com/generate_204).
         ↓
4. Router intercepts the request and serves rlogin.html (or redirect.html).
   RouterOS substitutes variables before delivering the page:
     $(hotspot)         → HotSpot server name
     $(link-orig)       → Original destination URL (dst)
     $(link-login-only) → Internal RouterOS login POST endpoint
     $(chap-id)         → CHAP session identifier
     $(chap-challenge)  → CHAP challenge bytes
     $(mac)             → Client MAC address
     $(ip)              → Client DHCP IP address
         ↓
5. JavaScript in rlogin.html redirects the browser to the Laravel portal:
   GET /portal/login?site=hotspot1&site_code=MOLO01&mac=...&ip=...&dst=...
      &link_login_only=...&chap_id=...&chap_challenge=...
         ↓
6. PortalController@login resolves the site (by site_code, hotspot_server_name, or id)
   and stores the complete router context in session('hotspot_context'):
     site_id, site_code, tenant_id, mac, ip, dst, link_login_only, chap_id, chap_challenge
         ↓
7. Portal renders dynamic.blade.php — the captive portal UI:
   - Branded per tenant (theme, logo, colors from portal_themes)
   - Lists available plans for that site's tenant from DB1
   - Customer sees two tabs: M-Pesa STK | Voucher
```

---

## 2. Path A: M-Pesa Payment

```text
8. Customer selects a plan (e.g. "24HR Unlimited — KES 50") and enters 07XXXXXXXX.
         ↓
9. Browser sends POST /hotspot/payment/initiate (plan_id, msisdn, site_code).
   Server:
   - Fetches authoritative price from DB1 (never trusted from browser)
   - Creates TransActionKe (status = pending)
   - Creates HotspotAccess (status = pending, linked via transaction_id)
   - Calls DarajaClient → sends STK push to Safaricom
         ↓
10. Safaricom sends STK prompt to customer's phone.
    Portal modal polls GET /hotspot/payment/status every 2 seconds.
         ↓
11. Customer enters M-Pesa PIN on phone.
         ↓
12. Safaricom sends callback to POST /payment/callback/mpesa.
    CallbackController invokes PaymentCallbackProcessor before returning its HTTP 200.
    PaymentCallbackProcessor:
    - Validates CheckoutRequestID, MpesaReceiptNumber (unique), Amount (authoritative)
    - Marks TransActionKe = completed
    - Creates Payment audit record
    - After the database commit, calls AccessActivationService inline
         ↓
13. AccessActivationService sets status: pending → provisioning.
    HotspotRadiusSyncService generates a random 16-character RADIUS password if needed,
    encrypts it in hotspot_accesses.encrypted_radius_password, and writes to radius_db:
    - radcheck: username / Cleartext-Password / := / <password>
    - radreply: Session-Timeout, Mikrotik-Rate-Limit
    - radusergroup: username → plan_N
    - status: provisioning → active
         ↓
14. Polling reports access_ready only when the transaction is completed AND access is active.
    If RADIUS provisioning fails, access remains retryable; scheduled hotspot:reconcile
    (every minute when Laravel's scheduler is running) or the session-guarded manual
    force-activation endpoint can retry it.
    Browser redirects to GET /hotspot/connect after access_ready.
```

The callback's normal activation path does not dispatch the existing
`ActivateHotspotAccess` queue job. A queue worker is not needed for this path.

---

## 3. Path B: Voucher Redemption

```text
8. Customer enters a voucher code (e.g. "VCH-7890-ABCD") on the Voucher tab.
         ↓
9. Browser sends POST /hotspot/voucher/redeem (voucher_code, phone, site_code).
   VoucherRedemptionService:
   - Locks voucher row (lockForUpdate)
   - Requires status = 'available' or 'unused'
   - Does not independently compare the voucher's `expires_at` in the redemption service
   - Marks voucher = 'used'
   - Creates HotspotAccess entitlement
   - Calls AccessActivationService (same RADIUS provisioning as Path A)
         ↓
10. On successful activation, VoucherController stores the access ID in the session.
    Browser receives success and redirects to GET /hotspot/connect.
```

---

## 4. ConnectController — The Final Handoff

```text
15. GET/POST /hotspot/connect
    ConnectController:
    - Validates HotspotAccess is active
    - If the session has a site ID, checks that the access belongs to that site
    - Crypt::decryptString(encrypted_radius_password) → raw password
    - Retrieves link_login_only and CHAP tokens from session context
         ↓
16. Renders connect_handoff.blade.php:
    - If chap_id AND chap_challenge are present (http-chap profile):
        password = hexMD5(chap_id + raw_password + chap_challenge)
    - If absent:
        password = raw_password (PAP-style cleartext)
    - Auto-submits POST to $(link-login-only) (e.g. http://172.19.2.1/login)
         ↓
17. MikroTik receives credentials → sends RADIUS Access-Request to FreeRADIUS.
         ↓
18. FreeRADIUS checks radcheck (Cleartext-Password), radreply, radusergroup.
    Returns Access-Accept with Session-Timeout and Mikrotik-Rate-Limit.
         ↓
19. MikroTik authorizes device and redirects browser to $(link-orig) / dst.
         ↓
20. Customer is on the Internet!
         ↓
21. RouterOS sends Accounting-Start, interim Accounting-Update, and
    Accounting-Stop records to FreeRADIUS → written to radacct.
         ↓
22. RouterOS enforces the live session's Session-Timeout.
    Laravel's scheduled hotspot:reconcile separately expires application access and
    retries RADIUS revocation work.
```

---

## 5. The Two Critical Boundaries

### Boundary 1: What the router owns vs. what Laravel owns

```text
MikroTik Router:
  network interception, DHCP, session variables, login servlet,
  RADIUS client, accounting client, session enforcement

Laravel (AlphaConnect):
  business logic, payment, theme, plans, vouchers, access records,
  FreeRADIUS provisioning, admin UI, tenant management
```

### Boundary 2: DB1 (business) vs. DB2 (AAA)

```text
DB1 (alphaconnect):                     DB2 (radius_db):
  tenants                                 nas
  hotspot_sites                           radcheck
  portal_themes                           radreply
  plans                                   radusergroup
  customers                               radgroupcheck
  trans_actions_ke                        radgroupreply
  payments                                radacct
  hotspot_accesses                        radpostauth
  hotspot_vouchers
  routers
```

The two databases talk only through Laravel (never via joins or shared connections at the database level).

---

## 6. What NOT to Do

- **Do not** trust `plan_id` price from the browser — always load from DB1.
- **Do not** store raw passwords — always encrypt with `Crypt::encryptString`.
- **Do not** trust `site` or `mac` without server-side lookup to prevent spoofing.
- **Do not** build a session expiry polling daemon — router enforces it via `Session-Timeout`.
- **Do not** put payment + session + accounting data all in `trans_actions_ke` — keep concerns separated.
