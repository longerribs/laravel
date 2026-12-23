# Console Command Reference

Audience: developers and operators. This page documents every application-defined Artisan command in AlphaConnect, grouped by purpose. Framework built-ins (`migrate`, `queue:work`, `schedule:run`, etc.) are out of scope.

Source of truth:

- Command classes: `app/Console/Commands/`
- Scheduled tasks and closures: `routes/console.php`
- Licensing/AI log channel: `config/logging.php` and `app/Logging/ColorizeErrorLogTap.php`
- Registration: automatic command discovery plus `withRouting(commands: routes/console.php)` in `bootstrap/app.php`

Always run commands from the project root:

```powershell
cd c:\xammp\htdocs\laravel\alphaconnect
```

Useful discovery commands:

```powershell
php artisan list                 # all commands
php artisan list sms             # namespace-filtered list
php artisan help sms:process-pending
```

> **Safety:** Commands marked as having no dry-run below can send real SMS, modify subscriber state, write to RADIUS tables, regenerate public portal files, or delete rows. Confirm the environment and database target before running them in production.

---

## 1. SMS delivery

### `sms:process-pending`

Retries `sms_requests` rows left in `pending` status, using the TalkSasa fast-path provider. This is the cron fallback for messages whose inline send did not succeed.

```powershell
php artisan sms:process-pending --limit=50
php artisan sms:process-pending --limit=1000000   # drain the whole pending backlog in one pass
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--limit` | `50` | Maximum pending rows to pick up in this run (query batch size, not a global cap) |

Behavior:

- Selects `status = 'pending'`, oldest first, limited by `--limit`.
- Each request is sent through `SmsSendService::processSmsRequest`.
- Successes increment the processed count; permanent failures are marked `failed` and reserved wallet units are refunded.
- Rows already `sent` or `failed` are never retried.

Notes:

- No dry-run and no tenant filter. Running it contacts the real provider for real recipients.
- Scheduled every 2 minutes with `--limit=50`.
- Inspect pending rows and provider/wallet configuration before a manual bulk run.

### `sms:reconcile-topups`

Reconciles stale pending SMS wallet top-up transactions by querying Daraja STK status, settling confirmed payments that have a callback payload, and failing or expiring unresolved rows.

```powershell
php artisan sms:reconcile-topups
php artisan sms:reconcile-topups --limit=100 --expire-hours=24
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--limit` | `50` | Maximum pending top-up transactions to check |
| `--expire-hours` | `24` | Hours after which unresolved pending top-ups expire |

Behavior:

- Selects `status = 'pending'` top-ups created at least **2 minutes** ago, oldest first, up to `--limit`.
- Transactions without a `checkout_request_id` are skipped until they pass `--expire-hours`, then marked `failed`.
- Calls `DarajaClient::queryStkPush()` for each remaining transaction.
- When the query returns `ResultCode = '0'`:
  - if `callback_payload` is present, calls `SmsTopupService::settleDeferredTransaction()`;
  - if not, logs a warning that confirmation is awaiting the callback receipt and does not fabricate a receipt.
- Non-inconclusive failures (any other concrete result, including a non-empty error code) are marked `failed` with the STK query response stored in `callback_payload`.
- Inconclusive results (missing/empty result code, `-1`, or a payload with `errorCode`) remain `pending` until older than `--expire-hours`, then are marked `failed`.
- Prints `Checked N pending top-ups: failed=X, expired=Y, awaiting_receipt=Z.` and **always exits successfully**, even when rows fail or expire.

Notes:

- No dry-run; contacts Daraja for each eligible pending transaction.
- Scheduled every 5 minutes with `--limit=50` and `withoutOverlapping()`.

### Retry and failure policy

Retries are implemented inside `SmsSendService`, not by the scheduler. `sms:process-pending` only re-drives rows that are still `pending`; it does not reset or re-send `accepted`, `completed`, or `failed` rows.

**Attempt lifecycle**

1. `sendSingle()` creates the request as `pending`, reserves wallet units, then calls `processSmsRequest()` immediately. That inline call is **attempt 1**.
2. Every attempt is recorded in `sms_attempts` with `attempt_no`, HTTP code, request/response payload, error message, and `sent_at`.
3. The attempt outcome decides the next state:

