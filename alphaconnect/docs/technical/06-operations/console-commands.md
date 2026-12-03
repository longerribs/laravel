# Console Command Reference

Audience: developers and operators. This page documents every application-defined Artisan command in AlphaConnect, grouped by purpose. Framework built-ins (`migrate`, `queue:work`, `schedule:run`, etc.) are out of scope.

Source of truth:

- Command classes: `app/Console/Commands/`
- Scheduled tasks and closures: `routes/console.php`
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
2. **Expiry and revocation:** calls `AccessExpiryService::expireDueAccesses` and prints a metrics table (processed, expired, revoked, failed, skipped).
3. **STK reconciliation:** placeholder only; logs that it is not implemented when `config('app.enable_stk_reconcile')` is on.

Notes:

- Failures are logged and reported per access; the run continues.
- Scheduled every minute. This is the fallback when the webhook fast-path activation fails.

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

## 5. Platform licensing

### `platform:process-licensing`

Runs the daily SaaS platform licensing cycle.

```powershell
php artisan platform:process-licensing
```

Behavior:

- Calls `PlatformLicensingService::processDailyBillingCycles`.
- Generates upcoming 5-day platform license invoices, dispatches SMS alerts, and evaluates expired licenses.
- Attaches unallocated ELARA AI metered usage to each newly generated invoice as an `elara_ai` line item (`PlatformLicensingService::attachAiLineItem`).
- Prints invoices generated and licenses expired.

ELARA AI billing details:

- Usage is recorded cumulatively per `(tenant_id, month_key)` in `ai_tenant_monthly_usage`; invoice items are allocation history, not a reset of the usage row.
- Only the **delta** between cumulative usage and all prior AI allocations is billed, so later chat usage is not lost or double-billed.
- AI usage is attached **only when this command generates a new invoice**. An existing pending invoice is returned unchanged; later AI usage rolls to the next invoice cycle.
- If AI billing has nothing to allocate, a KES 0.00 `elara_ai` line may still be added.
- Usage rows with an ambiguous legacy AI line (missing `month_key`) can block allocation for that tenant until reconciled — see `ai:reconcile-invoice-allocations` below.

Notes:

- No options and no dry-run.
- Scheduled daily at `06:15` UTC (09:15 EAT).

### `ai:reconcile-invoice-allocations`

Reports or safely links legacy `elara_ai` invoice items to their monthly usage rows. Dry-run by default; not scheduled.

```powershell
php artisan ai:reconcile-invoice-allocations
php artisan ai:reconcile-invoice-allocations --apply
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--apply` | off (dry-run) | Link unambiguous legacy AI invoice items to their usage rows |

Behavior:

- Reports safe, ambiguous, unmatched, already-linked, and duplicate-cycle counts.
- `--apply` links only unambiguous legacy items; ambiguous items are left untouched.
- Exits non-zero when unresolved items or duplicate tenant/cycle invoices remain.
- Run it before or after enabling AI allocation on a database with historical ELARA AI invoice items.

Notes:

- No external side effects; writes only when `--apply` is passed.
- Production reconciliation and rollout are still outstanding.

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
| `hotspot:reconcile` | every minute | continuous | continuous | Retry deferred activations, expire access, revoke RADIUS |
| `sms:process-pending --limit=50` | every 2 minutes | continuous | continuous | Retry pending SMS |
| `pppoe:lifecycle-tick` | daily | 05:00 | 08:00 | Advance PPPoE lifecycle, send lifecycle SMS |
| `billing:notify-overdue-invoices --limit=500` | daily | 06:00 | 09:00 | Mark invoices overdue, queue reminders |
| `platform:process-licensing` | daily | 06:15 | 09:15 | License invoices, ELARA AI usage line items, and expiry evaluation |
| `ai:prune-messages` | daily | 03:15 | 06:15 | Delete expired AI chat messages |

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

## Safety matrix

| Command | Dry-run | Writes DB | External side effects |
| --- | --- | --- | --- |
| `sms:process-pending` | no | yes | Sends real SMS, wallet debits/refunds |
| `pppoe:lifecycle-tick` | `--dry-run` | yes | Sends SMS |
| `billing:notify-overdue-invoices` | no | yes | Queues SMS |
| `hotspot:reconcile` | `--dry-run` | yes | RouterOS/RADIUS changes |
| `hotspot:sync` | no | yes | Writes FreeRADIUS tables |
| `hotspot:profile` | n/a (read-only) | no | RouterOS read |
| `app:refresh-hotspot-files` | no | no | Overwrites `public/hotspot` files |
| `platform:process-licensing` | no | yes | Generates invoices (including ELARA AI lines), SMS alerts |
| `ai:reconcile-invoice-allocations` | default dry-run | yes (`--apply`) | None |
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

### Fix one subscriber's RADIUS credentials

```powershell
php artisan hotspot:sync <hotspot_access_id>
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
