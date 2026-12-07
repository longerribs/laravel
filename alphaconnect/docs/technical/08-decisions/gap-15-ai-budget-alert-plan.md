# Gap 15 — Server-side AI budget threshold alerts

## Summary

The 80% ELARA AI budget warning currently exists only as a value returned by `AiMeteredBillingService::getBillingStatus()` and rendered by `ElaraChatWidget.vue`; no durable server-side notification is produced. This plan adds an atomic, per-tenant/per-month alert state to the existing monthly usage row, fires a new `AiUsageThresholdReached` event from the metered charge path (`finalize()`) when actual charged cost first reaches 80% of the effective monthly budget, and dispatches it after the outermost database transaction commits. A queued `SendAiUsageAlertNotification` listener resolves the tenant's active owner/admin users plus the workspace contact email and sends one email per unique recipient through Laravel's mail notification channel. The design deliberately excludes pending reservations from the threshold, excludes free-credit exhaustion and SMS from this gap, introduces no new table, changes no billing math or invoice allocation, and keeps the widget response backward compatible by adding fields only.

## Current behaviour (evidence with file:line)

### Billing status is computed, not notified

- `app/Services/AI/AiMeteredBillingService.php:21-76` — `getBillingStatus()` returns the JSON consumed by the widget. It computes the free-tier total/remaining, the effective budget ceiling, pending reservations, and the metered percentage.
- `app/Services/AI/AiMeteredBillingService.php:38-39` — `budget_consumed_percent` is based on **actual cost plus active pending reservations** (`$totalCostKes + $pendingReservations`).
- `app/Services/AI/AiMeteredBillingService.php:41-43` — the two warning flags use different bases:
  - `free_tier.warning_80_percent` is true when free credits used are at least 80% of the free allowance.
  - `metered.warning_80_percent` is true when **actual** `total_cost_kes` reaches 80% of the budget; pending reservations are not included.
  - `metered.budget_exceeded` is true when **actual plus pending** reaches the budget.
- `app/Services/AI/AiMeteredBillingService.php:45-46` — metering enablement and `can_prompt` are derived from those flags.
- The response is returned directly to `GET /api/ai/billing-status` and appended to chat/suggestions responses (`app/Http/Controllers/AIController.php:71-75`, `:85`, `:218-224`, `:342-347`). No event, job, mail, or notification is dispatched anywhere in this path.

### The only metered charge path is `finalize()`

- `app/Services/AI/AiMeteredBillingService.php:195-305` — `finalize()` is the only method that increases metered cost. The roadmap references `recordUsage()`, but no such method exists in the service (verified by search); `finalize()` is the correct anchor.
- `app/Services/AI/AiMeteredBillingService.php:202` — the tenant row is locked for update.
- `app/Services/AI/AiMeteredBillingService.php:218-222` — the monthly usage row is locked for update.
- `:224-236` — free-tier finalization increments `free_credits_used` and returns; no monetary cost is written.
- `:238-250` — when metering is disabled, the reservation is released and no cost is written.
- `:252-258` — metered cost is calculated from tokens, model rate, multiplier, and FX.
- `:259-274` — finalization is rejected/released when the actual cost exceeds the reserved amount or when actual + other pending reservations + this cost would exceed the budget.
- `:276-285` — metered counters and `total_cost_kes` are incremented and saved.
- `:288-294` — success is logged to the `platform_licensing_ai_billing` channel.

`finalize()` is called from three controller paths:

- `app/Http/Controllers/AIController.php:59-64` — suggestions, not inside an outer transaction.
- `app/Http/Controllers/AIController.php:172-205` — chat, inside an outer `DB::transaction` that also persists the assistant message.
- `app/Http/Controllers/AIController.php:302-334` — stream, inside an outer `DB::transaction` that also persists the assistant message.

This matters: a notification dispatched from inside `finalize()` must not run until the **outermost** transaction commits, otherwise a later persistence failure could roll back usage while an alert has already been sent.

### No durable alert state exists

- `database/migrations/2026_11_28_100002_create_ai_tenant_monthly_usage_table.php:11-29` — the usage table has tenant/month, free-credit, token, cost, and invoice columns, with a unique key on `(tenant_id, month_key)`. There is no alert timestamp, level, or delivery state.
- `app/Models/AiTenantMonthlyUsage.php:15-28` — fillable fields; `:30-40` — casts. No alert fields.
- There is no `notifications` table migration, no `tenant_settings` table, no `app/Events` directory, and no `app/Listeners` directory. `User` implements `Notifiable` (`app/Models/User.php:18`), but the only notification is `ResetPasswordNotification` (`app/Models/User.php:93-96`), which uses a custom PHPMailer channel (`app/Notifications/ResetPasswordNotification.php:14-17`, `app/Notifications/Channels/PhpMailerResetPasswordChannel.php:15-31`).
- `app/Models/Tenant.php:14-28` — tenant fillable includes `email`, `phone`, and the AI settings. `database/migrations/2026_08_13_000001_create_tenants_table.php:19-20` — `email` and `phone` are nullable.
- `database/migrations/2026_08_13_000002_create_tenant_users_table.php:15-16` — membership roles are owner/admin/billing/network/support/viewer and status is active/suspended.
- `app/Http/Controllers/AIController.php:95-103` — only active owner/admin memberships may change AI settings; this is the natural recipient set.
- `app/Http/Controllers/AIController.php:105-112` — settings validation and update; the update is not wrapped in a transaction or row lock today.

### Delivery infrastructure that already exists

