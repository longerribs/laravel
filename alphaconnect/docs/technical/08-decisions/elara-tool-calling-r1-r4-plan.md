# ELARA R1–R4 Write Tool Calling — Modular Implementation Plan

**Prerequisite:** [ELARA R0 Tool Calling Plan](./elara-tool-calling-r0-plan.md) (15 read-only tools implemented and approved).

---

## Summary

With the 15 R0 read-only tools in place, ELARA can look up workspace facts, but it cannot safely mutate state because `ToolRunner` hardcodes `risk_tier = 'R0'`, `ToolDefinition` has no risk tier, and there is no proposal/confirmation pipeline. This plan introduces a **modular, reusable write-tool architecture** in five ordered steps: (**0**) `find_expiring_customers` (R0 read) via a shared `HotspotAudienceService` that also powers later campaign previews; (**1**) the `WriteTool` contract, `riskTier` on `ToolDefinition`, `ai_tool_actions` proposal storage, `POST /api/ai/actions/{id}/confirm`, role-based gating, and queued side effects, canaried with `save_insights_targets`; (**2**) R2 reversible admin operations (subscriber notes, support tickets, leads) via extracted domain services; (**3**) R3 money/external-effect operations (single/bulk SMS, batch vouchers, subscription adjustments) with delta previews and hard caps; and (**4**) R4 destructive/provisioning operations behind typed confirmation and off-by-default flags.

---

## 0. Mandatory Prerequisites (Before Any Write Tool)

1. **Eliminate controller `Tenant::first()` / `Tenant::query()->value('id')` fallbacks:**
   - Audit and remove silent tenant fallbacks in `SupportTicketController`, `TechnicianController`, and `VoucherController` (fail with `403`/`409` instead of guessing tenant 1).
2. **Explicitly blocked / out-of-scope endpoints (do not wrap):**
   - `ExpenseController::store` (hardcodes `tenant_id = 1`).
   - `pay_invoice` / `payDemo`, SMS wallet top-up, `awardUnits`, platform invoice payment, `RouterController::simulate`, and `AIController::updateTenantSettings`.

---

## 1. Step 0 — `find_expiring_customers` (R0 Read, 1–2 Days)

**Goal:** Unblock the "who expires in N days?" query without any write machinery, and build the reusable audience query that Step 3's `notify_expiring_customers` will preview.

- **New reusable service:** `app/Services/Hotspot/HotspotAudienceService.php`
  - `expiring(Tenant $tenant, int $windowDays, ?int $siteId = null): array`
  - Combines:
    - PPPoE / subscriber side via `Subscription::scopeExpiringSoon($windowDays)` (tenant-scoped).
    - Hotspot side via `HotspotAccess` (`tenant_id`, `customer_id`, `site_id`, `expires_at` within `[now, now + $windowDays days]`).
  - Deduplicates by `customer_id`, resolves `site_id` ownership when provided (`not_found` on foreign site), and returns:
    - `customers[]`: `id`, `masked_phone` (via `PayloadShaper::redactPhone`), `expiry`, `site_name`, `service_type` (**no raw phone numbers** in the model payload).
    - `counts`: `total`, `pppoe`, `hotspot`.
- **New R0 tool:** `app/Services/AI/Tools/Read/FindExpiringCustomersTool.php`
  - Args: `window_days` (int 1–30, default 3), `site_id` (optional int).
  - Registered in `ToolRegistry` as `phase: 'a'`, `riskTier: 'R0'`.

---

## 2. Step 1 — Proposal → Confirm → Execute Foundation (Gate for All Writes)

**Goal:** Build the reusable write-execution pipeline and canary it with `save_insights_targets` (`InsightsTargetService::saveTargets()`).

### 2.1 Modular Contracts & Risk Tiers

- **`ToolDefinition` (`app/Services/AI/Tools/ToolDefinition.php`):**
  - Add `public string $riskTier = 'R0'` (`R0|R1|R2|R3|R4`).
  - `ToolRunner::recordAudit()` reads `$definition->riskTier` instead of hardcoding `'R0'`.
- **`Contracts/WriteTool.php` (`app/Services/AI/Tools/Contracts/WriteTool.php`):**
  - `definition(): ToolDefinition`
  - `propose(ToolContext $ctx, array $args): ToolProposal` — validates ownership/caps, computes exact before/after delta, returns a human-readable `preview` + `proposed_payload` (no side effects).
  - `execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult` — executes **only** from the stored `$proposedPayload` (never re-reading model-supplied args at confirm time).

### 2.2 Proposal Storage (`ai_tool_actions` — separate mutable table)

Keep `ai_tool_calls` **strictly append-only** (`$timestamps = false`, `created_at` only). Proposals live in a separate `ai_tool_actions` table so `tool_call_id` is nullable (allowing future proactive/scheduled `agent_tasks` without synthetic `ai_tool_calls` rows):

- **New migration:** `create_ai_tool_actions_table`:
  - `id` (PK), `tenant_id` (FK `tenants`, cascade), `user_id` (FK `users`, cascade), `conversation_id` (nullable FK `ai_conversations`, nullOnDelete), `tool_call_id` (nullable FK `ai_tool_calls`, nullOnDelete — action references the call, not vice versa).
  - `tool_name` (`varchar(64)`), `risk_tier` (`char(2)`), `status` (`varchar(16)`, default `'proposed'`: `proposed|confirmed|executed|failed|expired|cancelled`).
  - `proposed_payload` (`json` — store IDs like `customer_id`/`site_id`/`plan_id`/`quantity`; use `encrypted:array` cast if a raw phone number must be stored).
  - `preview` (`json`), `idempotency_key` (`char(36)`, unique).
  - `expires_at` (`timestamp`), `confirmed_at` (`timestamp nullable`), `confirmed_by_user_id` (nullable FK `users`, nullOnDelete — supports R4 second approver), `executed_at` (`timestamp nullable`), `cancelled_at` (`timestamp nullable`).
  - `result` (`json nullable`), `error_code` (`varchar(64) nullable`), `error_message` (`varchar(255) nullable`), `timestamps()`.
  - Indexes: `(tenant_id, status, expires_at)`, `(user_id, status)`, `(conversation_id, status)`.
