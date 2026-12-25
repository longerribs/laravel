# HotSpot Payment Activation and RouterOS Connection Architecture

This document records the current M-Pesa HotSpot payment, RADIUS activation, and
RouterOS browser handoff as implemented in this repository.

## Summary

For M-Pesa, the browser initiates an STK Push, and Daraja calls
`POST /payment/callback/mpesa`. The callback controller invokes the payment processor
before acknowledging the callback. The processor validates and commits payment state;
after the application database transaction commits, it calls
`AccessActivationService` synchronously. Successful FreeRADIUS synchronization moves
the access from `provisioning` to `active`. The browser polls for readiness and then
posts the connection handoff form to the MikroTik login servlet.

The current callback path does not dispatch the existing `ActivateHotspotAccess` queue
job. `hotspot:reconcile`, scheduled every minute, retries pending/provisioning access
associated with an already-completed transaction. A session-authorized manual
force-activation endpoint is also available.

```text
RouterOS redirect -> GET /portal/login -> Laravel session context
  -> POST /hotspot/payment/initiate -> Daraja STK Push
  -> POST /payment/callback/mpesa -> validate/commit payment
  -> inline AccessActivationService -> FreeRADIUS SQL sync
  -> GET /hotspot/payment/status -> access_ready
  -> GET /hotspot/connect -> browser POST to RouterOS /login
  -> RouterOS RADIUS authentication
```

## Routes

| Route | Implementation | Purpose |
|---|---|---|
| `GET /portal/login` | `PortalController::login` | Resolve active site, save RouterOS context in session, render portal |
| `POST /hotspot/payment/initiate` | `PaymentController::initiate` | Create pending purchase/access and request Daraja STK Push |
| `GET /hotspot/payment/status` | `PaymentController::checkStatus` | Session-authorized transaction and access readiness polling |
| `POST /hotspot/payment/force-activate` | `PaymentController::forceActivate` | Session-authorized retry after payment completion |
| `POST /hotspot/voucher/redeem` | `VoucherController::redeem` | Redeem voucher and activate access inline |
| `GET|POST /hotspot/connect` | `ConnectController::connect` | Render RouterOS login handoff for active access |
| `POST /payment/callback/mpesa` | `CallbackController::darajaCallback` | Process Daraja callback; protected by `VerifyMpesaCallback` |

Routes are declared in [web.php](../../../routes/web.php).

## Site resolution and session context

RouterOS `rlogin.html` and `redirect.html` redirect to `/portal/login`, sending
`site=$(hotspot)`, `site_code`, `mac`, `ip`, `dst=$(link-orig)`,
`link_login_only=$(link-login-only)`, `chap_id`, and `chap_challenge`.

`PortalController::resolveSite()` resolves an active `HotspotSite` using `site_code`,
HotSpot server name, or numeric site ID; absent an identifier, it falls back to the
first active site. `login()` stores `site_id`, `site_code`, `tenant_id`, and received
router context in `session('hotspot_context')`.

`site_code` is a public lookup identifier, not an authorization secret. Router context
is included in the initial URL and should not be treated as confidential credentials.

Sources: [PortalController.php](../../../app/Http/Controllers/Hotspot/PortalController.php),
[rlogin.blade.php](../../../resources/views/hotspot/routeros/rlogin.blade.php).

## Payment initiation

`PaymentController::initiate()`:

1. Resolves an active site from submitted site code or portal session context.
2. Validates plan ID, phone number, and optional TV-device inputs.
3. Ensures the plan is active, visible on the portal, tenant-scoped to the site, and
   supports an allowed access type.
4. Uses the plan's database price; the browser does not set the payment amount.
5. Creates a customer if needed and creates pending transaction/access rows inside an
   application-database transaction.
6. Calls `DarajaClient::initiateStkPush()` and saves Daraja's checkout and merchant
   request IDs.
7. Stores a `hotspot_auth_purchase_{checkoutId}` authorization record in the session.

Sources: [PaymentController.php](../../../app/Http/Controllers/Hotspot/PaymentController.php),
[DarajaClient.php](../../../app/Services/Payments/DarajaClient.php).

## Callback processing and payment settlement

`VerifyMpesaCallback` checks the configured source-IP allowlist and callback URL secret
when configured. The callback controller requires a payload containing
`CheckoutRequestID`, invokes `PaymentCallbackProcessor::process()`, and then responds
with a Daraja acknowledgment. Invalid structure without a checkout ID receives
`ResultCode: 1`; processing exceptions are logged and receive `ResultCode: 0`.

For a successful HotSpot callback, `PaymentCallbackProcessor`:

1. Performs an authoritative Daraja STK query outside application-database locks.
   A rejected query fails settlement. An inconclusive query stores the payload and
   leaves the transaction pending.
2. Locks the matching transaction and only processes it while pending or provisioning.
3. Requires a receipt and amount, rejects duplicate receipts, and compares the paid
   amount with the authoritative plan price (falling back to the transaction amount
   when no active tenant-scoped plan is found).
4. Marks the transaction completed and creates the completed `Payment` record within
   a database transaction. It ensures a linked HotSpot access exists.
5. After commit, runs RADIUS activation inline. Provisioning exceptions are logged;
   payment remains completed and access remains retryable.

