# What Is Passed in Session and Payment Flow

This document details what data is exchanged across the client browser, Laravel server session, database (DB1), and payment gateway in AlphaConnect.

---

## 1. HotSpot Router Session Context (`session('hotspot_context')`)

When an unauthenticated device connects to the Wi-Fi and triggers captive portal detection, MikroTik RouterOS serves `rlogin.html` (or `redirect.html`), substituting router session variables. The redirect sends these values as query parameters:

```text
GET /portal/login?site=hotspot1&site_code=MOLO01&mac=AA:BB:CC:DD:EE:FF&ip=172.19.2.247&dst=https://google.com&link_login_only=http://172.19.2.1/login&chap_id=\x01&chap_challenge=\x12\x34...
```

`PortalController@login` resolves an active site and stores this router context in Laravel's server-side session:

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
- `site_code` is visible in the URL and portal page; it identifies a site but is not an authorization secret.
- MAC/IP, `dst`, RouterOS login URL, and CHAP values are also in the initial URL. URLs can be retained in browser history and web/proxy logs. Avoid putting credentials or other long-lived secrets in these parameters; treat `dst` as potentially sensitive if it contains its own query data.
- Session data is stored server-side. Whether the session payload is encrypted at rest depends on `SESSION_ENCRYPT`; the source config defaults this setting to false. The session cookie's `Secure` flag also depends on production configuration (`SESSION_SECURE_COOKIE`).
- The RADIUS password is not in the portal URL or session. For the connection handoff, however, it is rendered into a hidden form field in the HTML returned to the customer's browser so the browser can POST to RouterOS. A user controlling that device can inspect it. With HTTP-PAP, the password is sent directly to the router; HTTP-CHAP sends the computed response.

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
- The checkout ID is in the polling query string, but it is not sufficient by itself: the endpoint requires the matching purchase authorization in the browser's Laravel session.
- `access_ready` is true only after the transaction is completed and its associated access is active; a completed payment alone does not mean RADIUS provisioning has finished.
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
1. Browser redirects to `/hotspot/connect`. The normal flow uses the `hotspot_access_id` stored in the Laravel session; the connect controller also accepts an explicit `access_id` input as a fallback.
2. `ConnectController@connect`:
   - Requires active access and, when the session has a site ID, checks that the access belongs to that site.
   - Decrypts one-time password via `Crypt::decryptString($access->encrypted_radius_password)`.
   - Passes credentials, `dst`, and CHAP values to `connect_handoff.blade.php`; the RouterOS login URL is used as the form action.
3. `connect_handoff.blade.php`:
   - If `chap_id` & `chap_challenge` are present (`http-chap`), computes `hexMD5(chap_id + password + chap_challenge)`.
   - If absent (`http-pap`), sends plain password.
   - Auto-submits POST to `$(link-login-only)` (`http://172.19.2.1/login`).
4. MikroTik verifies credentials against FreeRADIUS (`radcheck` / `radreply`) and grants internet access.

### Activation timing and retry

For M-Pesa, after validating the callback and committing the payment, the callback
processor calls `AccessActivationService` inline to provision RADIUS. The current
callback path does not dispatch the `ActivateHotspotAccess` queue job. If provisioning
fails, the access remains retryable; `hotspot:reconcile` retries it every minute when
Laravel's scheduler is running. A session-authorized manual force-activation endpoint
also retries synchronously. Voucher redemption activates synchronously during its
request and stores the access ID in the session on success.

---

## Summary Data Flow

```text
Browser Form         → plan_id + msisdn + site_code
Server Session       → Router context, purchase authorization, and active access ID
DB1 (plans)          → Authoritative pricing, duration, rate limits
Daraja API           → Receives server-validated amount & phone
FreeRADIUS (radcheck)→ Receives Cleartext-Password for AAA authentication
RouterOS             → Receives login POST from client and grants access
```