- **Expiry sweeper:** A scheduled command flips stale `proposed` rows where `expires_at <= now()` to `expired` so dead proposals do not accumulate.
- **Invariant:** Proposals expire (e.g. 10 minutes). Confirming an expired, already-executed, or foreign-user/foreign-tenant action returns `409`/`404` cleanly.

### 2.3 Confirmation Endpoint & Role Matrix

- **Route (`routes/api.php`):** `POST /api/ai/actions/{action}/confirm` and `POST /api/ai/actions/{action}/cancel` behind `auth:sanctum,web`, `license.active`.
- **Controller (`AIActionController`):**
  - Verifies `action.tenant_id === $tenant->id`, `action.user_id === $user->id`, and active `TenantUser` membership.
  - Enforces **Role Matrix** (both at `propose` and `confirm` time):
    - `R0`: all active roles (`owner`, `admin`, `billing`, `network`, `support`, `viewer`).
    - `R1`–`R3`: `owner`, `admin` only.
    - `R4`: `owner` only.
  - Runs inside `DB::transaction()` with `lockForUpdate()` on the action row for single-use idempotency.
- **Queued Side Effects:** External/heavy writes dispatch a queued job and return `status = 'queued'` (never `'sent'`).
- **Canary Tool:** `SaveInsightsTargetsTool` (`R1`), wrapping `InsightsTargetService::saveTargets(Tenant, year, month, targetRevenue, targetSubscribers)`.

---

## 3. Step 2 — R2: Subscriber Notes, Support Tickets, and Leads

Extract inline controller logic into reusable, tenant-scoped domain services first, then wrap each with a thin `WriteTool`:

| Tool | Reusable Service to Extract | Scope / Notes |
|---|---|---|
| `add_subscriber_note` | `CustomerNoteService::add(Tenant, Customer, User, string $note)` | Extract from `CustomerController::storeNote`. |
| `create_ticket`, `reply_ticket`, `assign_ticket`, `update_ticket_status` | `SupportTicketService` | Extract from `SupportTicketController`; requires prerequisite `Tenant::first()` removal. |
| `create_lead`, `update_lead` | `LeadService` | Extract from lead controller CRUD. |

---

## 4. Step 3 — R3: Money & External Effects (Preview + Confirm + Queue + Caps)

Every R3 tool must show exact cost/delta in `propose()`, enforce server-side per-run caps, and dispatch queued jobs on `confirm()`:

| Tool | Missing Piece / Reusable Service | Preview & Cap |
|---|---|---|
| `send_sms` | Wrap `SendSmsJob` | Preview: recipient (masked), segments, units, wallet balance. Cap: 1 recipient. |
| `notify_expiring_customers` | `SmsCampaign` model + `SendSmsCampaignJob` (replaces synchronous `sendBulk` loop) + `HotspotAudienceService` (Step 0) | Preview: recipient count, estimated total units, wallet sufficiency. Cap: `ai.tools.max_sms_recipients` (e.g. 100). |
| `generate_vouchers` | `VoucherGenerationService::generateMany(Tenant, HotspotSite, int $quantity, ...)` + provisioning dispatch | Preview: quantity, site, package. Cap: `ai.tools.max_vouchers_per_run` (e.g. 50). |
| `extend_subscriber_validity`, `change_subscriber_package`, `compensate_subscribers` | Extract subscription math from `CustomerController` into `SubscriptionAdjustmentService` | Preview: exact old/new expiry date and amount delta. |

---

## 5. Step 4 — R4: Destructive & Provisioning (Last)

- **Tools:** `suspend_pppoe`, `reactivate_pppoe`, `terminate_pppoe`, `terminate_pppoe_session`, `delete_voucher`, `delete_subscriber`, `generate_router_script`, `provision_router`.
- **Gates:** `owner` role only, feature-flagged off by default (`ai.tools.r4_enabled=false`), requires typed confirmation (e.g. `confirm_text` matching target username/router name) on `POST /api/ai/actions/{id}/confirm`, never auto-executed.

---

## 6. Edge Cases & Open Questions

- **Edge cases:**
  - User role downgraded or membership suspended between `propose` and `confirm` → re-check `TenantUser` role at `confirm` time → `403`.
  - Wallet balance drops between `propose` and `confirm` for `send_sms` / `notify_expiring_customers` → re-validate balance at `confirm` time → `422` / `insufficient_units`.
  - Double-click on Confirm button → `lockForUpdate()` + `confirmed_at !== null` check returns idempotent existing result without re-dispatching jobs.
- **Retention & Pruning (extend `PruneAiToolCalls` into `ai:prune-tool-data`):**
  - `expired`, `cancelled`, `proposed`: **7 days**
  - `executed`, `failed` (R1–R3): **90 days** (`ai.message_retention_days`)
  - `executed`, `failed` (R4 / financial): **365 days**
- **Open questions:**
  1. ~~Should `ai_tool_actions` be a separate table or columns on `ai_tool_calls`?~~ **Resolved:** Separate `ai_tool_actions` table with nullable `tool_call_id` (preserves append-only `ai_tool_calls`, separates hot indexes, and supports future proactive agents).
  2. What are the exact default caps for `max_sms_recipients` (suggested: 100) and `max_vouchers_per_run` (suggested: 50)?

