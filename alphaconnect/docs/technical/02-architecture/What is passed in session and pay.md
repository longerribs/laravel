# What Is Passed in Session and Payment Flow

This document details what data is exchanged across the client browser, Laravel server session, database (DB1), and payment gateway in AlphaConnect.

---

## 1. HotSpot Router Session Context (`session('hotspot_context')`)

When an unauthenticated device connects to the Wi-Fi and triggers captive portal detection, MikroTik RouterOS serves `rlogin.html` (or `redirect.html`), substituting router session variables:

```text
GET /portal/login?site=hotspot1&site_code=MOLO01&mac=AA:BB:CC:DD:EE:FF&ip=172.19.2.247&dst=https://google.com&link_login_only=http://172.19.2.1/login&chap_id=\x01&chap_challenge=\x12\x34...
```

`PortalController@login` validates the site against DB1 and stores this router context in Laravel's encrypted server-side session:

```php
// Stored in session('hotspot_context')
[
    'site_id'         => $site->id,
    'site_code'       => $site->site_code,
    'tenant_id'       => $site->tenant_id,
    'mac'             => $request->query('mac'),
    'ip'              => $request->query('ip'),
    'dst'             => $request->query('dst'),
    'link_login_only' => $request->query('link_login_only'),
    'chap_id'         => $request->query('chap_id'),
    'chap_challenge'  => $request->query('chap_challenge'),
]
```

### Security Boundary:
- The session carries **network context** (where the request came from, device MAC/IP, and where to return).
- The session **never** stores package prices, transaction secrets, or raw passwords.

---

## 2. Payment Initiation (`POST /hotspot/payment/initiate`)

The browser only submits the chosen package ID and the customer's phone number:

```json
POST /hotspot/payment/initiate
Content-Type: application/json
X-CSRF-TOKEN: <token>

{
    "plan_id": 3,
    "msisdn": "0712345678",
    "site_code": "MOLO01"
}
```

### Server-Side Processing in `PaymentController@initiate`:
1. **Context Extraction**: Pulls `tenant_id`, `site_id`, `router_id` from the resolved `$site` and `session('hotspot_context')`.
2. **Authoritative Price Lookup**: Queries DB1 (`plans` table) for `plan_id = 3` scoped to `$site->tenant_id`:
   ```text
   plans table:
   id = 3
   price = 50.00 KES (authoritative — never trusted from client)
   duration_hours = 24
   mikrotik_rate_limit = "10M/10M"
   ```
3. **Database Records Created**:
   - `TransActionKe`: `status = 'pending'`, `trans_amount = 50.00`, `trans_id = 'TX-' + UUID`.
   - `HotspotAccess`: `status = 'pending'`, `plan_id = 3`, `transaction_id = $transaction->id`.
4. **Safaricom Daraja STK Push**:
   - `DarajaClient@initiateStkPush` sends STK push prompt with authoritative amount (50 KES) to phone `254712345678`.
   - On success, saves `checkout_request_id` and `merchant_request_id` on `trans_actions_ke`.
   - Stores `hotspot_auth_purchase_{checkoutId}` in session for polling authorization.
5. **Response to Client**:
   ```json
   {
       "success": true,
       "message": "Please check your phone and enter your M-Pesa PIN.",
       "transaction_id": 142,
       "checkout_request_id": "ws_CO_03092026193000_12345",
       "status": "pending"
   }
   ```

---

## 3. Payment Polling (`GET /hotspot/payment/status`)

The modal in `dynamic.blade.php` polls the transaction status:

```text
GET /hotspot/payment/status?checkout_id=ws_CO_03092026193000_12345
```

- **Session Authorization**: Verified against `session("hotspot_auth_purchase_{checkoutId}")`.
- **Response**:
  ```json
  {
      "success": true,
      "status": "completed",
      "access_ready": true
  }
  ```
- **Security**: Never exposes RADIUS passwords or sensitive ledger data to arbitrary callers.

---

## 4. Connection Handoff (`/hotspot/connect` & RouterOS Login)

Once payment or voucher is confirmed:
1. Browser redirects to `/hotspot/connect`.
2. `ConnectController@connect`:
   - Validates `HotspotAccess` is active and matches session site/tenant.
   - Decrypts one-time password via `Crypt::decryptString($access->encrypted_radius_password)`.
   - Passes credentials, `dst`, `link_login_only`, `chap_id`, and `chap_challenge` to `connect_handoff.blade.php`.
3. `connect_handoff.blade.php`:
   - If `chap_id` & `chap_challenge` are present (`http-chap`), computes `hexMD5(chap_id + password + chap_challenge)`.
   - If absent (`http-pap`), sends plain password.
   - Auto-submits POST to `$(link-login-only)` (`http://172.19.2.1/login`).
4. MikroTik verifies credentials against FreeRADIUS (`radcheck` / `radreply`) and grants internet access.

---

## Summary Data Flow

```text
Browser Form         → plan_id + msisdn only
Server Session       → Router context (site, MAC, IP, DST, login servlet, CHAP tokens)
DB1 (plans)          → Authoritative pricing, duration, rate limits
Daraja API           → Receives server-validated amount & phone
FreeRADIUS (radcheck)→ Receives Cleartext-Password for AAA authentication
RouterOS             → Receives login POST from client and grants access
```