- `config/mail.php:17` — default mailer is `log` unless `MAIL_MAILER` overrides it. `.env.example` also defaults to `log`; the local `.env` currently sets `smtp`.
- `config/queue.php:16` — default queue connection is `database`; `:44` — `after_commit` is `false`, so a job pushed inside a transaction can be processed before that transaction commits.
- `config/logging.php:75-83` — dedicated daily channel `platform_licensing_ai_billing`.
- `app/Jobs/SendSmsJob.php:21-27` — existing queued-job retry pattern (`$tries = 3`, `$backoff = 5`).
- `app/Services/Sms/TalkSasaSmsService.php:44` — direct SMS send method. `SendSmsJob` is coupled to `SmsRequest` and tenant wallet accounting, so it is not a drop-in vehicle for a platform-funded alert.
- `routes/console.php:37-54` — existing AI scheduled commands use `withoutOverlapping()` and `onFailure` logging to the dedicated channel. This plan does not add a scheduled task.

### UI and gap text

- `resources/js/Components/ElaraChatWidget.vue:338-367` — the 80% pill/banner and the budget-exceeded banner are rendered only from `billingStatus`; the widget has no notification history or server action.
- `docs/technical/08-decisions/roadmap_next_steps.md:482-485` — gap 15 states there is no server-side 80% notification and proposes an `AiUsageThresholdReached` event in `recordUsage()` plus a queued `SendAiUsageAlertNotification` listener. The method name is stale; the implementation point is `finalize()`.

### Test environment

- `phpunit.xml` sets `QUEUE_CONNECTION=sync` and `MAIL_MAILER=array`. This makes notification assertions easy but has an important interaction with `RefreshDatabase`: after-commit callbacks registered by `DB::afterCommit()` are deferred until the test transaction commits, so tests that assert after-commit dispatch must use `DatabaseMigrations` (or an equivalent non-wrapped test) rather than `RefreshDatabase`.

## Options considered (table with trade-offs)

### Trigger and dispatch mechanism

| Option | Pros | Cons | Decision |
|---|---|---|---|
| Domain event + queued listener | Matches the gap text; separates charge path from delivery; listener can be retried; future listeners can observe the same event | Requires a new event/listener; auto-discovery must be refreshed if event caching is used | **Recommended** |
| Direct queued job from `finalize()` | Fewer classes; obvious call site | Couples the billing service to mail/recipient logic; no reusable domain signal; harder to test in isolation | Reject |
| Eloquent observer on `AiTenantMonthlyUsage` | No service change | Observers fire on every save, including invoice updates; cannot distinguish the metered charge crossing from unrelated writes; easy to double-fire | Reject |
| Scheduled daily scan | Catches missed events and budget decreases | Adds load and a scheduler dependency; would mostly duplicate the event; does not satisfy "first crossing" latency; violates the repo guidance to avoid unnecessary scheduled commands | Reject for MVP; optional one-off backfill |
| Cache lock plus direct mail | No migration | Not transactional; cache eviction/restart can duplicate or suppress; a rolled-back charge can leave the lock set; no audit | Reject |

### Alert state storage

| Option | Pros | Cons | Decision |
|---|---|---|---|
| Two nullable columns on `ai_tenant_monthly_usage` (`alerted_80_at`, `alerted_80_budget_kes`) | Same row and same transaction as the charge; row lock already exists; no join; naturally per tenant/month; tiny migration | Schema change per future level; no per-channel delivery ledger | **Recommended for this gap** |
| New `ai_billing_alerts` table with unique `(tenant_id, month_key, level)` | Audit trail; supports 80/100 and multiple channels; backfill visibility | Extra model/migration; still needs the same transaction/unique handling; needs a cycle/epoch design for budget increases; more code than the gap requires | Defer until 100%, SMS, or multi-channel delivery is approved |
| Cache lock | No schema | Non-transactional; TTL/eviction; no audit; can suppress a real alert after rollback | Reject |
| Laravel `notifications` table | In-app bell/history | No table today; requires migration and UI; still needs dedupe state; mail does not need it | Out of scope |

### Threshold basis and levels

| Option | Pros | Cons | Decision |
|---|---|---|---|
| Actual charged cost only, 80% | Aligns with the existing `metered.warning_80_percent` flag (`AiMeteredBillingService.php:42`); matches "displayed amount = charged amount"; no false peaks from reservations | A tenant blocked by reservation headroom may never reach 80% actual for very small budgets | **Recommended** |
| Actual plus active pending reservations | Fires earlier; reflects the runtime blocking formula | Pending reservations expire after 10 minutes and may be released without charge; concurrent reservations can inflate the percentage; emails could be sent for peaks that never happen | Reject for alerting; keep for the displayed percentage |
| Also alert on free-credit exhaustion | Covers free-tier tenants | Free credits are an allowance, not a monetary budget; the widget already shows the free-tier 80% nudge; mixing levels complicates dedupe | Defer as a separate level |
| 80% and 100% | More complete | The engine blocks new reservations before actual cost reaches the ceiling, so a cost-based 100% event is effectively unreachable; a "blocked" event would fire below 100% for small budgets because of reservation headroom | Implement 80% only; revisit 100% as a separate "AI blocked" alert |

### Channels and recipients

