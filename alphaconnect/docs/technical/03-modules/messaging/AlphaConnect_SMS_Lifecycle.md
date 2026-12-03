# AlphaConnect SMS Lifecycle

This document describes the SMS send flow for AlphaConnect, including the fast-path inline send, the fallback cron retry path, the voucher-specific generation flow, the database lifecycle, and the operational guardrails needed to keep retries safe and predictable.

## Run the Scheduler manually in terminal

From the Laravel app root:
- `cd c:/xammp/htdocs/laravel/alphaconnect`
- `php artisan schedule:run`

That executes the scheduled jobs that are registered in routes/console.php, including:
- `hotspot:reconcile`
- `sms:process-pending --limit=50`
- `pppoe:lifecycle-tick` (daily at 05:00 UTC)
- `billing:notify-overdue-invoices --limit=500` (daily at 06:00 UTC)
- `platform:process-licensing` (daily at 06:15 UTC) — also attaches unallocated ELARA AI metered usage to newly generated platform invoices; existing pending invoices are left unchanged.

### If you want to test the SMS fallback directly
Run the command itself:

- `php artisan sms:process-pending --limit=50`

### For a real server
Add this to the system crontab so it runs automatically every minute:

```bash
* * * * * cd /var/www/alphaconnect && php artisan schedule:run >> /dev/null 2>&1
```

> This is the host-level cron that triggers Laravelâ€™s schedule runner. The actual SMS fallback is still the `sms:process-pending` command inside app/Console/Commands/ProcessPendingSms.php.

**Caution:** `schedule:run` executes every task due at that time, not only SMS processing. The pending-SMS command can contact TalkSasa and send messages to real recipients already in `sms_requests`; it has a row limit but no dry-run or tenant filter. Inspect eligible pending rows and the effective database/provider configuration before running it manually.

## Overview

AlphaConnect uses a dual-path SMS strategy:

1. Fast path: try to send immediately in the HTTP request lifecycle.
2. Fallback: if the message is not successfully accepted by the provider, a scheduled Artisan command retries any remaining `pending` records every 2 minutes.

This avoids depending on a persistent queue worker while preserving a bounded retry path. The current implementation fails a request immediately for an HTTP client error, or after three recorded attempts for repeated provider rejection/server errors or exceptions. It does not implement the suggested 5-attempt cap or a stale-pending age threshold.

---

## SMS flow

```text
User/API request
      â†“
Reserve wallet units
      â†“
Create SmsRequest row with status = pending
      â†“
Fast-path TalkSasa HTTP call
      â”œâ”€â”€ success
      â”‚     â†“
      â”‚  status = accepted
      â”‚  provider_message_id saved
      â”‚  wallet debited
      â”‚
      â”œâ”€â”€ transient server response / exception
            â†“
         status stays pending
            â†“
         sms:process-pending cron (every 2 minutes)
            â†“
      retry pending records
            â†“
   success â†’ accepted / sent_to_provider
  final failure â†’ failed + release reserved units

      â””â”€â”€ HTTP client error (4xx) â†’ failed + release reserved units
```

---

## Why this pattern is used

This mirrors the same design principle used in the payment fast-path flow:

- handle the normal case synchronously
- keep a deferred recovery path for outages, rate limits, or temporary upstream failures
- do not block a user request on a long-running external dependency
- avoid a hard requirement for `php artisan queue:work` in production

The key idea is: the user request should be fast, but the system should still recover from partial upstream failures.

---

## Database lifecycle

The master record lives in `sms_requests`.

### Status model

- `pending`: request created, units reserved, no provider confirmation yet
- `accepted`: the response matched the application's provider-success predicates; if the response omits an ID, the stored provider ID may be synthesized
- `failed`: terminal failure after retries or explicit final-failure logic
- `completed`: delivery report confirms completion

### Delivery status model

