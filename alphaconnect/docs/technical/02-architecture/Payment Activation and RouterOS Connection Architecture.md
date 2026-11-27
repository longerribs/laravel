# Payment Activation and RouterOS Connection Architecture

## Summary

After a successful M-Pesa payment, AlphaConnect activates hotspot access asynchronously through the Laravel database queue. The activation job synchronizes the customer authorization into FreeRADIUS SQL tables. The EvilFreelancer RouterOS Native API is not used to log the customer in after payment. The browser is redirected to the MikroTik HotSpot login servlet, and MikroTik authenticates the generated credentials through RADIUS.

The overall sequence is:

```text
MikroTik redirect
  -> captive portal
  -> PaymentController::initiate()
  -> Daraja STK Push
  -> Safaricom callback
  -> PaymentCallbackProcessor
  -> ActivateHotspotAccess queued
  -> queue worker
  -> AccessActivationService
  -> HotspotRadiusSyncService
  -> hotspot access active
  -> frontend polling detects access_ready
  -> ConnectController
  -> browser POST to MikroTik /login
  -> MikroTik authenticates through FreeRADIUS
  -> customer reaches original destination
```

## State and Trigger Diagram

```mermaid
flowchart TD
    A[Customer selects package and phone] -->|POST hotspot.payment.initiate| B[PaymentController::initiate]
    B -->|Creates transaction| T[(trans_actions_ke: pending)]
    B -->|Creates entitlement| H[(hotspot_accesses: pending)]
    B -->|DarajaClient STK request| D[Safaricom Daraja]
    D -->|POST payment/callback/mpesa| C[CallbackController::darajaCallback]
    C --> P[PaymentCallbackProcessor::process]
    P -->|Valid receipt + exact amount| T2[(trans_actions_ke: completed)]
    P -->|Creates one ledger row| PAY[(payments: completed)]
    P -->|Dispatch after DB commit| J[(jobs: ActivateHotspotAccess)]
    J -->|queue:work claims job| Q[ActivateHotspotAccess::handle]
    Q -->|Calls activation service| H2[(hotspot_accesses: provisioning)]
    H2 --> R[HotspotRadiusSyncService::sync]
    R --> RC[(radius.radcheck)]
    R --> RR[(radius.radreply)]
    R --> RG[(radius.radusergroup)]
    R -->|Success| H3[(hotspot_accesses: active)]
    R -->|Exception / retry| H2
    H3 -->|Polling returns access_ready| S[PaymentController::checkStatus]
    S --> K[ConnectController::connect]
    K -->|Browser POST /login| M[MikroTik HotSpot]
    M -->|RADIUS authentication| RC
    M -->|Redirect to dst| DEST[Original destination]

    D -->|Provider failure/cancel| F[(transaction: failed/cancelled)]
    F --> HF[(hotspot_accesses: failed)]
    P -->|Missing receipt, duplicate receipt, amount mismatch| VF[(transaction: failed)]
    VF --> VFH[(hotspot_accesses: failed)]
```

### Diagram legend

- **Solid arrows** are application triggers or HTTP requests.
- **Database cylinders** are persisted state or queue records.
- `jobs` is populated by the callback and consumed by a Laravel queue worker.
- FreeRADIUS rows are written by `HotspotRadiusSyncService`, not by the RouterOS API client.
- The final MikroTik login is a browser handoff to RouterOS, followed by RADIUS authentication.

## Main Code Locations

## Code Citations and Responsibilities

The following links are the primary source files for the behavior described in this document:

