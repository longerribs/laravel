# Captive Portal Request and Data Flow

This page describes the implemented Laravel/MikroTik/FreeRADIUS flow. Route names,
request fields, and processing behavior below reflect the current source.

## Components and ownership

| Component | Current responsibility |
|---|---|
| MikroTik HotSpot | Intercepts unauthenticated traffic, serves RouterOS servlet files, accepts the browser login POST, and uses the configured RADIUS server. |
| Laravel application | Resolves portal site, renders the portal, creates payment/access records, handles voucher redemption, settles callbacks, provisions RADIUS, and renders the connection handoff. |
| Application database | Stores tenants, hotspot sites, plans, customers, M-Pesa transactions, payment ledger entries, vouchers, and access entitlements. |
| FreeRADIUS database | Receives per-user authentication and reply attributes from Laravel's `radius` database connection. |
| Safaricom Daraja | Receives STK Push requests and sends payment callbacks. |

The implementation uses the Laravel models and migrations in this repository; it does
not use the standalone PDO schema or PHP endpoints shown in old portal examples.

## 1. Router redirect and portal session

The generated `rlogin.html` and `redirect.html` templates build a `/portal/login` URL
with `URLSearchParams`, carrying:

| URL parameter | RouterOS value | Laravel session value |
|---|---|---|
| `site` | `$(hotspot)` | Used to resolve the site's HotSpot server name |
| `site_code` | configured site code | `site_code` |
| `mac` | `$(mac)` | `mac` |
| `ip` | `$(ip)` | `ip` (request IP is the fallback) |
| `dst` | `$(link-orig)` | `dst` |
| `link_login_only` | `$(link-login-only)` | `link_login_only` |
| `chap_id` | `$(chap-id)` | `chap_id` |
| `chap_challenge` | `$(chap-challenge)` | `chap_challenge` |

`GET /portal/login` resolves an **active** `HotspotSite`, trying `site_code`, RouterOS
HotSpot server name, and numeric site ID. If no site identifier is supplied, the
controller uses the first active site. It stores `site_id`, `site_code`, `tenant_id`,
and the supplied router context in `session('hotspot_context')`, resolves the portal
configuration, and renders `hotspot.portal.dynamic`.

The site code is a public lookup identifier, not an authorization credential. These
query parameters are visible in the URL and may be retained by browser or server
logging; they should not be used to carry long-lived secrets.

Implementation: [PortalController.php](../../../app/Http/Controllers/Hotspot/PortalController.php),
[rlogin.blade.php](../../../resources/views/hotspot/routeros/rlogin.blade.php),
[redirect.blade.php](../../../resources/views/hotspot/routeros/redirect.blade.php).

## 2. M-Pesa purchase

The portal sends `POST /hotspot/payment/initiate` with a plan ID, phone number, and
site code. The controller resolves an active site, validates the selected plan against
that site's tenant and portal availability, obtains the price from the database, and
creates a pending transaction and access record. It then asks Daraja to send an STK
Push.

On successful initiation, the checkout ID is returned to the browser and the server
stores a session authorization entry named `hotspot_auth_purchase_{checkoutId}`. The
browser polls:

```text
GET /hotspot/payment/status?checkout_id={checkoutId}
```

The checkout ID is not sufficient on its own: status polling requires the corresponding
authorization in the Laravel session. The response includes `status`,
`access_status`, and `access_ready`; it does not include credentials or an access ID.

Implementation: [PaymentController.php](../../../app/Http/Controllers/Hotspot/PaymentController.php),
[dynamic.blade.php](../../../resources/views/hotspot/portal/dynamic.blade.php).

## 3. Daraja callback and activation

The callback route is `POST /payment/callback/mpesa`. The route attaches
`VerifyMpesaCallback`, which applies the configured source-IP allowlist and shared
secret checks when configured. The callback controller requires a checkout ID and
calls the callback processor before returning an acknowledgment.

For a successful HotSpot callback, the processor queries Daraja STK status, locks and
validates the matching transaction, checks receipt uniqueness and exact amount
against the authoritative plan price, then commits the completed transaction and
payment ledger record. After that database transaction commits, it calls
`AccessActivationService` inline; the normal callback path does not dispatch the
`ActivateHotspotAccess` job.

`AccessActivationService` sets the access to `provisioning`, synchronizes its
authorization through `HotspotRadiusSyncService`, and marks it `active` after a
successful sync. If provisioning fails, the payment stays completed and the access
remains retryable. The portal considers access ready only when both the transaction is
completed and the access is active.