| Outcome | Resulting state | Wallet effect |
| --- | --- | --- |
| Provider accepts (successful HTTP + recognized payload) | `status = accepted`, `delivery_status = sent_to_provider` | Reserved units debited once |
| HTTP 5xx, timeout/network exception, or unrecognized 2xx payload, attempts < 3 | Stays `pending` for the next cron run | Units remain reserved |
| HTTP 4xx client error | `status = failed`, `delivery_status = failed` | Reserved units refunded |
| Third failed attempt | `status = failed`, `delivery_status = failed` | Reserved units refunded |
| Missing `TALKSASA_API_KEY` | `status = failed` immediately | Reserved units refunded |

4. **Maximum attempts is 3**, including the inline fast-path attempt. Attempt 2 and attempt 3 normally happen on consecutive 2-minute cron runs.

| Attempt | When | Typical elapsed time |
| --- | --- | --- |
| 1 | Inline in `sendSingle()` | 0 s |
| 2 | Next `sms:process-pending` run | ~2 min |
| 3 | Following run | ~4 min |

5. `ProcessSmsDlrJob` handles downstream delivery reports. A DLR of `delivered` moves the request to `completed`; a DLR of `failed` sets `status = failed` but does **not** retry or refund.

**Known gaps**

| Gap | Impact | Recommended fix |
| --- | --- | --- |
| No row claiming or `withoutOverlapping()` | Two slow/overlapping cron runs can select the same pending rows and double-send | Add `withoutOverlapping()` to the schedule and claim rows with a lock or atomic status transition |
| No backoff / `next_attempt_at` | Three attempts can be exhausted in roughly 4 minutes during a provider outage | Add exponential backoff and a configurable attempt budget |
| Unrecognized 2xx response treated as rejection | Provider may have accepted the message, but it is retried — duplicate SMS risk | Add an idempotency/reference key and reconcile before retrying ambiguous responses |
| DLR failure is terminal | A message accepted then reported failed is neither refunded nor retried | Decide policy: refund and/or alert; keep the HTTP response as the acceptance gate |
| `SendSmsJob` is never dispatched | Its `$tries = 3` / `$backoff = 5` settings are dead code | Remove it or wire it into the send path |
| `processPendingSmsRequests()` filters only on status | Legacy pending rows with 3+ attempts get one extra attempt before failing | Filter `attempts < max` or reconcile inconsistent rows |
| `sendSingle()` returns `success = true` while pending | Callers may report delivery before the provider accepted | Return a distinct `queued`/`pending` result |
| No dead-letter or alerting | Permanently failed rows are only visible via logs and the database | Add failure alerting and an operator retry/inspection path |

See [roadmap item 10.1](../08-decisions/roadmap_next_steps.md) for the tracked remediation work.

---

## 2. Subscriber lifecycle and billing notifications

### `pppoe:lifecycle-tick`

Advances PPPoE subscription lifecycle states and queues/sends lifecycle SMS (renewal reminders, expiry, grace, suspension, dormancy).

```powershell
php artisan pppoe:lifecycle-tick
php artisan pppoe:lifecycle-tick --dry-run
php artisan pppoe:lifecycle-tick --tenant=1
php artisan pppoe:lifecycle-tick --tenant=1 --customer=42 --dry-run
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--tenant` | all tenants | Limit processing to one tenant ID |
| `--customer` | all customers | Limit to one customer ID; **requires** `--tenant` |
| `--dry-run` | off | Simulate transitions without DB writes or SMS |

Behavior:

- Iterates tenants, reading per-tenant `sms_settings` (grace days, churn/dormancy days, reminder days before expiry, sender ID, template overrides).
- Processes customers whose `connection_type` is `pppoe` or `both`.
- Uses built-in default templates for renewal reminder D-1, expiry/grace, suspension, and dormancy warning when no override exists.
- In non-dry-run mode, creates a missing `sms_settings` row with defaults.
- Explicitly terminated accounts are skipped.

Notes:

- Scheduled daily at `05:00` app time (`UTC` in `config/app.php`, i.e. 08:00 EAT).
- Invalid use of `--customer` without `--tenant` exits with failure.

### `billing:notify-overdue-invoices`

Marks due subscriber invoices as overdue and queues opted-in tenant SMS reminders.

```powershell
php artisan billing:notify-overdue-invoices
php artisan billing:notify-overdue-invoices --limit=500
php artisan billing:notify-overdue-invoices --limit=1000000   # process the full backlog
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--limit` | `500` | Maximum invoices evaluated in this run |

