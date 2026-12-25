# HotSpot Payment Activation and Connection Lifecycle

This document describes the current Laravel implementation of the M-Pesa and voucher
HotSpot flows. It is based on the controllers, services, routes, views, and scheduled
commands in this repository.

## End-to-end flow

```mermaid
sequenceDiagram
    participant Device as Customer browser
    participant Router as MikroTik HotSpot
    participant Portal as Laravel portal
    participant AppDB as Application database
    participant Daraja as Safaricom Daraja
    participant Radius as FreeRADIUS database

    Device->>Router: Request while unauthenticated
    Router-->>Device: Serve rlogin.html / redirect.html
    Device->>Portal: GET /portal/login with site and router context
    Portal->>AppDB: Resolve active site and load portal configuration
    Portal-->>Device: Render captive portal
    Device->>Portal: POST /hotspot/payment/initiate
    Portal->>AppDB: Create pending transaction and access
    Portal->>Daraja: STK Push
    Daraja-->>Device: STK prompt on phone
    Device->>Portal: GET /hotspot/payment/status (poll)
    Daraja->>Portal: POST /payment/callback/mpesa
    Portal->>Daraja: STK Query for successful callback
    Portal->>AppDB: Validate and commit payment
    Portal->>Radius: Inline RADIUS provisioning after commit
    Portal->>AppDB: Mark access active after successful sync
    Portal-->>Device: Poll response access_ready=true
    Device->>Portal: GET /hotspot/connect
    Portal-->>Device: Handoff form with RouterOS login action
    Device->>Router: POST username/password response/dst
    Router->>Radius: RADIUS Access-Request
    Radius-->>Router: Access-Accept or Access-Reject
    Router-->>Device: RouterOS result / destination redirect
```

The callback is processed synchronously before the controller returns its
acknowledgment. RADIUS provisioning runs inline after the payment database transaction
commits. A successful payment does not mean access is ready until RADIUS sync succeeds
and the access row is `active`.

## 1. Captive portal context

The generated RouterOS redirect templates send the browser to `/portal/login` with:

- `site` (`$(hotspot)`) and the configured public `site_code`;
- `mac`, `ip`, and `dst` (`$(link-orig)`);
- `link_login_only` (`$(link-login-only)`);
- `chap_id` and `chap_challenge`.

`PortalController::resolveSite()` resolves an active site by `site_code`,
`hotspot_server_name`, or numeric site ID. If no identifier is supplied, it uses the
first active site. `PortalController::login()` stores the resolved site identifiers
and supplied router context in `session('hotspot_context')`, resolves portal
configuration, and renders `hotspot.portal.dynamic`.

The initial values are URL parameters, not secrets. `site_code` identifies a site; it
does not authorize payment status or connection access by itself. The device/network
context may be visible in browser history and request logs.

Source: [PortalController.php](../../../app/Http/Controllers/Hotspot/PortalController.php),
[rlogin.blade.php](../../../resources/views/hotspot/routeros/rlogin.blade.php).

## 2. M-Pesa purchase and payment callback

### Initiation

`POST /hotspot/payment/initiate` accepts `plan_id`, `msisdn`, optional `site_code`, and
optional TV-related fields. `PaymentController::initiate()`:

1. Resolves an active site and validates the request.
2. Finds an active, portal-visible plan scoped to the site's tenant and validates
   eligible access type and cumulative-plan configuration.
3. Creates/resolves the customer, then creates a pending `TransActionKe` and
   `HotspotAccess` in a database transaction.
4. Calls Daraja for an STK Push using the server-side plan price.
5. Saves the provider request IDs and session authorization at
   `hotspot_auth_purchase_{checkoutId}`.

The browser receives transaction and checkout correlation IDs, but not the RADIUS
password.

### Callback processing

The callback route is `POST /payment/callback/mpesa`, protected by
`VerifyMpesaCallback` for the configured optional source-IP allowlist and shared
callback secret. `CallbackController::darajaCallback()` parses the payload, requires a
`CheckoutRequestID`, invokes `PaymentCallbackProcessor::process()`, and then responds
with a Daraja result. A processing exception is logged and acknowledged with
`ResultCode: 0`; malformed payloads without a checkout ID receive `ResultCode: 1`.

For a successful HotSpot callback, the processor:

1. Queries Daraja STK status outside the database lock. A rejected query fails the
   transaction; an inconclusive query leaves it pending with the callback payload
   saved for a later processing attempt.
2. Locks the matching transaction and only processes it while its state is pending
   or provisioning.
3. Requires a receipt and amount, rejects duplicate receipts, and compares the paid
   amount to the authoritative plan price (or the transaction amount fallback).
4. Sets the transaction completed and creates its completed payment ledger row in
   one application-database transaction. It ensures a linked access row exists.
5. After commit, invokes `AccessActivationService::activate()` inline. RADIUS errors
   are caught; the payment remains completed and the access remains retryable.

Canceled/failed provider results update transaction/access state instead of creating
a completed payment record. The callback path does not dispatch
`ActivateHotspotAccess`.