Implementation: [web.php](../../../routes/web.php),
[VerifyMpesaCallback.php](../../../app/Http/Middleware/VerifyMpesaCallback.php),
[CallbackController.php](../../../app/Http/Controllers/Payment/CallbackController.php),
[PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php),
[AccessActivationService.php](../../../app/Services/Hotspot/AccessActivationService.php).

## 4. Voucher redemption

The portal sends `POST /hotspot/voucher/redeem` with `voucher_code` and optional
`phone` and `site_code`. The service locks the matching voucher, requires its status to
be `available` or `unused`, checks router/plan compatibility and cumulative-plan
configuration, marks it used, creates a pending access, and activates through the same
RADIUS service inline.

The redemption service does **not** independently compare voucher `expires_at` before
redemption. On successful redemption, the controller stores the access ID in
`hotspot_access_id` in the session and returns the redemption result.

Implementation: [VoucherController.php](../../../app/Http/Controllers/Hotspot/VoucherController.php),
[VoucherRedemptionService.php](../../../app/Services/Hotspot/VoucherRedemptionService.php).

## 5. RADIUS attributes

`HotspotRadiusSyncService` creates or reuses a generated RADIUS password and stores
the application-side value encrypted on `HotspotAccess`. It writes:

- `radcheck`: `Cleartext-Password` and `Simultaneous-Use`;
- `radreply`: applicable `Session-Timeout`, `Mikrotik-Rate-Limit`, and `Port-Limit`;
- `radusergroup`: the user-to-plan group mapping.

The RADIUS table uses a cleartext password attribute because FreeRADIUS needs the
credential to validate PAP/CHAP authentication. The encrypted application copy is
decrypted for the browser-to-router handoff only after access is active.

Implementation: [HotspotRadiusSyncService.php](../../../app/Services/Radius/HotspotRadiusSyncService.php).

## 6. Recovery, scheduler, and missed callbacks

`POST /hotspot/payment/force-activate` is a session-authorized retry for a transaction
confirmed as completed. `hotspot:reconcile` is scheduled every minute and retries
recent pending/provisioning access whose related transaction is completed; it also
handles access expiry and RADIUS revocation work. The scheduler must be running for
this automated fallback.

The command's optional STK reconciliation branch currently reports that missed-callback
STK Query processing is not implemented. It therefore does not recover a payment whose
callback was entirely missed.

Implementation: [PaymentController.php](../../../app/Http/Controllers/Hotspot/PaymentController.php),
[ReconcileHotspotAccess.php](../../../app/Console/Commands/ReconcileHotspotAccess.php),
[console.php](../../../routes/console.php).

## 7. Browser-to-RouterOS login

After readiness, payment polling stores `hotspot_access_id` in the session and the
browser opens `/hotspot/connect`. Voucher redemption and successful manual activation
store the same session value. `ConnectController` also accepts `access_id` as a request
input fallback.

The controller requires active access, checks site ID equality when both the session
and access have a site ID, decrypts the saved RADIUS password, and renders the
auto-submit handoff page. It validates the supplied RouterOS login-link host against
the router management IP and/or configured public portal host, with a configured
fallback when the supplied host is not allowed.

The page posts username, password response, `dst`, and popup flag to the RouterOS
login servlet. When both CHAP values are present it calculates the RouterOS HTTP-CHAP
MD5 response in the browser; otherwise the form uses the password directly. The
credential is therefore present in the handoff HTML on the client device; it is not
returned by payment polling.

Implementation: [ConnectController.php](../../../app/Http/Controllers/Hotspot/ConnectController.php),
[connect_handoff.blade.php](../../../resources/views/hotspot/portal/connect_handoff.blade.php).

## Request and state summary

```text
RouterOS browser redirect
  -> GET /portal/login
  -> session('hotspot_context')

M-Pesa
  -> POST /hotspot/payment/initiate
  -> pending transaction/access + session purchase authorization
  -> Daraja callback: validate and commit payment
  -> inline RADIUS activation
  -> session-authorized payment status poll
  -> session access ID + /hotspot/connect

Voucher
  -> POST /hotspot/voucher/redeem
  -> inline RADIUS activation
  -> session access ID + /hotspot/connect

Connection
  -> browser posts login form to RouterOS
  -> RouterOS authenticates through FreeRADIUS
```