User cancellation/timeout codes are recorded as cancelled; other provider failures
and validation errors are recorded as failed. Failed/cancelled payments do not proceed
to RADIUS activation.

Sources: [VerifyMpesaCallback.php](../../../app/Http/Middleware/VerifyMpesaCallback.php),
[CallbackController.php](../../../app/Http/Controllers/Payment/CallbackController.php),
[PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php).

## RADIUS provisioning

`AccessActivationService::activate()` refreshes the access, returns idempotently if it
is already active, and rejects expired or cancelled access. It calculates the start
and expiry values for fixed or cumulative access, saves `provisioning`, synchronizes
with FreeRADIUS, and saves `active` after the sync succeeds.

`HotspotRadiusSyncService` creates a stable username when one is missing and generates
a random 16-character password if the access has no decryptable stored credential. It
encrypts the application-side password and writes:

| FreeRADIUS table | Attributes written |
|---|---|
| `radcheck` | `Cleartext-Password`, `Simultaneous-Use` |
| `radreply` | Applicable `Session-Timeout`, `Mikrotik-Rate-Limit`, and `Port-Limit` |
| `radusergroup` | User-to-`plan_{id}` group mapping |

On sync exception, access remains `provisioning`, error details are placed in access
metadata, and the exception is rethrown. The M-Pesa processor catches it after commit.

Sources: [AccessActivationService.php](../../../app/Services/Hotspot/AccessActivationService.php),
[HotspotRadiusSyncService.php](../../../app/Services/Radius/HotspotRadiusSyncService.php).

## Retry and scheduled reconciliation

`hotspot:reconcile` is scheduled with `everyMinute()` in
[console.php](../../../routes/console.php). It retries access in `pending` or
`provisioning` state when the related transaction is completed and the access was
created within the previous 24 hours. It also runs access-expiry and RADIUS-revocation
work.

When enabled, the command's STK reconciliation section currently only reports that
missed-callback STK Query reconciliation is not implemented. It does not settle a
transaction for which no callback payload was received. The Laravel scheduler must be
running for scheduled activation retries to execute.

`POST /hotspot/payment/force-activate` is a synchronous recovery action guarded by
purchase authorization in the session and a completed transaction. It activates the
associated access and stores its ID in session. The `ActivateHotspotAccess` job class
is present with retries, but the current M-Pesa callback does not dispatch it; a queue
worker is not a prerequisite for the normal callback path.

Source: [ReconcileHotspotAccess.php](../../../app/Console/Commands/ReconcileHotspotAccess.php),
[PaymentController.php](../../../app/Http/Controllers/Hotspot/PaymentController.php),
[ActivateHotspotAccess.php](../../../app/Jobs/ActivateHotspotAccess.php).

## Status polling

The status endpoint accepts `checkout_id`/`checkout_request_id` or `transaction_id`
and requires a matching `hotspot_auth_purchase_*` entry in the current Laravel
session. If an authorized transaction is pending and contains a saved callback
payload, the endpoint invokes the callback processor again.

The JSON response exposes transaction status, access status, and `access_ready`.
It does not return the RADIUS password or access ID. `access_ready` is true only when
the transaction is completed and its linked access is active; then the access ID is
stored in `hotspot_access_id` in session.

## Voucher redemption

Voucher redemption also activates synchronously. `VoucherRedemptionService` locks the
voucher, requires status `available` or `unused`, checks router/plan compatibility
and cumulative feature state, marks it used, creates an access record, and invokes
`AccessActivationService`. The service does not independently compare voucher
`expires_at` before redemption. On success, `VoucherController` stores the access ID
in the session.

Sources: [VoucherController.php](../../../app/Http/Controllers/Hotspot/VoucherController.php),
[VoucherRedemptionService.php](../../../app/Services/Hotspot/VoucherRedemptionService.php).

## RouterOS login handoff

`ConnectController` gets the access ID from session, falling back to an
`access_id` request input. It requires the access to be active and have a username.
When both the session site ID and access site ID are present, it checks that they
match; the controller does not separately assert tenant ID equality.

The controller decrypts the saved RADIUS password, validates the host in the
RouterOS-provided login link against the site's router management IP and/or configured
public portal host, and falls back to the configured public URL or router management
IP. It passes the login action, username, password, `dst`, and CHAP values to
`connect_handoff.blade.php`.

The handoff form contains credentials in hidden inputs and auto-submits from the
customer's browser to RouterOS. If both CHAP values exist, browser JavaScript
computes `hexMD5(chap_id + password + chap_challenge)`; otherwise it posts the
password directly. The browser-to-router POST is the customer login mechanism;
payment activation does not log the customer in via Native API.

Sources: [ConnectController.php](../../../app/Http/Controllers/Hotspot/ConnectController.php),
[connect_handoff.blade.php](../../../resources/views/hotspot/portal/connect_handoff.blade.php).

## RouterOS Native API boundary

Payment activation writes customer authentication information through the FreeRADIUS
database connection. RouterOS Native API services are used for separate router
operations such as reading/removing active sessions and inspecting or configuring
HotSpot profiles; they are not used to create the customer's live HotSpot session.

Sources: [HotspotSessionService.php](../../../app/Services/RouterOs/HotspotSessionService.php),
[HotspotProfileService.php](../../../app/Services/RouterOs/HotspotProfileService.php).