| Option | Pros | Cons | Decision |
|---|---|---|---|
| Email only | Existing SMTP config and `Notifiable` support; no new table; easy to test with `Notification::fake()`/`Mail::fake()`; low cost | Requires a real `MAIL_MAILER` in production | **Recommended MVP** |
| Email + SMS | Reaches admins who do not read email | SMS costs money; `TalkSasaSmsService` is platform-funded and not wallet-accounted for this use; per-channel retry can duplicate sends without a delivery ledger; `tenants.phone` is often null | Gate off by config; enable only after a per-channel ledger exists |
| Email + database notifications | Persistent in-app history/bell | No `notifications` table or notification UI today; additional migration and frontend work | Out of scope |
| In-app only | Reuses the existing pill | The pill is already there; the gap is specifically that no durable notification exists | Insufficient |

## Recommended design (decisions + rationale)

### D1. Alert on the paid metered budget, using actual charged cost only, at 80%

The event is about the tenant's **paid monthly budget**, not free-credit exhaustion. The threshold is `actual total_cost_kes >= 80% of the effective budget ceiling`.

- Use the same expression as `AiMeteredBillingService.php:42` so the server alert and the widget pill cannot disagree.
- Do **not** include active pending reservations. The displayed `budget_consumed_percent` may be higher because it includes pending (`:39`), but pending reservations are temporary: they expire after 10 minutes (`:155`, `:179`) and are released without charge when finalization is rejected (`:269-274`). Alerting on them would produce false "80% reached" emails for peaks that never become charges.
- Use the effective budget: `tenant->ai_monthly_budget_ceiling_kes` with the `config('ai.pricing.default_budget_ceiling_kes', 2000)` fallback, exactly as `:267` does.
- Free-tier credits are excluded. If product later wants a free-credit nudge, it should be a separate level (for example `free_credits_80`) with its own state field; it is not part of this gap.

### D2. Implement the 80% level only; defer 100%

Only the 80% level is implemented now. The columns are named for that level so a future `alerted_100_at` can be added without ambiguity.

A cost-based 100% alert is not reliable: `reserve()` requires room for the maximum possible request cost (`AiMeteredBillingService.php:166-170`), and `finalize()` refuses a charge that would make actual + other pending + cost exceed the budget (`:269-274`). Actual spend therefore tends to stop below the ceiling, and for small budgets the tenant can be blocked well below 100% actual. A future 100% alert should be defined as "AI was blocked" and needs product sign-off on reservation headroom; it is not a simple second threshold on `total_cost_kes`. Dedupe for the implemented level is inherently per tenant + month + level because the state lives on the unique `(tenant_id, month_key)` usage row.

### D3. Store alert state on the monthly usage row and commit it atomically with the charge

Add two nullable columns to `ai_tenant_monthly_usage`:

- `alerted_80_at` — when the 80% alert was claimed for this tenant/month.
- `alerted_80_budget_kes` — the effective budget at the time the alert was claimed. This is used for support, stale-event checks, and the budget-increase reset rule.

In `finalize()`, after the cost is validated and `total_cost_kes` is incremented, evaluate the threshold **before the single `$usage->save()`** (`:285`). If the threshold is reached, `alerted_80_at` is null, alerts are enabled, and the budget is positive, set both fields on the same model instance. The usage increment and the alert claim then commit in one `UPDATE` while the usage row is locked (`:218-222`). Two concurrent `finalize()` calls for the same tenant are already serialized by the tenant lock (`:202`) and the usage-row lock; the first sets the timestamp, and the second sees it and does nothing.

Rejected alternatives:

- A cache lock is not transactional and can be evicted; a rollback could leave the lock set and suppress the real alert.
- A separate `ai_billing_alerts` table is better for multi-level/multi-channel audit, but it still needs the same transaction and unique handling and adds a model/join for a single-level, mail-only MVP. It is the recommended upgrade path when 100%/SMS is approved.

### D4. Trigger only in `finalize()`, not in `reserve()`, settings, or a scheduled scan

- `finalize()` is the only place actual metered cost increases (`:276-285`). It is the authoritative crossing point.
- `reserve()` must not alert: reservations are not charges, and a reservation can be rejected or released without cost. Alerting there would use pending amounts, contrary to D1.
- `updateTenantSettings()` must not send an alert on a budget decrease: the admin performing the change already sees the new `billing_status` in the response (`AIController.php:114-117`), and requirement 7 says not to re-alert when the budget decreases if the tenant was already alerted.
- No daily scheduled command is needed for normal operation. Every new charge goes through `finalize()`, and the queue retries notification jobs. A one-off backfill command is optional for tenants who were already above 80% at deployment and then became blocked before another successful charge; it is not scheduled.

### D5. Dispatch only after the outermost transaction commits, with failure isolation

`finalize()` is called inside outer transactions for chat and stream (`AIController.php:172-205`, `:302-334`). The alert dispatch must therefore be deferred to the outermost commit.

- Register the dispatch with the database connection's after-commit mechanism, not with a plain `event()` call inside the transaction. This ensures a later assistant-message persistence failure rolls back usage without sending an alert.
- The after-commit callback wraps the event dispatch in a `try/catch`, logs any queue-push failure to `platform_licensing_ai_billing`, and does not rethrow. A notification problem must never turn a successful AI response into an error or roll back usage.
- The listener is queued (database queue) and therefore runs in a worker in production, isolated from the request. In the test environment `QUEUE_CONNECTION=sync` makes it run inline, so tests must use fakes and a non-`RefreshDatabase` transaction strategy (see Testing plan).
- `config/queue.php:44` sets `after_commit` to `false`, so relying on the queue's default would allow a worker to pick up the job before the charge commits. The explicit after-commit dispatch is required.

### D6. Recipients and channels: active owner/admin emails plus the tenant contact email; mail only by default

Recipients are resolved at listener execution time, not when the event is created:

1. Active `tenant_users` rows for the tenant with role `owner` or `admin` and status `active`, joined to their users.
2. The tenant's `email` (`tenants.email`), as a workspace-level contact/fallback.
3. Normalize to lowercase, trim, validate the address, and deduplicate case-insensitively.
4. Exclude invalid/empty addresses and suspended memberships. If no recipient remains, log a warning and return without throwing.

Why owner/admin: those are exactly the roles authorized to change AI settings (`AIController.php:95-103`), so they are the people who can act on the warning. The `billing` role is a possible future addition but is not authorized to change the budget today.

Why include `tenants.email`: it is captured at registration (`TenantRegistrationService` writes it) and may be the only workspace contact if no owner/admin user has an email. If it duplicates an owner email, deduplication prevents a second message.

Channel scope:

- **Mail** is the only default channel. The notification uses Laravel's `mail` channel so `Notification::fake()`/`Mail::fake()` work and the configured SMTP transport is used.
- **SMS** is disabled by default behind `AI_BUDGET_ALERTS_SMS=false`. The existing `TalkSasaSmsService` is a direct platform-funded send, while `SendSmsJob` is coupled to `SmsRequest` and tenant wallet accounting. Enabling SMS without per-channel delivery state would risk duplicate SMS on retry. Treat it as a later extension, not part of this gap.
- **In-app** already exists as the widget pill/banner derived from `billing_status.warning_80_percent` (`ElaraChatWidget.vue:357-361`). A persistent notification centre would require a `notifications` migration and UI; it is out of scope.
- A durable `ai_billing_alerts` table is not needed for a single mail channel. Its delivery state would only become necessary when multiple channels or a 100% level are added.

### D7. Listener behaviour and idempotency

`SendAiUsageAlertNotification` is a queued listener with bounded retries and backoff, following the existing `SendSmsJob` pattern (`$tries = 3`; a backoff array such as 60s/300s). On execution it:

1. Reloads the tenant; skips with a log if the tenant is missing, not active/trial, metering is disabled, or the budget is non-positive.
2. Reloads the month's usage row and recomputes the current actual percentage. If the tenant is now below 80% (for example the budget was increased after the event was queued), it logs and skips. If the budget changed but the tenant is still at/above 80%, it sends using the **current** values, not the event snapshot, so the email is not stale.
3. Resolves the recipient list as in D6.
4. Sends one notification per unique email address, catching failures per recipient so one bad address does not block the rest. It logs the count of sent/failed recipients without logging full email addresses.
5. If every send failed, throws so the queue retries the job; if at least one succeeded, it logs the partial failure and does not throw, avoiding duplicate emails to the recipients who already received one. This is at-least-once delivery; a rare duplicate is acceptable for an operational alert, and the alternative (per-recipient jobs/ledger) is more machinery than this gap needs.
6. Implements a `failed()` hook that logs the terminal failure to `platform_licensing_ai_billing` with the tenant/month/level, so operators can see it in `failed_jobs` plus the dedicated log.

The listener does not mutate billing data. It must not reset `alerted_80_at`; that state was claimed atomically in `finalize()`.

### D8. Mid-month budget changes

`updateTenantSettings()` currently updates the tenant without a transaction (`AIController.php:112`). Change it to:

1. Open a transaction and lock the tenant row (same lock order as `finalize()`: tenant first, then usage).
2. Capture the old effective budget before the update.
3. Persist the validated settings.
4. If the budget was supplied and the new budget is **greater** than the old budget:
   - Load the current month's usage row with a lock.
   - If `alerted_80_at` is not null and current actual spend is **below** 80% of the new budget, clear `alerted_80_at` and `alerted_80_budget_kes`. A genuine future crossing can then alert again.
   - If current actual spend is still at/above 80% of the new budget, keep the state. The tenant was already alerted this month; clearing it would trigger a duplicate on the next charge.
5. If the budget **decreases**, never clear the state and never send an email. The admin initiated the change; requirement 7 applies.
6. If the budget is unchanged, or the request only changes free credits/metering, do not touch alert state. Month rollover creates a new usage row with null alert fields naturally.

The tenant-row lock is necessary to serialize this change with `finalize()`; without it, a concurrent budget change could make the alert decision use a stale ceiling.

### D9. Edge-case rules

- **Budget = 0:** skip the alert. The percentage is undefined, and metered requests are already blocked by `reserve()`; no charged cost should occur. If the budget later increases, the reset rule in D8 applies.
- **Metering disabled:** skip. `finalize()` releases the reservation without cost (`:238-250`), so there is nothing to alert about. A queued listener also re-checks this flag.
- **Free-tier-only tenant:** skip. Free-tier finalization returns before cost (`:224-236`). The free-tier 80% warning remains a widget-only nudge in this gap.
- **No email recipients:** log a warning to the dedicated channel and return. Do not throw; retrying cannot create recipients. The alert state remains claimed so the tenant is not repeatedly queued.
- **Suspended membership:** excluded. Only active owner/admin memberships are recipients.
- **Suspended/cancelled tenant:** the listener skips with a log; usage is normally not finalized when the licence is inactive, and an alert is not actionable for a suspended workspace.
- **Duplicate email (tenant email equals owner email):** deduplicated case-insensitively.
- **Invalid email:** filtered out; logged as a skipped recipient, without exposing the full address.
- **Budget increase after the event was queued:** listener recomputes and skips if the tenant is now below 80%.
- **Budget decrease with no prior alert:** no email is sent by settings. If a later successful metered charge reaches 80% of the new lower budget, `finalize()` alerts normally; if the tenant is blocked before any further charge, no alert is sent. This is intentional: the admin made the change and saw the result.
- **Transaction rollback after the charge:** the after-commit callback is discarded, so no alert is sent.
- **Queue push failure:** caught and logged; the charge remains committed and the AI response is unaffected.
- **Mail/SMTP failure:** the queued listener retries; terminal failure is visible in `failed_jobs` and the dedicated log.
- **Two concurrent `finalize()` calls:** serialized by tenant and usage row locks; the first claims the state, the second sees it and does not emit a second event.
- **Deployment with tenants already above 80%:** their next successful metered finalize claims the state and sends. Tenants already blocked before deployment receive no email unless the optional one-off backfill is run.
- **Month rollover:** the new month's usage row starts with null alert state. A late queued alert from the previous month still runs; include the month label in the email so it is not mistaken for the current month, and log/skip if it is more than one month old.
- **Invoicing (`is_invoiced`) changes:** do not reset alert state. The budget is a calendar-month concept even when invoice cycles split the month.
- **Free-credit or metering changes:** do not reset budget alert state; only a budget increase can reset it under D8.