Source: [web.php](../../../routes/web.php),
[VerifyMpesaCallback.php](../../../app/Http/Middleware/VerifyMpesaCallback.php),
[CallbackController.php](../../../app/Http/Controllers/Payment/CallbackController.php),
[PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php).

## 3. RADIUS activation and recovery

`AccessActivationService::activate()` is idempotent for already-active access and
rejects expired or cancelled access. For normal fixed-duration access, it sets a start
time and derives expiry from plan `duration_hours`, voucher `duration_minutes`, or a
24-hour fallback. Cumulative access follows its own feature-gated snapshot validation
and validity rules.

The service moves access to `provisioning`, calls `HotspotRadiusSyncService`, then
marks it `active` only after successful synchronization. The sync service creates or
reuses an encrypted generated password, writes `Cleartext-Password` and
`Simultaneous-Use` to `radcheck`, applicable session/rate/port attributes to
`radreply`, and the plan group to `radusergroup`. The raw credential is kept in the
application record encrypted; the RADIUS SQL password attribute is cleartext for
FreeRADIUS authentication.

If sync throws, the access remains `provisioning` with error metadata and the error is
re-thrown to the caller. Recovery mechanisms are:

- the public, session-authorized `POST /hotspot/payment/force-activate` endpoint for
  completed payments;
- `hotspot:reconcile`, scheduled every minute, which retries recent pending or
  provisioning accesses only when their transaction is completed;
- the `ActivateHotspotAccess` queue job exists, but is not dispatched by the current
  M-Pesa callback path.

`hotspot:reconcile` also processes expiry and RADIUS revocation. Its optional
missed-callback STK reconciliation currently only prints that the feature is not
implemented; it does not settle transactions that have no callback.

Source: [AccessActivationService.php](../../../app/Services/Hotspot/AccessActivationService.php),
[HotspotRadiusSyncService.php](../../../app/Services/Radius/HotspotRadiusSyncService.php),
[PaymentController.php](../../../app/Http/Controllers/Hotspot/PaymentController.php),
[ReconcileHotspotAccess.php](../../../app/Console/Commands/ReconcileHotspotAccess.php),
[console.php](../../../routes/console.php).

## 4. Voucher redemption

`POST /hotspot/voucher/redeem` validates the voucher code, optional phone and site code.
`VoucherRedemptionService` normalizes the code, locks its row, requires status
`available` or `unused`, checks router/plan compatibility and cumulative-package
availability, marks it used, creates a pending access, and calls the same activation
service inline. The redemption service does **not** directly check the voucher's
`expires_at` before redemption.

On success, `VoucherController` stores the resulting access ID in the Laravel session
and returns the redemption result. The portal redirects to `/hotspot/connect`.

Source: [VoucherController.php](../../../app/Http/Controllers/Hotspot/VoucherController.php),
[VoucherRedemptionService.php](../../../app/Services/Hotspot/VoucherRedemptionService.php).

## 5. Polling, recovery action, and access readiness

`GET /hotspot/payment/status` accepts a checkout ID or transaction ID. It requires the
matching purchase authorization in the current Laravel session. If the transaction is
pending and has a stored callback payload, polling calls the callback processor again.
The response contains transaction status, access status, and `access_ready`; it does
not return a RADIUS credential or access ID. `access_ready` is true only when the
transaction is completed and its linked access is active. In that case the controller
stores `hotspot_access_id` in the session.

The manual force-activation endpoint likewise requires purchase authorization and a
completed transaction. If the access is not already active, it calls activation
synchronously; on success it stores the access ID in session and returns the
connection redirect.

## 6. RouterOS connection handoff

`GET|POST /hotspot/connect` takes its access ID from `hotspot_access_id` in session,
falling back to an `access_id` request input. It requires an active access and username.
If the session has a site ID and the access has a site ID, they must match. It does
not independently compare tenant IDs.

The controller decrypts the saved RADIUS password and renders
`hotspot.portal.connect_handoff`. It validates the supplied RouterOS login-link host
against the site's router management IP and/or the host in `public_portal_url`;
otherwise it falls back to the configured public portal URL or router management IP.
The `dst` value is taken from the saved portal context, defaulting to Google when absent.

The handoff page contains the username and password in hidden form inputs. In the
customer's browser it calculates the RouterOS CHAP response when both CHAP values are
present; otherwise it sends the password in the PAP-style form field. The form
auto-submits to the RouterOS login URL. A device owner can inspect the handoff page;
the credential is not included in the polling JSON response.

Source: [ConnectController.php](../../../app/Http/Controllers/Hotspot/ConnectController.php),
[connect_handoff.blade.php](../../../resources/views/hotspot/portal/connect_handoff.blade.php).

## 7. RouterOS Native API boundary

Payment activation writes customer authentication data through the FreeRADIUS
database connection; it does not create a RouterOS HotSpot user or perform the
customer login through the Native API. RouterOS receives the browser's login POST and
uses its RADIUS configuration to authenticate.

The Native API services have separate operational roles, including reading/removing
active HotSpot sessions and inspecting/configuring HotSpot profiles. See
[HotspotSessionService.php](../../../app/Services/RouterOs/HotspotSessionService.php)
and [HotspotProfileService.php](../../../app/Services/RouterOs/HotspotProfileService.php).