| Concern | Code reference | Key symbol or responsibility |
|---|---|---|
| Portal site/session context | [PortalController.php](../../../app/Http/Controllers/Hotspot/PortalController.php) | `resolveSite()`, `login()`; normalizes `mac`, `ip`, `dst`, `link_login_only`, `chap_id`, and `chap_challenge` |
| STK initiation and pending rows | [PaymentController.php](../../../app/Http/Controllers/Hotspot/PaymentController.php) | `initiate()`; creates `trans_actions_ke` and `hotspot_accesses` pending records |
| Status polling | [PaymentController.php](../../../app/Http/Controllers/Hotspot/PaymentController.php) | `checkStatus()`; session authorization and `access_ready` response |
| Daraja client | [DarajaClient.php](../../../app/Services/Payments/DarajaClient.php) | OAuth, STK Push, production Buy Goods payload, and STK query |
| Callback HTTP boundary | [CallbackController.php](../../../app/Http/Controllers/Payment/CallbackController.php) | `darajaCallback()`; structural validation and fast acknowledgment |
| Callback settlement | [PaymentCallbackProcessor.php](../../../app/Services/Payments/PaymentCallbackProcessor.php) | receipt/amount validation, payment creation, idempotency, job dispatch |
| Activation queue job | [ActivateHotspotAccess.php](../../../app/Jobs/ActivateHotspotAccess.php) | retry policy, terminal-state checks, activation invocation |
| Activation state machine | [AccessActivationService.php](../../../app/Services/Hotspot/AccessActivationService.php) | `pending -> provisioning -> active`; retryable RADIUS failure behavior |
| FreeRADIUS synchronization | [HotspotRadiusSyncService.php](../../../app/Services/Radius/HotspotRadiusSyncService.php) | writes `radcheck`, `radreply`, and `radusergroup` |
| RouterOS API factory | [RouterOsClientFactory.php](../../../app/Services/RouterOs/RouterOsClientFactory.php) | constructs EvilFreelancer `RouterOS\\Client` from the Router record |
| RouterOS active sessions | [HotspotSessionService.php](../../../app/Services/RouterOs/HotspotSessionService.php) | `/ip/hotspot/active/print` and `/remove` |
| RouterOS HotSpot profile | [HotspotProfileService.php](../../../app/Services/RouterOs/HotspotProfileService.php) | `/ip/hotspot/print` and profile HTML directory override |
| Static RouterOS files | [HotspotBundleGenerator.php](../../../app/Services/RouterOs/HotspotBundleGenerator.php) | generates `public/hotspot/{site_code}` servlet bundle |
| Customer connection handoff | [ConnectController.php](../../../app/Http/Controllers/Hotspot/ConnectController.php) | verifies active access and renders RouterOS login handoff |
| RouterOS login form | [connect_handoff.blade.php](../../../resources/views/hotspot/portal/connect_handoff.blade.php) | auto-submits credentials and handles HTTP-CHAP |
| Real customer frontend | [RealPaymentTest.vue](../../../resources/js/Pages/Hotspot/RealPaymentTest.vue) | live STK initiation, polling, queue/provisioning status, handoff |
| Mock customer frontend | [PaymentSimulation.vue](../../../resources/js/Pages/Hotspot/PaymentSimulation.vue) | side-effect-free lifecycle simulation |
| Mock lifecycle backend | [PaymentSimulationService.php](../../../app/Services/Hotspot/PaymentSimulationService.php) | deterministic callback, queue, provisioning, and handoff states |

The route declarations are in [web.php](../../../routes/web.php), including `hotspot.payment.initiate`, `hotspot.payment.status`, `payment.callback.mpesa`, and `hotspot.connect`.

### Payment initiation

- `app/Http/Controllers/Hotspot/PaymentController.php`
- Route: `POST /hotspot/payment/initiate`
- Route name: `hotspot.payment.initiate`

`PaymentController::initiate()`:

1. Resolves an active `HotspotSite` from `site_code` or session context.
2. Validates `plan_id` and `msisdn`.
3. Normalizes the phone number to `2547XXXXXXXX` or `2541XXXXXXXX`.
4. Verifies that the plan belongs to the site tenant, is active, and is hotspot-visible or hotspot-capable.
5. Creates a pending `trans_actions_ke` row.
6. Creates a pending `hotspot_accesses` row.
7. Calls `DarajaClient` outside the database transaction.
8. Stores `CheckoutRequestID` and `MerchantRequestID`.
9. Stores session authorization for secure status polling.

### Safaricom callback

- `app/Http/Controllers/Payment/CallbackController.php`
- `app/Services/Payments/PaymentCallbackProcessor.php`
- Route: `POST /payment/callback/mpesa`
- Route name: `payment.callback.mpesa`

The callback controller acknowledges structurally valid callbacks. `PaymentCallbackProcessor` then:

1. Finds and locks the transaction by `CheckoutRequestID`.
2. Stores the provider result and callback payload.
3. Rejects missing receipts, duplicate receipts, missing amounts, and amount mismatches.
4. Reloads the authoritative plan price.
5. Marks the transaction `completed` only after the callback amount matches the plan price.
6. Creates one completed `payments` row.
7. Leaves `hotspot_accesses.status` as `pending`.
8. Dispatches `ActivateHotspotAccess` after the database transaction commits.