### D10. API compatibility

`getBillingStatus()` must keep all existing keys and semantics; only additive changes are allowed. Optionally add `metered.warning_80_notified_at` (ISO-8601 string or null) sourced from `alerted_80_at` so support and the widget can distinguish "the server has already claimed/queued the alert" from "the UI pill is showing". The widget does not need to change; unknown fields are ignored. Do not remove or rename `warning_80_percent`, `budget_consumed_percent`, or `budget_exceeded`.

## Data model / migration

### New columns on `ai_tenant_monthly_usage`

| Column | Type | Null | Default | Purpose |
|---|---|---|---|---|
| `alerted_80_at` | timestamp | yes | null | When the 80% alert was claimed for this tenant/month. Null means "not yet alerted this month". |
| `alerted_80_budget_kes` | decimal(10,2) | yes | null | Effective budget at the time the alert was claimed; supports support/debugging, stale-event checks, and the increase-reset rule. |

- Migration: `database/migrations/2026_12_07_000001_add_ai_budget_alert_state_to_ai_tenant_monthly_usage_table.php`.
- `up()` adds both nullable columns; `down()` drops them in reverse order.
- No index is required: lookups are by the existing unique `(tenant_id, month_key)` row.
- No backfill. Existing rows are null, which means the next successful metered finalize above 80% will alert (or the optional backfill command can do it for blocked tenants).
- `app/Models/AiTenantMonthlyUsage.php`: add both names to `$fillable`; cast `alerted_80_at` to `datetime` and `alerted_80_budget_kes` to `float` (matching the existing `total_cost_kes` float cast).
- Do not add a new table for this gap. If a future change adds 100% and/or SMS, migrate to an `ai_billing_alerts` table with `(tenant_id, month_key, level, cycle)` uniqueness and per-channel delivery state; the usage-row fields can then be backfilled and retired.

### Why not a separate alert table now

The usage row is already unique per tenant/month, is already locked during the charge, and is the natural place for "has this month's 80% alert been claimed". Adding a table would require an extra insert inside the same transaction, an extra model, and a join for the listener, while still not providing per-channel delivery state. The table becomes justified only when the feature grows beyond one level and one channel.

## Implementation steps (ordered, WHAT not code)

1. **Create the additive migration.**
   Add `alerted_80_at` and `alerted_80_budget_kes` to `ai_tenant_monthly_usage` as described above. Verify `migrate` and `migrate:rollback` on the project database. Do not modify existing columns or the unique key.

2. **Update the usage model.**
   Add both fields to `AiTenantMonthlyUsage::$fillable` and `$casts`. Confirm existing tests that create usage rows still pass with the new nullable fields.

3. **Add alert configuration.**
   In `config/ai.php`, add an `alerts` block with:
   - `enabled` (default true, env `AI_BUDGET_ALERTS_ENABLED`);
   - `mail` (default true, env `AI_BUDGET_ALERTS_MAIL`);
   - `sms` (default false, env `AI_BUDGET_ALERTS_SMS`).
   Keep the threshold at 80 in code for this gap so the column name remains accurate. Add the keys to `.env.example` with comments. Ensure booleans are cast correctly and document that `config:cache` is required after changes.

4. **Add the domain event.**
   Create `app/Events/AiUsageThresholdReached.php` carrying scalars only: tenant ID, month key, threshold percent (80.0), charged KES at crossing, effective budget KES, and the crossing timestamp. Do not serialize Eloquent models. The event is a plain object; the listener is the queued unit.

5. **Add the mail notification.**
   Create `app/Notifications/AiBudgetAlertNotification.php` using Laravel's `mail` channel. It should include the workspace name, the usage month, actual charged KES, budget KES, actual percentage, and the reset date, and should link to the dashboard (there is no dedicated AI billing settings page yet). Keep the content operational, avoid tokens/API details, and do not include full recipient lists. A `MailMessage` is sufficient; a branded Blade/Markdown view is optional if brand parity with the password-reset email is required.

6. **Add the queued listener.**
   Create `app/Listeners/SendAiUsageAlertNotification.php` implementing `ShouldQueue`, with bounded tries and backoff. It should resolve recipients, re-check tenant/metering/budget/current percentage, send one notification per unique email, isolate per-recipient failures, log to `platform_licensing_ai_billing`, and implement a terminal `failed()` log. Do not let it mutate billing state. Laravel 12 auto-discovers listeners in `app/Listeners`; no `EventServiceProvider` registration is needed, but refresh any event cache used in deployment.