Behavior:

- Selects invoices with `status` in `pending`/`overdue`, `due_date` before today, and `overdue_sms_queued_at` null.
- Locks and transitions `pending` invoices to `overdue` inside a transaction.
- Calls `InvoiceSmsNotificationService::invoiceOverdue`, which respects tenant SMS opt-in.
- Reports evaluated count and number of SMS queued.

Notes:

- No dry-run. Re-running is guarded by `overdue_sms_queued_at`, so already-notified invoices are skipped.
- Scheduled daily at `06:00` UTC (09:00 EAT).

---

## 3. Hotspot access and RADIUS

### `hotspot:reconcile`

Safety net for deferred hotspot activations plus automated expiry and RADIUS revocation.

```powershell
php artisan hotspot:reconcile
php artisan hotspot:reconcile --dry-run
php artisan hotspot:reconcile --tenant=1 --limit=500
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--dry-run` | off | Report what would change without touching DB or RADIUS |
| `--limit` | `500` | Maximum records per reconciliation section |
| `--tenant` | all tenants | Scope to one tenant ID |

Behavior:

1. **Retry activations:** finds `pending`/`provisioning` accesses created in the last 24 hours whose transaction is `completed`, then calls `AccessActivationService::activate`.
2. **Expiry and revocation:** calls `AccessExpiryService::expireDueAccesses` and prints a metrics table (processed, expired, revoked, failed, skipped). For cumulative accesses this also expires past `valid_until` or `used_seconds >= quota_seconds` and retries pending RADIUS revocations, pending RouterOS disconnects, and failed expiry SMS.
3. **STK reconciliation:** placeholder only; logs that it is not implemented when `config('app.enable_stk_reconcile')` is on.

Notes:

- Failures are logged and reported per access; the run continues.
- Scheduled every minute. This is the fallback when the webhook fast-path activation fails.

### `hotspot:reconcile-accounting`

Reconciles FreeRADIUS `radacct` rows into active cumulative hotspot access balances and enforces quota, validity, and data-cap guardrails.

```powershell
php artisan hotspot:reconcile-accounting
php artisan hotspot:reconcile-accounting --limit=250
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--limit` | `100` | Access and accounting page size for `chunkById` polling |

Behavior:

- Inspects `radius.radacct` and requires columns `radacctid`, `acctuniqueid`, `nasipaddress`, `username`, `acctstarttime`, `acctsessiontime`, `acctinputoctets`, `acctoutputoctets`, `acctstoptime`, `acctupdatetime`, and `class`; optional `acctinputgigawords` / `acctoutputgigawords` are added to the select when present.
- Exits with failure immediately if `radacct` is missing, schema inspection fails, or any required column is absent.
- Iterates active cumulative accesses with a username, validates the unique per-access username (`hotspot_access_{id}`) and tenant/site/router/NAS mapping, and skips access or rows whose NAS does not match the access router.
- Normalizes octets including optional gigaword columns and calls `CumulativeAccountingReconciler::reconcile()` for each `radacct` row.
- Prints `Reconciled N accounting record(s); skipped N; failed N.` and returns failure if any rows were skipped or failed; skips/failures are logged.

Notes:

- No dry-run. Reads `radius.radacct`, updates application accounting tables, and may revoke FreeRADIUS credentials and request RouterOS disconnects when an entitlement is exhausted.
- Scheduled every minute. Deployed FreeRADIUS must persist the authorization `Class` in `radacct.class` for reservation correlation; missing Class causes reservations to remain until reconciled.

### `hotspot:sync`

Copies hotspot access records into the FreeRADIUS SQL tables (`radcheck`, `radreply`, `radusergroup`).

```powershell
php artisan hotspot:sync          # sync the first 200 active accesses
php artisan hotspot:sync 1234     # sync one HotspotAccess by ID
```

| Argument | Required | Meaning |
| --- | --- | --- |
| `id` | no | Specific `hotspot_accesses` ID. Omit to batch-sync active records |

Behavior:

- With an ID: loads the access, calls `syncToFreeRadius()`, exits non-zero if missing or on error.
- Without an ID: selects up to 200 `status = 'active'` accesses and syncs each, continuing past failures.

Notes:

- No dry-run. Writes directly to RADIUS tables.
- Batch mode is capped at 200 rows per invocation; rerun for larger sets.
- Not scheduled.

### `hotspot:profile`

Read-only inspection of the live RouterOS HotSpot server/profile mapped to an application site.

```powershell
php artisan hotspot:profile KISUMU01
php artisan hotspot:profile 12
```

| Argument | Required | Meaning |
| --- | --- | --- |
| `site` | yes | `hotspot_sites.site_code` or numeric site ID |

Behavior:

- Resolves the site (with its router) and prints the `HotspotProfileService::inspect` result as pretty-printed JSON.
- Exits non-zero when the site is not found or the RouterOS call fails.

Notes:

- Read-only; no database or router configuration is changed.
- Requires the site's router to be reachable with valid API credentials.

---

## 4. Hotspot portal assets

### `app:refresh-hotspot-files`

Regenerates the public MikroTik hotspot HTML bundles.

```powershell
php artisan app:refresh-hotspot-files
```

Behavior:

1. Generates a bundle for every `HotspotSite` (uses its theme).
2. Regenerates theme fallback bundles for every `HotspotTheme` under `public/hotspot/<slug>`.
3. Refreshes the root fallback files in `public/hotspot`.
4. Prints counts of sites and themes refreshed.

Notes:

- No options and no dry-run. Overwrites generated files under `public/hotspot`.
- Not scheduled; run after changing hotspot themes, templates, or site branding.

---

## 5. Platform licensing and ELARA AI settlement

### `platform:process-licensing`

Runs the daily SaaS platform licensing cycle. This is the **primary automatic billing path** for platform licenses and final-period ELARA AI usage.

```powershell
php artisan platform:process-licensing
```

Behavior:

- Calls `PlatformLicensingService::processDailyBillingCycles`.
- Generates the upcoming 5-day platform license invoice for each tenant whose expiry is within `licensing.invoice_lead_days` (default `5`) and whose period has not yet ended.
- The generated invoice contains the base 30-day license line plus a **provisional** `elara_ai` line representing unbilled AI usage at the moment of generation (`metadata.provisional = true`).
- When a license has passed its expiry, the command runs `finalizeExpiredTenantAiUsage()` **before** marking the license `expired`:
  - appends the final AI true-up to an existing pending renewal invoice, or
  - creates a dedicated AI-only final settlement invoice (`invoice_kind = ai_final_settlement`, base amount `0.00`) when no pending renewal invoice exists.
- Skips expiry finalization when an STK payment is already pending for the invoice, to avoid changing an amount already sent to the customer.
- Returns `invoices_generated`, `licenses_expired`, and `ai_finalized` from the service. The command prints invoices generated and licenses expired; `ai_finalized` is available from the service result but is not currently printed.
- Dispatches invoice SMS when a new invoice is generated.

ELARA AI billing model:

- Usage is recorded cumulatively per `(tenant_id, month_key)` in `ai_tenant_monthly_usage`; invoice items are allocation history, not a reset of the usage row.
- Only the **unbilled delta** is allocated:
  `delta = cumulative total_cost_kes - sum of all non-cancelled elara_ai invoice items for that usage row`, including items already on the target invoice.
- The AI line created at T−5 is a **provisional snapshot**, not the final bill. The remaining delta is settled:
  - **at payment time** by `settleAiUsageForInvoice()` for both M-Pesa/STK and direct/demo payments, and
  - **at expiry** by `finalizeExpiredTenantAiUsage()`.
- Cancelled invoices are excluded from the "already billed" sum.
- Zero-value legacy `elara_ai` items (for example a KES 0.00 free-tier marker) are ignored.
- A **positive-value** legacy `elara_ai` item missing both `ai_tenant_monthly_usage_id` and `metadata.month_key` blocks allocation for that tenant until it is corrected with `ai:reconcile-invoice-allocations` plus manual data repair.
- If AI billing has nothing to allocate, a KES 0.00 `elara_ai` line may still be added.

Schedule and rationale:

| Property | Value |
| --- | --- |
| Type | Automatic |
| Schedule | Daily |
| Time | `06:15` UTC (`09:15` EAT) |
| Why automatic | It is the single runtime path for T−5 invoice generation, expiry AI finalization, and license expiry transitions. A missed run delays invoicing and leaves final AI usage unbilled for tenants who do not return. |
| Defined in | `routes/console.php` |