Failed or cancelled provider results mark the transaction and access as failed/cancelled and do not create a payment row or activation job.

## Queue Job and Cron Relationship

The job is:

- `app/Jobs/ActivateHotspotAccess.php`

The application uses the database queue, configured by:

```env
QUEUE_CONNECTION=database
```

The callback dispatches the job. Dispatching only inserts a serialized job into the `jobs` table. A queue worker must then process it:

```powershell
php artisan queue:work --tries=3
```

For a one-time test or diagnostic run:

```powershell
php artisan queue:work --once --stop-when-empty
```

A cron task is not inherently required. Cron is only one possible way to invoke a worker periodically. On Windows, a persistent `queue:work` process, Supervisor-like process manager, scheduled task, or another worker strategy is required. If no worker is running, the customer can pay successfully while `hotspot_accesses` remains `pending` and the frontend continues to wait.

### Job purpose

`ActivateHotspotAccess`:

1. Loads the `HotspotAccess` record with its plan/voucher.
2. Skips records already `active`.
3. Skips terminal states such as `failed` or `cancelled`.
4. Calls `AccessActivationService::activate()`.
5. Retries up to three times with backoff `[30, 60, 120]` when activation throws.
6. Marks access `failed` after all attempts are exhausted.

## Database State Transitions

### `trans_actions_ke`

```text
pending
  -> completed       successful callback with valid receipt and amount
  -> cancelled       provider cancellation/timeout codes
  -> failed          provider failure or validation failure
```

Important fields include:

- `plan_id`
- `site_id`
- `tenant_id`
- `trans_amount`
- `msisdn`
- `checkout_request_id`
- `merchant_request_id`
- `provider_result_code`
- `provider_result_desc`
- `mpesa_receipt_number`
- `callback_payload`

### `payments`

A single completed row is created only after a successful callback passes receipt and amount validation.

```text
no row
  -> one completed payment row
```

Replay protection prevents a second payment row for the same completed transaction or M-Pesa receipt.

### `hotspot_accesses`

```text
pending
  -> provisioning       queue job starts AccessActivationService
  -> active             FreeRADIUS synchronization succeeds
  -> failed             provider failure, validation failure, or exhausted activation retries
```

`provisioning` is deliberately retained when a RADIUS synchronization attempt throws so the queue job can retry.

### `jobs`

```text
callback accepted
  -> one ActivateHotspotAccess row inserted
  -> worker claims and removes/processes the row
  -> zero pending jobs after success
```

Failed jobs are stored in `failed_jobs` after retry exhaustion.

## AccessActivationService and FreeRADIUS

- `app/Services/Hotspot/AccessActivationService.php`
- `app/Services/Radius/HotspotRadiusSyncService.php`

`AccessActivationService` calculates `starts_at` and `expires_at`, changes access to `provisioning`, then calls `HotspotRadiusSyncService`.

`HotspotRadiusSyncService`:

1. Generates a stable username such as `hs_{tenant_id}_{access_id}`.
2. Generates and encrypts a password once.
3. Writes `radcheck` with `Cleartext-Password`.
4. Writes per-user `radreply` attributes such as `Session-Timeout` and `Mikrotik-Rate-Limit`.
5. Writes `radusergroup` with a group such as `plan_6`.
6. Never returns the generated password from `sync()`.

Successful RADIUS synchronization is the condition that permits the application access record to become `active`.

## What EvilFreelancer RouterOS Native API Does

The package is used through:

- `app/Services/RouterOs/RouterOsClientFactory.php`
- `evilfreelancer/routeros-api-php`

`RouterOsClientFactory` builds a native API client from the application `Router` record. It handles the router endpoint, API port, encrypted credentials, timeout, retry, and TLS options.

### Current Native API uses

#### Active session operations

- `app/Services/RouterOs/HotspotSessionService.php`
- `app/Http/Controllers/HotspotSessionController.php`

The service uses RouterOS queries to:

- Read `/ip/hotspot/active/print`.
- Scope results by `hotspot_server_name` when configured.
- Find a session by username.
- Verify a session exists before disconnecting it.
- Remove a session with `/ip/hotspot/active/remove`.