- `pending`: not yet sent to provider
- `sent_to_provider`: accepted by TalkSasa
- `delivered`: provider final delivery confirmation received
- `failed`: provider or retry logic marked delivery as failed

### Core fields in `sms_requests`

- `tenant_id`
- `customer_id`
- `request_reference`
- `recipient`
- `message`
- `sender_id`
- `estimated_segments`
- `estimated_cost`
- `final_cost`
- `provider_message_id`
- `status`
- `delivery_status`
- `delivered_at`

### Related tables

- `sms_attempts`: every send attempt, payload, HTTP status, and raw provider response
- `sms_provider_logs`: successful provider responses and provider message IDs
- `sms_delivery_reports`: DLR webhook results from the upstream provider
- `sms_wallets`: wallet balances and reservation state
- wallet ledger entries: reserve, debit, and refund transitions

---

## Voucher SMS flow

Voucher issuance follows the same shared SMS lifecycle as other Outreach sends, but adds a per-voucher toggle and a generation-time opt-in decision.

### Request behavior

When a voucher is generated:

1. The request validates `plan_id`, optional `router_id`, optional `agent_id`, and the SMS fields.
2. `send_sms` is treated as a boolean and defaults to `true` when omitted.
3. If `send_sms` is `true`, the request requires a non-empty `sms_phone` value.
4. The created `hotspot_vouchers` row stores the chosen `send_sms` value and the phone used for the message.
5. If SMS is enabled, the app calls the shared `SmsSendService` path instead of bypassing the normal wallet and request lifecycle.

This means voucher SMS is not a special-case send; it uses the same `sms_requests` row creation, wallet reservation, and retry behavior as other Outreach SMS traffic.

### Voucher-specific lifecycle

```text
Voucher generated with send_sms=true
      â†“
Validate sms_phone is present
      â†“
Create hotspot_voucher row with send_sms = true
      â†“
Reserve SMS wallet units
      â†“
Create SmsRequest row with status = pending
      â†“
Fast-path TalkSasa send attempt
      â”œâ”€â”€ accepted by provider
      â”‚     â†“
      â”‚  status = accepted
      â”‚  provider_message_id saved
      â”‚  wallet debited
      â”‚
      â””â”€â”€ transient error / timeout / rejected response
            â†“
         stays pending for cron retry
            â†“
         php artisan sms:process-pending --limit=50
            â†“
      retry pending voucher SMS rows
            â†“
      success -> accepted
      final failure -> failed + refund reservation
```

### Important guardrails

- A voucher with `send_sms=false` is still created normally and does not write an `sms_requests` row.
- A voucher with `send_sms=true` and no phone is rejected at validation time.
- The generation flow does not skip wallet protection; it reserves units before the request record is created.
- Fast-path misses are expected to be retried by the pending-SMS fallback command, subject to the usual pending-state and failure rules.

---

## Files involved

### Primary logic

- [app/Modules/Outreach/Services/SmsSendService.php](../../../../app/Modules/Outreach/Services/SmsSendService.php)
  - reserves wallet units
  - creates the `SmsRequest`
  - performs the inline TalkSasa send attempt
  - manages retry processing for pending rows
  - selects the latest active tenant `sms_api_keys` row where `provider = talksasa`; falls back to `services.talksasa.api_key` / `TALKSASA_API_KEY` only when no tenant key is available

- [app/Console/Commands/ProcessPendingSms.php](../../../../app/Console/Commands/ProcessPendingSms.php)
  - scheduled command that retries `pending` SMS records

- [routes/console.php](../../../../routes/console.php)
  - registers the scheduler

### Legacy/compatibility path

- [app/Jobs/SendSmsJob.php](../../../../app/Jobs/SendSmsJob.php)
  - kept as a compatibility wrapper that now delegates to the shared service logic
  - not the primary production flow anymore

### Model and downstream webhook handling

- [app/Models/SmsRequest.php](../../../../app/Models/SmsRequest.php)
  - lifecycle record and relationship model