Notes:

- No options and no dry-run.
- Licensing, STK, payment-callback, renewal, and skipped-true-up messages are written to the monthly `platform_licensing_ai_billing` log (see [Scheduler logging](#scheduler-logging)).
- Monitor this command's exit status. The production crontab discards output, so a failure is silent unless you watch the log file or add `onFailure` alerting.

### `ai:finalize-expired-usage`

Backfills and finalizes unbilled ELARA AI usage for tenants whose license is **already expired**. It runs automatically every day as a safety net and can also be run manually for review and recovery.

```powershell
php artisan ai:finalize-expired-usage            # dry run (default)
php artisan ai:finalize-expired-usage --apply    # finalize
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--apply` | off (dry run) | Append the final AI true-up to a pending invoice, or create an AI-only final settlement invoice |

Behavior:

1. Flags duplicate `(tenant_id, billing_cycle_start, billing_cycle_end)` invoices and skips affected tenants.
2. Scans `tenant_licenses.status = 'expired'`.
3. Skips tenants with a pending STK payment.
4. Skips tenants with ambiguous positive-value legacy AI items.
5. Computes the unbilled delta with `computeUnbilledAiAllocations()`.
6. Dry run prints `CANDIDATE tenant=... delta_kes=... cutoff=...`.
7. With `--apply`, calls `finalizeExpiredTenantAiUsage()`:
   - append to the latest pending `license_renewal` invoice, or
   - create an `ai_final_settlement` invoice when none exists.
8. Prints `no-delta`, `pending-payment`, `ambiguous`, and `duplicate cycle` counts.

Output categories:

```text
CANDIDATE / FINALIZED tenant=... delta_kes=... cutoff=...
PENDING_PAYMENT tenant=...
AMBIGUOUS_LEGACY tenant=...
SKIP_DUPLICATE_CYCLE tenant=...
```

Exit codes:

| Code | Condition |
| --- | --- |
| `0` | No ambiguous legacy items and no duplicate cycles |
| `1` | Ambiguous legacy items or duplicate cycles remain |

Schedule and rationale:

| Property | Value |
| --- | --- |
| Type | Automatic + manual |
| Scheduled run | Daily at `06:30` UTC (`09:30` EAT) as `ai:finalize-expired-usage --apply`, with `withoutOverlapping()` |
| When to run manually | After deployment, after scheduler downtime, after a license was auto-expired by a web request before the scheduler ran, or when an expired tenant still shows unbilled AI. Run without `--apply` first to preview candidates. |
| Why automatic | Normal expiry is finalized by `platform:process-licensing`. The daily run covers historical/pre-deployment churn, missed runs, and edge cases, and is idempotent. |
| Defined in | `routes/console.php` |

Notes:

- The scheduled run uses `--apply`. A non-zero exit (ambiguous legacy items or duplicate cycles) triggers the schedule's `onFailure` handler, which writes an error to the monthly `platform_licensing_ai_billing` log.
- Idempotent: rerunning does not duplicate invoices or AI lines.
- Only scans `status = 'expired'`. It does not process an `active` license whose period ended while the scheduler was down; the daily `platform:process-licensing` run handles that case.
- No external side effects beyond invoice and usage rows.
- `--apply` can create invoices for historical churned tenants. Review the dry-run candidate list before the first apply.

### `ai:reconcile-invoice-allocations`

Reports and, with `--apply`, safely links legacy `elara_ai` invoice items to their monthly usage rows. It is a **legacy data cleanup and diagnostic** command that also runs weekly as an automated integrity check.

```powershell
php artisan ai:reconcile-invoice-allocations
php artisan ai:reconcile-invoice-allocations --apply
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--apply` | off (dry run) | Link unambiguous legacy AI invoice items to their usage rows |

Behavior:

- Flags duplicate `(tenant_id, billing_cycle_start, billing_cycle_end)` invoice cycles.
- Scans `elara_ai` items with no `ai_tenant_monthly_usage_id`.
- Zero-value legacy items (for example a KES 0.00 free-tier marker) are reported as `ZERO_VALUE ... (ignored)` and do not fail the run. They cannot represent uncollected usage.
- Positive-value items with a valid `metadata.month_key` and a matching usage row are reported as `SAFE`.
- `--apply` links only those safe items.
- Positive-value items missing `month_key` are reported as `AMBIGUOUS` and are **not** auto-fixed.
- Items with a month but no matching usage row are reported as `UNMATCHED`.
- Exits non-zero when ambiguous, unmatched, or duplicate-cycle records remain.

Output categories:

```text
SAFE item=... invoice=... tenant=... month=... usage=... amount_kes=...
AMBIGUOUS item=... invoice=... month=missing
UNMATCHED item=... tenant=... month=...
DUPLICATE item=... invoice=... usage=...
ZERO_VALUE item=... invoice=... amount_kes=0.00 (ignored)
DUPLICATE_CYCLE tenant=... start=... end=... count=...
```

Schedule and rationale:

| Property | Value |
| --- | --- |
| Type | Automatic + manual |
| Scheduled run | Weekly on Sunday at `06:45` UTC (`09:45` EAT) as `ai:reconcile-invoice-allocations --apply`, with `withoutOverlapping()` |
| When to run manually | After deployment, before enabling billing on a database with historical AI items, after importing legacy invoices, or when `computeUnbilledAiAllocations()` logs a legacy-item warning. |
| Why automatic | The weekly `--apply` run links newly safe legacy items and acts as an integrity alert: ambiguous, unmatched, or duplicate-cycle records make the command exit non-zero. It still cannot resolve those records automatically. |
| Defined in | `routes/console.php` |

Notes:

- No external side effects; writes only when `--apply` is passed (the scheduled run always uses `--apply`).
- `--apply` does **not** resolve the ambiguous items that block allocation. Assign the missing `metadata.month_key` and/or `ai_tenant_monthly_usage_id` manually, then rerun. The weekly run only links safe items and reports the rest.
- When the scheduled run exits non-zero, its `onFailure` handler writes an error to the monthly `platform_licensing_ai_billing` log.

---

## 6. Data retention

### `ai:prune-messages`

Deletes AI chat messages older than the configured retention period.

```powershell
php artisan ai:prune-messages
php artisan ai:prune-messages --dry-run
php artisan ai:prune-messages --days=30
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--days` | `config('ai.message_retention_days')`, fallback `90` | Retention window; values below 1 are clamped to 1 |
| `--dry-run` | off | Count eligible messages without deleting |

Behavior:

- Counts `ai_messages` rows older than the cutoff.
- In dry-run mode, reports the count and exits.
- Otherwise deletes in chunks of 500 ordered by `id` and reports the deleted total.

Notes:

- Scheduled daily at `03:15` UTC (06:15 EAT).
- Deletion is permanent; use `--dry-run` first when changing retention.

---

## 7. Documentation tooling

### `docs:scrape`

Scrapes the Centipid Billing documentation index and upserts pages into the local `scraped_docs` table.

```powershell
php artisan docs:scrape
```

Behavior:

- Fetches `https://docs.centipidbilling.com/llms.txt` with a 15-second timeout.
- Parses entries and upserts them into `scraped_docs`.
- Falls back to a bundled offline catalog when the remote fetch fails or returns no entries.
- Prints the processed page count, or a failure message.

Notes:

- No options and no dry-run.
- Requires outbound HTTP access; otherwise the offline catalog is used.
- Not scheduled.

---

## 8. Utilities and demo

### `inspire`

Closure command defined in `routes/console.php`; prints a random inspiring quote. Demo/utility only.

```powershell
php artisan inspire
```

---

## Scheduled task summary

Defined in `routes/console.php`. Application timezone is `UTC` (`config/app.php`).

| Command | Frequency | UTC | EAT (UTC+3) | Purpose |
| --- | --- | --- | --- | --- |
| `hotspot:reconcile` | every minute | continuous | continuous | Retry deferred activations, expire access, revoke RADIUS, retry expiry side effects |
| `hotspot:reconcile-accounting` | every minute | continuous | continuous | Reconcile cumulative `radacct` usage and enforce quota/data guardrails |
| `sms:process-pending --limit=50` | every 2 minutes | continuous | continuous | Retry pending SMS requests |
| `sms:reconcile-topups --limit=50` | every 5 minutes | continuous | continuous | Query Daraja for stale pending SMS wallet top-ups (`withoutOverlapping`) |
| `pppoe:lifecycle-tick` | daily | 05:00 | 08:00 | Advance PPPoE lifecycle, send lifecycle SMS |
| `billing:notify-overdue-invoices --limit=500` | daily | 06:00 | 09:00 | Mark invoices overdue, queue reminders |
| `platform:process-licensing` | daily | 06:15 | 09:15 | T−5 license invoices, provisional ELARA AI lines, expiry AI finalization, and license expiry |
| `ai:finalize-expired-usage --apply` | daily | 06:30 | 09:30 | Safety-net finalization of unbilled AI for already-expired licenses |
| `ai:reconcile-invoice-allocations --apply` | weekly (Sunday) | 06:45 | 09:45 | Link safe legacy AI items and alert on integrity anomalies |
| `ai:prune-messages` | daily | 03:15 | 06:15 | Delete expired AI chat messages |

Both AI maintenance commands are also available manually for a dry-run review:

| Command | Automatic run | Manual use |
| --- | --- | --- |
| `ai:finalize-expired-usage` | Daily `06:30` UTC with `--apply` | Run without `--apply` to preview candidates before a manual apply. |
| `ai:reconcile-invoice-allocations` | Weekly Sunday `06:45` UTC with `--apply` | Run without `--apply` to inspect; use `--apply` to link newly safe items. |

> The two scheduled AI commands use `withoutOverlapping()`. Their failures are written to the monthly `platform_licensing_ai_billing` log through each schedule's `onFailure` handler.

Runner commands:

```powershell
php artisan schedule:run     # run tasks due right now (cron entry point)
php artisan schedule:work    # keep a local scheduler process running
php artisan schedule:list    # inspect the registered schedule
```

Production crontab entry (from `routes/console.php`):

```cron
* * * * * cd /var/www/alphaconnect && php artisan schedule:run >> /dev/null 2>&1
```

> `schedule:run` executes only tasks due at that minute. To trigger a daily task immediately, run its Artisan command directly.

---

## Scheduler logging

Platform licensing, ELARA AI settlement, and the two scheduled AI maintenance commands write to a dedicated monthly channel instead of the default application log.

| Property | Value |
| --- | --- |
| Channel | `platform_licensing_ai_billing` |
| Config | `config/logging.php`, with tap `app/Logging/ColorizeErrorLogTap.php` |
| File | `storage/logs/platform-licensing-ai-billing-YYYY-MM.log` |
| Rotation | Monthly (`Y-m`), for example `platform-licensing-ai-billing-2026-12.log` |
| Retention | `PLATFORM_LICENSING_AI_BILLING_LOG_MONTHS`, default `4` monthly files (at least 90 days) |
| Level | `LOG_LEVEL` (default `debug`) |
| Formatting | Standard line format; `error` and above are colored red in the file |

The channel uses Laravel's `daily` driver, but `ColorizeErrorLogTap` changes the rotating handler's filename format from `Y-m-d` to `Y-m`. That makes it rotate **monthly**, and the `days` value counts monthly files rather than daily files.

What is written there:

- platform licensing and payment events: STK initiation and failure, M-Pesa callbacks, direct payments, renewals, and skipped finalization when an STK payment is pending;
- anomaly lines from `ai:finalize-expired-usage` and `ai:reconcile-invoice-allocations`, such as `DUPLICATE_CYCLE`, `AMBIGUOUS`, and `UNMATCHED`;
- `onFailure` alerts from the two scheduled AI commands.

Inspect the current month (PowerShell):

```powershell
Get-Content "storage\logs\platform-licensing-ai-billing-$(Get-Date -Format 'yyyy-MM').log" -Tail 100
Get-Content storage\logs\platform-licensing-ai-billing-*.log | Select-String "ELARA AI Billing"
```

Inspect the current month (Bash):

```bash
tail -n 100 "storage/logs/platform-licensing-ai-billing-$(date +%Y-%m).log"
grep "ELARA AI Billing" storage/logs/platform-licensing-ai-billing-*.log
```

> Normal application logs still go to the default `stack`/`single` channel (`storage/logs/laravel.log`). Only code that explicitly calls `Log::channel('platform_licensing_ai_billing')` writes to the monthly file.

---

## Safety matrix

| Command | Dry-run | Writes DB | External side effects |
| --- | --- | --- | --- |
| `sms:process-pending` | no | yes | Sends real SMS, wallet debits/refunds |
| `sms:reconcile-topups` | no | yes | Contacts Daraja STK Query; settles/fails pending top-ups |
| `pppoe:lifecycle-tick` | `--dry-run` | yes | Sends SMS |
| `billing:notify-overdue-invoices` | no | yes | Queues SMS |
| `hotspot:reconcile` | `--dry-run` | yes | RouterOS/RADIUS changes |
| `hotspot:reconcile-accounting` | no | yes | Reads `radacct`; may revoke RADIUS and disconnect RouterOS sessions |
| `hotspot:sync` | no | yes | Writes FreeRADIUS tables |
| `hotspot:profile` | n/a (read-only) | no | RouterOS read |
| `app:refresh-hotspot-files` | no | no | Overwrites `public/hotspot` files |
| `platform:process-licensing` | no | yes | Generates invoices (including provisional and final ELARA AI lines), SMS alerts, expires licenses |
| `ai:finalize-expired-usage` | default dry-run | yes (`--apply`) | None (creates/appends invoices only) |
| `ai:reconcile-invoice-allocations` | default dry-run | yes (`--apply`) | None (zero-value legacy items ignored) |
| `ai:prune-messages` | `--dry-run` | yes (deletes) | None |
| `docs:scrape` | no | yes (upsert) | Outbound HTTP fetch |
| `inspire` | n/a | no | None |

---

## Common runbooks

### Retry all pending SMS

```powershell
php artisan sms:process-pending --limit=1000000
```

### Simulate hotspot reconciliation before a real run

```powershell
php artisan hotspot:reconcile --dry-run
php artisan hotspot:reconcile
```

### Check cumulative accounting reconciliation

```powershell
# Preview schema readiness and inspect required radacct columns first
php artisan hotspot:reconcile-accounting --limit=100
```

The command has no dry-run and may revoke credentials or request RouterOS disconnects when an entitlement is exhausted. Confirm it points at the intended `radius` database connection and that the deployed schema includes `radacct.class` before running it manually.

### Fix one subscriber's RADIUS credentials

```powershell
php artisan hotspot:sync <hotspot_access_id>
```

### After deploying the 5-day ELARA AI settlement fix

```powershell
# 1. Detect legacy AI invoice data.
php artisan ai:reconcile-invoice-allocations

# 2. If AMBIGUOUS lines appear, assign the missing metadata.month_key
#    and/or ai_tenant_monthly_usage_id manually, then persist safe links.
php artisan ai:reconcile-invoice-allocations --apply

# 3. Review historical expired tenants and finalize unbilled AI usage.
php artisan ai:finalize-expired-usage
php artisan ai:finalize-expired-usage --apply
```

Expected clean state:

```text
Dry run: 0 safe, 0 ambiguous, 0 unmatched, 0 duplicate/already-linked item(s), 0 zero-value ignored, 0 duplicate cycle(s).
Dry run: 0 candidate(s), 0 no-delta, 0 pending-payment, 0 ambiguous, 0 duplicate cycle(s).
```

### Recover unbilled AI for one expired tenant

```powershell
php artisan ai:finalize-expired-usage            # locate the CANDIDATE line
php artisan ai:finalize-expired-usage --apply    # append or create the final AI invoice
```

The command is idempotent; rerunning is safe.

### Check scheduled AI billing and licensing logs

```powershell
# Current month, last 100 lines
Get-Content "storage\logs\platform-licensing-ai-billing-$(Get-Date -Format 'yyyy-MM').log" -Tail 100

# Scheduled failures and integrity anomalies only
Get-Content storage\logs\platform-licensing-ai-billing-*.log |
    Select-String "ELARA AI Billing|DUPLICATE_CYCLE|AMBIGUOUS|UNMATCHED"
```

### Preview AI retention changes

```powershell
php artisan ai:prune-messages --dry-run
php artisan ai:prune-messages
```

### Test one tenant's PPPoE lifecycle

```powershell
php artisan pppoe:lifecycle-tick --tenant=1 --dry-run
```

### After editing hotspot themes

```powershell
php artisan app:refresh-hotspot-files
```

---

## Related

- [SMS lifecycle](../03-modules/messaging/AlphaConnect_SMS_Lifecycle.md)
- [Hotspot bundle deployment](Deploy%20Hotspot%20Bundle.md)
- [Technical documentation index](../README.md)