7. **Extract a shared threshold check.**
   Add a private helper in `AiMeteredBillingService` that answers "is actual cost at or above the 80% budget warning?" and use it in both `getBillingStatus()` (replacing the inline expression at line 42 without changing its semantics) and `finalize()`. This prevents the API flag and the email trigger from drifting. The helper must return false for a non-positive budget and must use the same effective budget fallback.

8. **Integrate the crossing into `finalize()`.**
   In the metered branch, after the cost validation and after `total_cost_kes` is incremented:
   - If alerts are enabled, the budget is positive, the shared threshold check is true, and `alerted_80_at` is null, set `alerted_80_at` and `alerted_80_budget_kes` on the usage model before the existing single `save()`.
   - After the save/completion, register an after-commit callback that dispatches the event inside a `try/catch`; log and swallow failures.
   - Do not change the method's return array, cost calculation, reservation handling, or logging of finalized usage.
   - Confirm the free-tier and metering-disabled early returns cannot reach the alert block.
   - Keep the tenant-then-usage lock order; do not introduce a second lock or a nested transaction.

9. **Make settings changes transactional and reset-aware.**
   In `AIController::updateTenantSettings()`, wrap the update in a transaction with a tenant row lock. Compare old and new effective budgets. On a strict increase, conditionally clear the current month's alert fields only when actual spend is below 80% of the new budget (D8). On a decrease or unchanged budget, leave the state alone and never send an email. Preserve the existing owner/admin authorization, validation, multiplier prohibition, and response shape.

10. **Optionally expose the claim timestamp.**
    Add `metered.warning_80_notified_at` to `getBillingStatus()` as an additive field. Keep all existing keys unchanged. If the field is not wanted, skip this step; the alert still works.

11. **Add structured logging.**
    Log to `platform_licensing_ai_billing` when the state is claimed (tenant, month, actual KES, budget KES, percent), when the event is dispatched, when the listener skips (reason), when recipients are resolved (count only, no full addresses), and when delivery fails. Do not log full email addresses; mask them if a specific failure must be identified.

12. **Write the tests.**
    Implement the unit, feature, regression, failure-injection, and concurrency coverage in the Testing plan. Use `DatabaseMigrations` for tests that assert after-commit dispatch; use `Notification::fake()`/`Queue::fake()`/`Event::fake()` appropriately. Confirm the existing `AiMeteredBillingTest` still passes.

13. **Update documentation.**
    After implementation, update `docs/technical/08-decisions/roadmap_next_steps.md:482-485` to mark gap 15 implemented, naming the event, listener, columns, and tests. Update `docs/product/01-guides/elara-ai-billing.md` ("Reading Your Usage") to state that active owners/admins and the workspace contact receive an email at 80% of the paid budget, and that the 80% pill remains the in-app indicator. If the optional backfill command is added, document it in `docs/technical/06-operations/console-commands.md` with its dry-run default and safety notes. Do not edit `docs/.vitepress/dist`.

14. **Roll out safely.**
    Deploy the additive migration first (old code ignores the columns), then the config/event/listener/notification code, then clear/rebuild config and event caches. Ensure a queue worker is running and `MAIL_MAILER` is a real transport. Verify on staging with a controlled tenant just below 80%, then monitor `failed_jobs` and the dedicated log. The widget response remains backward compatible throughout.

15. **Optional one-off backfill.**
    If operations needs to notify tenants who were already above 80% at deployment (and may now be blocked), add a non-scheduled command such as `ai:notify-budget-alerts` with `--month=YYYY-MM`, dry-run by default and `--apply` to write state and dispatch. It must reuse the same helper/listener path, be idempotent against `alerted_80_at`, and log skipped rows. Do not schedule it unless a later decision explicitly accepts a daily reconciliation job.

## Edge cases

| Edge case | Expected behaviour | Reason |
|---|---|---|
| Budget is 0 or negative | No alert; no percentage division | Metered requests are blocked; there is no meaningful 80% point |
| Metering disabled | No alert; reservation released without charge | `finalize()` returns before cost (`AiMeteredBillingService.php:238-250`) |
| Tenant still on free tier | No budget alert; free-tier pill remains | Free-tier branch returns before cost (`:224-236`) |
| Free credits changed mid-month | No budget alert reset | Free credits are a separate allowance; only budget increases reset the budget state |
| Budget increased mid-month | Clear state only if current spend is below 80% of the new budget | Allows a genuine future crossing; avoids an immediate duplicate when still above 80% |
| Budget decreased mid-month | Do not clear state; do not send | Requirement 7 and admin-initiated change |
| Budget set to 0 then raised | State was untouched or reset by the increase; next charge can alert | No charge occurred while budget was 0 |
| No owner/admin users | Fall back to `tenants.email`; if none, log and return | Retrying cannot create recipients |
| `tenants.email` equals an owner email | One email after deduplication | Avoid duplicate messages |
| Suspended owner/admin | Excluded | `tenant_users.status` is active/suspended |
| Suspended/cancelled tenant | Listener logs and skips | Alert is not actionable; usage is normally blocked by licence checks |
| Invalid email address | Filtered and logged (masked) | Do not fail the whole alert for one bad address |
| Two finalize calls race | One state claim, one event | Tenant/usage row locks plus null check in the same update |
| Outer transaction rolls back | No event | After-commit callback is discarded |
| Queue push fails | Charge/usage remain committed; error logged | Notification failure must not fail the AI request |
| Mail send fails | Queue retries; terminal failure in `failed_jobs` and log | Isolated from the request |
| Listener runs after budget increase | Recompute; skip if below 80%, otherwise send current values | Avoid stale alerts |
| Listener runs after month rollover | Send with explicit month label, or skip if too old | Avoid confusing last month's alert with this month |
| Tenant deleted before listener | Log and skip | FK cascade removes usage; no recipient |
| Invoice status changes | Do not reset alert state | Budget is monthly, not invoice-cycle-based |
| Deployment with existing >80% usage | Next successful finalize alerts; optional backfill for blocked tenants | No historical event exists |