- [app/Jobs/ProcessSmsDlrJob.php](../../../../app/Jobs/ProcessSmsDlrJob.php)
  - responds to upstream delivery reports and updates terminal status

- [SmsSendService.php](../../../../app/Modules/Outreach/Services/SmsSendService.php) and [app/Models/SmsSetting.php](../../../../app/Models/SmsSetting.php)
  - tenant provider credentials are stored in `sms_api_keys`; never print or log `api_key` values
  - tenant sender IDs and notification preferences are stored in `sms_settings`

### Credential and sender resolution by SMS path

SMS paths do not all use the same provider client or credential fallback. Confirm the path before diagnosing a credential issue:

| SMS path | Provider credential | Sender ID |
|---|---|---|
| Outreach, hotspot expiry, PPPoE lifecycle, subscriber invoice/payment | `SmsSendService`: latest active tenant `sms_api_keys` row with `provider=talksasa`, then global `services.talksasa.api_key` / `TALKSASA_API_KEY` fallback | Uses the sender supplied by the caller; otherwise tenant `sms_settings.default_sender_id`, then `TALKSASA`. |
| Platform-license invoice/expiry reminder | `TalkSasaSmsService`: global `services.talksasa.api_key` (`TALKSASA_API_KEY`); it does not look up the tenant key | Tenant `sms_settings.default_sender_id`, then configured `services.talksasa.sender_id` (default `TALKSASA`). |
| Platform-license payment confirmation | `PlatformLicensingService`: latest active tenant TalkSasa key, then global `services.talksasa.api_key` fallback | Tenant setting, then configured sender, then `TALKSASA`. |

Global TalkSasa settings are defined in [config/services.php](../../../../config/services.php) and sourced from `.env` (`TALKSASA_API_KEY`, `TALKSASA_URL`, and the default/sender ID variables). Do not assume platform-license invoice reminders use the same tenant-key precedence as Outreach; the implementations differ.

---

## Fast-path behavior

The inline path is triggered after the request row is created.

The service performs:

1. phone normalization
2. sender ID resolution
3. wallet reservation
4. request row creation in `pending`
5. immediate TalkSasa HTTP dispatch
6. success update to `accepted`
7. wallet debit on provider confirmation

On a transient server response or exception, the record remains `pending` for the cron retry path until the third recorded attempt. HTTP client errors are marked failed immediately. Final failure releases the wallet reservation through the failure handler. A provider HTTP 200/202 is treated as accepted only when the response body matches the success predicates in `SmsSendService`; provider acceptance is not proof of handset delivery.

---

## Cron fallback behavior

The fallback is scheduled in [routes/console.php](../../../../routes/console.php):

```php
Schedule::command('sms:process-pending --limit=50')->everyTwoMinutes();
```

This calls the command class in [app/Console/Commands/ProcessPendingSms.php](../../../../app/Console/Commands/ProcessPendingSms.php):

```php
protected $signature = 'sms:process-pending {--limit=50}';
```

The command loads `SmsRequest` rows where `status = pending`, ordered oldest first, and retries up to the requested limit. It is global across tenants; there is no tenant selector or dry-run option. It counts successful processing in its output, not every attempted row.

---

## Operational rules

The retry mechanism should enforce these rules:

- process only `pending` rows
- skip rows already `accepted`, `completed`, or `failed`
- stop after the current three-attempt cap for repeated transient failures; HTTP client errors fail immediately
- release reserved units when the request reaches final failure
- do not claim delivery based only on provider acceptance; use the DLR state for final delivery
- inspect all eligible pending rows before manually running the global retry command

---

## Manual terminal commands

### Run the fallback command directly

```bash
cd c:/xammp/htdocs/laravel/alphaconnect
php artisan sms:process-pending --limit=50
```

### Run the scheduler

```bash
cd c:/xammp/htdocs/laravel/alphaconnect
php artisan schedule:run
```

This executes the scheduled tasks defined in [routes/console.php](../../../../routes/console.php).