#### HotSpot profile operations

- `app/Services/RouterOs/HotspotProfileService.php`

The service uses the Native API to:

- Inspect `/ip/hotspot/print`.
- Resolve the configured HotSpot server.
- Resolve its assigned profile.
- Inspect the profile.
- Set `html-directory-override` for generated RouterOS pages.

#### Static portal bundle generation

- `app/Services/RouterOs/HotspotBundleGenerator.php`

This writes RouterOS servlet files into `public/hotspot/{site_code}`. It does not authenticate a customer. It prepares the files that MikroTik serves or uses for the captive-portal redirect flow.

## What EvilFreelancer Native API Does Not Do

The current payment activation path does not call the RouterOS Native API to:

- Create a HotSpot user.
- Log a customer into MikroTik.
- Add a customer password directly to RouterOS.
- Mark payment access active.
- Replace FreeRADIUS authentication.

The activation job only calls `AccessActivationService`, which calls `HotspotRadiusSyncService`. RouterOS is expected to consult FreeRADIUS when the customer later submits the login form.

## Customer Connection and Redirect

The connection endpoint is:

- `app/Http/Controllers/Hotspot/ConnectController.php`
- Route: `GET|POST /hotspot/connect`
- Route name: `hotspot.connect`

When polling observes:

```text
transaction.status = completed
access.status = active
```

`PaymentController::checkStatus()` stores the access ID in the session and returns:

```json
{
  "success": true,
  "status": "completed",
  "access_status": "active",
  "access_ready": true
}
```

The frontend then redirects to `/hotspot/connect`.

`ConnectController`:

1. Loads the access ID from the session.
2. Verifies site/tenant ownership.
3. Verifies access is `active`.
4. Decrypts the stored RADIUS password in the application.
5. Resolves the trusted `link_login_only` value or a configured RouterOS fallback URL.
6. Renders `resources/views/hotspot/portal/connect_handoff.blade.php`.
7. The browser auto-submits `username`, `password`, and `dst` to the MikroTik login servlet.
8. If RouterOS supplied CHAP values, the handoff page computes the RouterOS HTTP-CHAP response in the browser.
9. MikroTik authenticates the user against FreeRADIUS and redirects to the original destination.

This is the point where the customer connects. It is a browser-to-MikroTik handoff backed by FreeRADIUS, not a server-side Native API login.

## RouterOS and FreeRADIUS Responsibilities

| Component | Responsibility |
|---|---|
| Laravel payment flow | Validate package, create ledger rows, call Daraja, process callback |
| Laravel queue worker | Run `ActivateHotspotAccess` asynchronously |
| AccessActivationService | Calculate access dates and coordinate activation |
| HotspotRadiusSyncService | Write customer authorization into FreeRADIUS SQL |
| FreeRADIUS | Validate the MikroTik login and return authorization attributes |
| MikroTik HotSpot | Redirect unauthenticated clients, serve portal files, submit login, enforce session policy |
| EvilFreelancer Native API | Inspect/configure RouterOS and read/disconnect active sessions |
| ConnectController | Safely render the browser handoff to MikroTik |

## Operational Requirements

For the flow to complete automatically:

1. Daraja callback URL must be publicly reachable.
2. The callback must match a pending transaction by `CheckoutRequestID`.
3. The database queue worker must be running.
4. The RADIUS database must contain `radcheck`, `radreply`, and `radusergroup`.
5. FreeRADIUS must be configured to read those SQL tables.
6. The customer must still have a valid captive-portal session while polling.
7. The site must provide a trusted MikroTik login URL or RouterOS context.
8. RouterOS must be configured to use the relevant FreeRADIUS server and HotSpot profile.
9. Native API credentials are only required for features that actively inspect or configure the router; they are not required for the payment ledger or RADIUS authorization step.

## Current Test Surface

- Real frontend: `/hotspot/real-payment-test`
- Mock frontend: `/hotspot/payment-simulation`
- Real initiation endpoint: `POST /hotspot/payment/initiate`
- Real status endpoint: `GET /hotspot/payment/status`
- Callback endpoint: `POST /payment/callback/mpesa`
- Connection handoff: `/hotspot/connect`
- Queue worker:

```powershell
php artisan queue:work --tries=3
```

For a one-shot local diagnostic:

```powershell
php artisan queue:work --once --stop-when-empty
```