## Testing plan

### Unit tests

- Shared threshold helper: 79.99%, exactly 80%, 80.01%, budget 0, negative budget, null budget fallback, free-tier flag behavior.
- Event payload: scalar tenant/month/threshold/amount/budget fields; no Eloquent model serialization.
- Notification content: subject and body include workspace, month, actual KES, budget KES, percent, and reset date; no sensitive data.
- Recipient resolution (extract to a small testable method or test through the listener): active owner/admin only, suspended excluded, tenant email fallback, case-insensitive dedupe, invalid address filtered, empty list handled.
- Listener stale checks: tenant missing, suspended tenant, metering disabled, budget 0, usage missing, current percent below 80% after a budget increase.

### Feature tests

Use `DatabaseMigrations` for tests that assert after-commit dispatch. Use `RefreshDatabase` only for tests that assert persisted columns or billing-status output and do not rely on after-commit callbacks.

- **Crossing sends once:** tenant with budget 2000, metering enabled, no free credits, usage just below 1600; finalize a metered reservation that pushes actual over 1600. Assert `alerted_80_at` is set and `alerted_80_budget_kes` equals 2000. Then assert one dispatch signal, using either `Event::fake()` (assert one `AiUsageThresholdReached`) or `Queue::fake()` (assert one `SendAiUsageAlertNotification`), but not both in the same test because faking the event prevents the listener from being queued. Test the listener separately with `Notification::fake()` and a direct call or a sync-queue end-to-end test.
- **No double send:** finalize a second reservation in the same month. Assert no second event/job and the timestamp is unchanged.
- **Below threshold:** finalize usage that stays below 80%. Assert no event and null state.
- **Free tier:** finalize a free-tier reservation at 19/20 credits. Assert no event and null budget-alert state.
- **Metering disabled:** finalize with metering off. Assert reservation released, no cost, no event.
- **Budget zero:** tenant budget 0; assert no event and no division/exception.
- **No recipients:** no owner/admin users and null tenant email; assert no exception, state claimed, warning logged.
- **Suspended user excluded:** one active owner and one suspended admin; assert only the owner receives the notification.
- **Tenant email added:** owner email plus a distinct `tenants.email`; assert two unique notifications. When they match, assert one.
- **Budget increase reset:** pre-set `alerted_80_at` and `alerted_80_budget_kes` at 2000 with spend 1700 (85%); PATCH budget to 2500; assert state cleared because 1700 < 2000 (80% of 2500). Then finalize across 2000 and assert a new event.
- **Budget increase while still above 80%:** spend 1700, budget from 2000 to 2100; assert state is retained (1700 >= 1680) and no immediate email.
- **Budget decrease does not reset:** pre-set state, lower budget; assert state retained and no email.
- **Outer transaction rollback:** call `finalize()` inside a transaction that throws after finalize; assert usage unchanged and no event. Use `DatabaseMigrations`.
- **Notification failure isolation:** bind/mock the mailer or notification dispatcher to throw; assert `finalize()` still returns success, usage is committed, and the failure is logged. In sync-queue tests, the after-commit catch must prevent propagation.
- **Billing status regression:** existing `AiMeteredBillingTest` assertions for `tier`, `free_tier`, `metered`, `can_prompt`, and `budget_exceeded` still pass; if `warning_80_notified_at` is added, assert it is null before and set after.

### Mail/SMS fakes

- Use `Notification::fake()` to assert one notification per unique email and no notification for skipped cases. If a Mailable is used instead, use `Mail::fake()->assertSent`.
- `MAIL_MAILER=array` in `phpunit.xml` means even non-faked sends do not leave the process.
- SMS is off by default; do not add SMS assertions unless the optional channel is implemented. If it is, use `Http::fake()` and assert no send when `AI_BUDGET_ALERTS_SMS=false`.

### Concurrency and manual verification

- In-process deterministic test: two reservations for the same tenant/month, finalize sequentially; assert one event. This proves dedupe but not a true race.
- Staging/production-like test: two parallel requests (or two worker processes) finalizing different reservations for the same tenant at the 80% boundary against MySQL; assert one `alerted_80_at`, one email, and no duplicate `jobs` entries. SQLite/RefreshDatabase cannot represent this faithfully.
- Manual staging: configure a real SMTP sink, set a tenant just below 80%, send a metered request, confirm the email, the `alerted_80_at` timestamp, the dedicated log line, and the widget pill. Then send another request and confirm no second email.
- Failure drills: stop the queue worker and confirm the job remains in `jobs`; force an SMTP failure and confirm retry/`failed_jobs`; simulate a budget increase before the worker runs and confirm the listener skips.

## Operational notes (queue, config, docs, rollout)

### Config and environment