---

## Real-server cron setup

### Linux / VPS / Debian-style server

Add this to the crontab:

```bash
* * * * * cd /var/www/alphaconnect && php artisan schedule:run >> /dev/null 2>&1
```

That is the host-level scheduler trigger. Laravel then executes the registered commands, including the SMS fallback every 2 minutes.

### Windows / XAMPP / Task Scheduler

Use Task Scheduler or a PowerShell wrapper to invoke:

```powershell
cd C:\xammp\htdocs\laravel\alphaconnect
php artisan schedule:run
```

---

## Hardening recommendations

### 1. Retry cap and stale pending monitoring

The implementation currently has a three-attempt failure threshold, so do not describe a 5-attempt cap as implemented. There is no stale-pending age rule. Consider a documented stale threshold and monitoring if operational evidence shows rows can remain pending without further attempts. Once a final failure is reached:

- move the record to `failed`
- set `delivery_status` to `failed`
- release the reserved units; the balance itself is not credited because these units were not yet debited

This stops endless cron churn from a broken upstream or stale record.

### 2. Idempotency guard

Current behavior: retry rows still in `pending`; terminal `accepted`, `completed`, and `failed` rows are skipped. An explicit guard against a `pending` row with a non-null `provider_message_id` is a hardening recommendation, not currently implemented.

### 3. Final-failure policy

When a row reaches the retry cap or exceeds the stale threshold:

- mark status as `failed`
- set `delivery_status` to `failed`
- release the reservation and record the appropriate ledger entry; do not credit the balance unless it was previously debited
- log the reason clearly for operator review

### 4. Monitoring

Log the count of stale pending records and the last upstream failures each cron run. This helps detect provider outages and bad route configurations early.

---

## Recommended production default

A practical operational target, noting the current implementation differs, is:

- retry cap: current code uses 3 attempts (review before changing)
- retry interval every 2 minutes
- stale pending threshold: not currently implemented; consider 30â€“60 minutes with operator visibility before terminalizing
- final failure: `failed` + release reserved units

### Delivery-report failure and wallet policy

`ProcessSmsDlrJob` changes the SMS request to `failed` and clears `sms_expiry_notified_at` for a linked hotspot access so a later reconciliation may retry. It does **not** refund already-debited SMS wallet units. Whether terminal DLR failures should refund is a product/commercial policy decision and remains an open item; do not treat it as implemented.

## Production schema and verification notes (2026-10-26)

- The two expiry-marker migrations were applied to the configured `alphaconnect` database: `sms_expiry_notified_at` and `sms_expiry_sms_request_id` now exist. Test and production schema/migration status should still be checked separately during deployment.
- A focused reconciler feature test passed with mocked SMS and mocked RADIUS. `hotspot:reconcile --dry-run --tenant=16` evaluated eight overdue records without changing them or sending messages. Real RADIUS revocation was separately verified using a disposable username and then cleaned up.
- One live PPPoE grace SMS and one live subscriber invoice-issued SMS were accepted by TalkSasa for synthetic tenant-16 data; each charged four wallet units. The provider response was HTTP 202; handset delivery was not verified. These runs do not validate every SMS category.
- A live hotspot expiry send was accepted before the expiry marker columns were migrated; that test failed while persisting its marker. Do not treat it as end-to-end live expiry verification. A live reconciler run was not performed because multiple tenant records were eligible and could trigger additional real SMS.

The retry threshold bounds repeated attempts when the command runs. Stale-pending monitoring and terminalization are not currently implemented.

---

## Summary

AlphaConnectâ€™s Outreach SMS flow is designed to be resilient without requiring a persistent queue worker:

- fast path handles the normal request immediately
- cron fallback catches failed or timed-out sends
- database state controls the lifecycle and the wallet guardrails
- the current three-attempt threshold bounds repeated failures when the command runs; stale-pending monitoring/terminalization remains a hardening item