- `config/ai.php` gains the `alerts` block described in step 3.
- `.env.example` should document `AI_BUDGET_ALERTS_ENABLED`, `AI_BUDGET_ALERTS_MAIL`, and `AI_BUDGET_ALERTS_SMS`. Keep SMS false by default.
- `MAIL_MAILER` must be a real transport in production. `config/mail.php:17` defaults to `log`; `.env.example` also defaults to `log`. If production inherits `log`, the alert is only written to the log and no email is delivered. Verify `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, credentials, and `MAIL_FROM_ADDRESS`.
- After changing config or adding listeners, run `php artisan config:clear`/`config:cache` and `php artisan event:clear`/`event:cache` if the deployment uses event caching. In the current repository there is no cached event file in `bootstrap/cache`, but deployment tooling may add one.

### Queue worker

- The listener uses the default queue on the `database` connection (`config/queue.php:16`). A supervised worker is required in production. Without one, jobs accumulate in the `jobs` table and no email is sent.
- Suggested worker flags: `--queue=default --tries=3 --timeout=30` with the listener's own backoff. Do not create a separate queue name unless operations chooses to isolate notification traffic; a new queue requires an additional worker.
- The existing `SendSmsJob` already implies a worker is part of the deployment. Document the alert's dependence on it in the runbook.
- In local/testing, `QUEUE_CONNECTION=sync` means the listener runs inline; this is not a production configuration.

### Logging and monitoring

- All alert lifecycle logs go to `platform_licensing_ai_billing` (`config/logging.php:75-83`), not the default channel.
- Log: claim/skip reason, event dispatch, recipient count, per-recipient failure (masked), and terminal job failure.
- Monitor `failed_jobs` for `SendAiUsageAlertNotification` and the dedicated log for `AI_BUDGET_ALERT` entries.
- A useful operational query is: tenants with metered usage at/above 80% of the effective budget, `alerted_80_at` null, active/trial status. This is the backfill candidate set.

### Migration, rollback, and deployment order

- The migration is additive and nullable; it is safe to run before the new code.
- Deploy order: migrate, deploy code/config, clear/rebuild caches, confirm worker and mail transport, then run a controlled staging verification.
- Rollback: drain or pause the queue before rolling back code so queued listeners do not reference removed classes. Roll back the code first, then the migration if the columns must be removed. The columns are harmless if left in place during a code rollback.
- No data backfill is required for correctness. The optional backfill command is the only historical-notification path.

### Documentation updates

- `docs/technical/08-decisions/roadmap_next_steps.md:482-485` — mark gap 15 implemented after code and tests land; record the event, listener, columns, and the explicit 80%-only/actual-cost-only decision.
- `docs/product/01-guides/elara-ai-billing.md` — add a short "Email alerts" note under "Reading Your Usage": active owners/admins and the workspace contact receive an email when actual paid usage reaches 80% of the monthly limit; the pill remains the in-app indicator; SMS is not part of the default channel set.
- `docs/technical/06-operations/console-commands.md` — only if the optional `ai:notify-budget-alerts` command is added. Document dry-run default, `--apply`, idempotency, and that it is not scheduled.
- Do not edit generated VitePress output under `docs/.vitepress/dist`.

### Rollout checklist

1. Migration applied; columns present.
2. Config keys present; `config:cache` refreshed.
3. Event/listener auto-discovery verified (or event cache rebuilt).
4. Queue worker running; `jobs` table draining.
5. `MAIL_MAILER` is a real transport; a test email from the app succeeds.
6. Staging tenant crosses 80%: exactly one email, `alerted_80_at` set, log line present.
7. Second charge: no second email.
8. Budget increase below 80%: state cleared; next crossing alerts again.
9. Budget decrease: no email and state retained.
10. `failed_jobs` and the dedicated log monitored for the first billing cycle.

### Performance and data impact

- The feature adds two nullable columns and one cheap comparison in the existing metered finalize path. It adds no query on normal requests below the threshold.
- Recipient resolution runs only when an alert is actually queued (at most once per tenant/month), so it does not affect AI request latency in production.
- The event/listener payload is scalar-only and small. No billing math, invoice allocation, rate limits, or reservation behaviour changes.
- Alert state lives with the monthly usage row and follows its retention/invoicing lifecycle. No additional PII is stored in the new columns.

## Open questions

1. **Billing role:** should the `billing` role also receive the email? The recommendation is owner/admin only because those roles can change the budget (`AIController.php:95-103`); adding `billing` is a one-line recipient-role change but is a product decision.
2. **Tenant contact email:** should `tenants.email` always receive the alert, or only when no owner/admin user exists? The recommendation is always, with deduplication; some teams may prefer admins only.
3. **Free-credit 80%:** should free-tier exhaustion also produce an email? The recommendation is no for this gap; it can be a separate level later.
4. **100% / blocked alert:** should there be a second level when ELARA is actually blocked? The recommendation is to defer and define it as a "blocked" event, not a simple 100% cost threshold, because reservation headroom can block below 100% actual.
5. **SMS:** is a platform-funded SMS worth enabling? The recommendation is no until a per-channel delivery ledger exists, because retries can duplicate and the existing SMS job is wallet-coupled.
6. **In-app centre:** is a persistent notification history required, or is the existing widget pill sufficient? A notification centre needs a `notifications` migration and UI, which is outside this gap.
7. **Budget-increase reset nuance:** is the conditional reset (only when spend is below 80% of the new budget) acceptable, or should any increase always clear the state and allow an immediate re-alert on the next charge? The conditional version avoids duplicate-feeling emails.
8. **Backfill:** does rollout need to notify tenants already above 80% (especially those already blocked)? If yes, approve the optional one-off command; otherwise the next successful charge covers active tenants.
