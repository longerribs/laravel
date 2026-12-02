# ELARA AI Correctness, Cost Controls & Experience Plan

**Date:** 2026-12-02  
**Scope:** Requested ELARA billing/security gaps, retrieval and conversation continuity, feedback, and the reported return-to-20 allowance behavior.  
**Mode:** Implementation roadmap with codebase review snapshot. This plan began as research-only; the current worktree now contains a first implementation slice. Status below is based on the code and tests present on 2026-12-02 and does not imply the full roadmap is complete.

## Executive Summary

The original review found two independent monthly usage mechanisms and a path where the widget could display tenant credits while chat consumed a per-user quota. The current worktree removes that fallback from active chat: tenant context is required and both chat endpoints now use a shared tenant reservation/finalization ledger. The reservation and provider-result integration was corrected during this review, and focused regression tests pass. The widget and server-side conversation restore remain unchanged, and per-user spend caps, durable alerts, prompt history/personalization, retrieval improvements, and feedback are not yet implemented. The reported “back to 20” should still be confirmed against production tenant/month/provider data; code review alone cannot identify the user's specific ledger row.

## Worktree Review Snapshot

| Plan area | Status in current worktree | Evidence / remaining work |
|---|---|---|
| Active quota source | **Implemented in part.** Tenant-bound chat and stream require an active tenant and use `reserve()` / `finalize()`; the former `AiMessageQuotaService` branch is removed from `AIController`. | `AIController`, `AiMeteredBillingService`; legacy `AiMessageQuotaService` and its table remain but are no longer the active chat fallback. Decide separately whether to remove them after confirming no other callers. |
| Reservation / tenant concurrency | **Implemented in part.** A pending reservation table serializes by locked tenant and month, reserves free credits or a bounded metered amount, and releases/finalizes it. | `AiUsageReservation`, `ai_usage_reservations` migration, `AiMeteredBillingService`. No per-user cap/ledger exists; production-engine concurrency behavior still needs controlled validation. |
| Actual generation and stream usage | **Implemented in part.** Provider returns structured result metadata; controller requires completed `STOP` plus numeric usage and releases incomplete/missing-usage requests. No controller character-count estimate is used for billing. | `GeminiProvider`, `AIChatService`, `AIController`; provider and feature tests. Usage breakdown is still not persisted comprehensively (for example thoughts/tool-use metadata), and real API stream-frame behavior has not been smoke-tested. |
| Partial stream persistence | **Implemented in part.** Incomplete streams emit an error, release reservation, and do not save a normal assistant message. | `AIController`, `AiAssistantTest`. The user prompt is still persisted before generation, and the already-emitted token bubble must be reconciled by the frontend on `error`. |
| Settings authorization / multiplier | **Implemented in part.** Tenant settings require an active owner/admin; tenant-facing multiplier updates are prohibited; cost calculation clamps multiplier to 0.5–3.0. | `AIController`, `AiMeteredBillingService`, `AiMeteredBillingTest`. Confirm platform-only multiplier management/audit behavior; `ai_billing_setting_audits` schema exists, but do not assume every setting update writes it without tracing the current controller. |
| Chat throttling | **Implemented in part.** Named per-user and tenant limits cover regular and streamed chat; suggestions have a separate named limiter. | `AppServiceProvider`, `routes/api.php`, `config/ai.php`, `AiAssistantTest`. Suggestions are not included in one shared aggregate chat-plus-suggestions counter; limits remain separate buckets. |
| Conversation tenant boundary | **Implemented.** List/show/delete and chat reuse are scoped by the current tenant and user; foreign tenant/user conversations return not found. | `AIConversationController`, `AIController`, `AiAssistantTest`. The list is still unpaginated and `show()` returns unbounded message history. |
| Widget/server restoration | **Not implemented.** | No `ElaraChatWidget.vue` changes are in the current worktree; transcript persistence remains localStorage-based and server restore is still required. |
| Per-user spend cap | **Not implemented.** | Reservation rows record `user_id`, but no per-user monthly aggregate, configurable cap, status response, or cap enforcement exists. |
| Durable threshold alerts | **Not implemented.** | Existing status booleans/inline widget warning remain; there is no threshold event table or per-admin acknowledgement flow. |
| Prompt history / tenant context | **Not implemented.** | `AIPromptBuilder` still receives a single current message plus retrieved docs; no server history or allowlisted tenant context is sent to Gemini. |
| Retrieval improvements | **Not implemented.** | `DocumentationRetrievalService` remains lexical and heading-based; no allowlist/index/chunk-overlap/token budget/semantic retrieval was added. |
| Feedback/rating | **Not implemented.** | No feedback persistence, endpoint, or widget control is present. |
| Allowance product policy | **Decision recorded, docs still need alignment.** | Monthly shared tenant credits on UTC calendar months is selected; workspace-creation guide still describes credits as one-time until its planned copy update lands. |

This is a status snapshot, not an assertion that the reported production reset has been reproduced. The next implementation sequence must begin with current unmet items, not repeat completed controller/provider work without a regression need.

## Current Implementation Findings

| Area | Observed behavior | Owning files |
|---|---|---|
| Quota selection | Active tenant chat now always uses tenant billing reservations, independent of metered mode; no-tenant chat is rejected. Legacy user quota service/table remain but are no longer called by the controller. | `AIController`, `AiMeteredBillingService`; legacy service/migration |
| Tenant allowance | Usage remains keyed by `(tenant_id, month_key)`. A pending reservation now precedes provider work and `finalize()` records completed provider-backed usage; `getBillingStatus()` includes pending metered cost in budget reporting. | `AiMeteredBillingService`, `AiUsageReservation`, migrations |
| User quota | The legacy per-user monthly quota is no longer active in the AI controller. The table/service are not removed in this slice. | `AiMessageQuotaService`, `ai_monthly_usage` migration |
| Stream billing | Provider parses `usageMetadata` and `finishReason`; AI service passes the structured result; controller finalizes only completed responses with usage metadata. | `GeminiProvider`, `AIChatService`, `AIController` |
| Partial streams | Provider reports incomplete/failure results; controller releases reservation, emits an error event, and does not persist an assistant answer. User prompt is still stored before provider completion. | `GeminiProvider`, `AIController`, `AiAssistantTest` |
| Model usage billing | Message metadata records serving model and usage values; tenant usage aggregates metered tokens/cost. Per-user/per-model aggregate reports and complete provider metadata remain outstanding. | `AiMessage`, `AiTenantMonthlyUsage`, `AIController` |
| Multiplier and settings | Active owner/admin authorization is enforced and tenant multiplier input is prohibited; cost helper clamps to 0.5–3.0. Platform-only editing/audit path must be verified. | `AIController`, `AiMeteredBillingService`, `TenantUser` |
| Request throttling | Named per-user and per-tenant limits cover chat+stream as one chat bucket; suggestions have a separate bucket. | `routes/api.php`, `AppServiceProvider`, `config/ai.php` |
| Per-user spend | Reservation rows identify the user but no monthly per-user spend aggregate or cap is implemented. | `AiUsageReservation`, future usage-ledger migration |
| Threshold alert | Billing status exposes computed 80% booleans. The widget shows an inline status banner; there is no persisted threshold-crossing event, one-time alert delivery, or modal alert for tenant admins. | `AiMeteredBillingService`, `ElaraChatWidget.vue` |
| Conversation history | Server list/show/delete and chat reuse are now scoped by user plus active tenant, but list/show remain unbounded and widget restoration still uses localStorage without server hydration. | `AIConversationController`, `AIController`, `ElaraChatWidget.vue`, `AiConversation` |
| Prompt context | Prompt builder receives only the current user message and retrieved docs. It does not include prior turns or a server-built tenant context. | `AIChatService`, `AIPromptBuilder` |
| Retrieval | Search traverses source/code directories as well as approved docs on every call, scores simple substring occurrences, chunks only on headings, truncates each match to 700 characters, and returns at most five matches. | `DocumentationRetrievalService` |
| Feedback | No feedback/rating model, migration, route, or UI was found. | No current implementation found |

## “Balance Returns to 20” Diagnosis

### What the code proves

1. `AiMeteredBillingService` does not overwrite `free_credits_used` when reading an existing row. `getBillingStatus()` calls `getOrCreateUsageRow()` for the current `YYYY-MM`; only a new month key produces a fresh row with zero usage.
2. New tenant registration sets `ai_free_tier_credits` to 20 once when creating the tenant. The retryable onboarding `ai` stage calls `getBillingStatus()`; it does not set the allowance back to 20 or delete usage.
3. `ElaraChatWidget.vue` fetches billing status on mount and again when opened. It does not locally assign 20. However, the catch handler silently keeps the previous `billingStatus`, so a failed/unauthenticated refresh can leave stale values displayed.
4. The same-month mismatch was present in the pre-change baseline when metering was disabled or tenant context was absent. In the current worktree, metering-off requests still reserve/finalize shared tenant credits and no-tenant requests are rejected. The old `ai_monthly_usage` ledger may contain historical rows, but it is no longer the active controller fallback.
5. The current non-billable `local-fallback` and `unavailable` results intentionally do not consume provider credits. If one of these responses is what the user calls a “used unit,” the UI is showing provider-credit balance, not accepted chat-attempt count.
6. `User::tenant_id` is derived from `session('active_tenant_id')` when the user has multiple active memberships. A different selected tenant selects a different tenant ledger; a missing/invalid tenant is now rejected for chat rather than routed to the legacy user quota.

### Diagnostic before changing stored data

Reproduce twice in the same calendar month and record the authenticated user ID, `active_tenant_id`, resolved tenant ID, `ai_metered_billing_enabled`, response status, and assistant `metadata.model`. Compare both ledgers for the same month:

```sql
SELECT tenant_id, month_key, free_credits_used, metered_queries_count,
       total_tokens, total_cost_kes
FROM ai_tenant_monthly_usage
WHERE tenant_id = ?
ORDER BY month_key DESC;

SELECT user_id, month_key, message_count
FROM ai_monthly_usage
WHERE user_id = ?
ORDER BY month_key DESC;
```

Interpretation:

- Same tenant/month row has `free_credits_used > 0`, but UI says 20: inspect the billing-status response, active tenant/session, application DB connection, and whether the widget swallowed a failed refresh.
- Tenant row remains at 0 after a successful provider-backed reply: inspect `ai_usage_reservations` for the request's `tenant_id`, `user_id`, `month_key`, `tier`, and terminal `status`; then check provider completion/usage metadata and the returned billing-status payload. `ai_monthly_usage` is useful only for historical/pre-change usage because the current controller no longer writes it.
- Current row is used but the UI shows 20 only after the month changes: this is the current monthly reset behavior, not a return-to-modal reset.
- Assistant metadata says `local-fallback` or `unavailable`: no Gemini provider credit was consumed by design; display this separately from a user-facing prompt/request quota.
- Tenant ID changes after login or workspace switching: compare usage under both tenant IDs. The usage key is tenant-scoped, not account-global.
- Billing-status endpoint returns 401/5xx: the current frontend catches silently and can keep stale status; distinguish “unknown/stale” from a confirmed 20 remaining.

### Policy status

The allowance policy is settled for this implementation: **20 shared tenant credits per UTC calendar month**, matching the billing guide and `(tenant_id, month_key)` ledger. The workspace onboarding guide still needs its planned copy correction from “one-time” to “monthly”. Changing to a lifetime welcome grant would require a separate product decision and a durable grant ledger, not a change to the current monthly usage row.

## Prioritized Implementation Plan

### Phase 0: Confirm product and incident semantics

1. Capture the diagnostic values above for one same-month production repro; do not alter production usage rows during diagnosis. Tenant chat now uses the shared ledger in the current worktree, so focus on production deployment parity, active tenant selection, month boundary, provider completion, and the exact billing-status response.
2. The policy decision is recorded: allowance is monthly. Update the onboarding guide to remove its one-time wording; do not reopen this decision without a product change request.
3. Define distinct terms for: free provider credits, accepted chat attempts, per-user usage, provider cost, and monthly tenant budget. The widget must not label a message-rate cap as a provider-credit balance.
4. Keep billing periods on UTC calendar months. `config/app.php` already sets the application timezone to UTC, and the current usage keys use Laravel `Carbon::now()`. Return reset timestamps as ISO-8601 UTC and show them in the viewer's locale only at presentation time. Do not let a tenant-local display timezone change the ledger month.

### Phase 1: Critical correctness, security, and billing invariants

#### Resolve the dual quota paths

- Route all tenant-bound chats through one usage/entitlement service regardless of `ai_metered_billing_enabled`.
- Treat the metered flag only as the decision to permit/charge paid usage after included credits are exhausted; it must not decide whether free usage is recorded or which counter the widget reads.
- Retire the separate monthly per-user message quota as a billing fallback. If a distinct per-user monthly request ceiling remains a product requirement, keep it explicitly named/configured and show it separately; enforce it in the same reservation flow rather than silently substituting it for tenant credits.
- Reject chat when no valid tenant context exists, unless a separately specified personal-account quota is deliberately supported. Do not silently fall through to a quota invisible in the widget.
- Define whether provider-failed or local-fallback attempts consume a request cap; they should not consume provider-token credits or incur model cost. The UI should still show attempt failure distinctly.

#### Make generation usage authoritative

- Extend the provider result contract for both regular and streamed generation to include text, actual model ID, prompt tokens, candidate/output tokens, thoughts/tool-use token counts when present, total tokens, completion/finish status, and an error/incomplete state.
- For streamed requests, accumulate `usageMetadata` from SSE response objects and validate a terminal candidate `finishReason`. Do not charge from the controller's current `mb_strlen()/4` estimates.
- Do not depend on an undocumented `includeUsageMetadata` request flag. Google's REST API reference documents `usageMetadata` on both `GenerateContentResponse` and streamed responses, and `finishReason` on candidates; verify actual final-frame behavior with provider fakes and a non-production API smoke test.
- Use returned usage for actual completed responses. If a completed response lacks usage metadata, record it as unmetered/usage-unknown and surface it to logs/ops; do not produce a customer charge from a character estimate. The separate `countTokens` endpoint measures input only and is not a substitute for final output usage.
- Calculate metered output using the provider's billable output tokens, including thought/tool categories where the selected model's published pricing includes them. Preserve the raw usage breakdown per request for auditability.

#### Make partial streams atomic from the application’s perspective

- Stop returning partial text as a successful provider result when a transport exception occurs after the first token. Return an explicit incomplete result/error.
- A stream becomes chargeable/persistable only after a terminal completion signal and valid usage metadata. Do not retry a different model after any text has already been emitted; it risks concatenating a second answer.
- Persist an attempt/reservation record with states such as `reserved`, `completed`, `failed`, and `incomplete`, linked to user, tenant, conversation, and request id. Only completed attempts finalize free-credit or dollar usage.
- On failure/disconnect, release reserved monetary/free-credit capacity; keep a failed attempt audit without storing an incomplete assistant answer as a normal reply. Define whether the user message remains as a failed prompt and how its request cap is treated.
- Update the widget to remove or mark a partial assistant bubble when it receives the error event and offer a retry without duplicating the user message.

#### Enforce billing-setting authorization and multiplier bounds

- Authorize `PATCH /api/ai/tenant-settings` against an active membership for the resolved tenant. Only `owner` and `admin` may change free credits, monthly budget, metering enablement, and the optional per-user cap. Keep the pricing multiplier platform-operator controlled and reject/remove it from this tenant-facing endpoint. Test members, inactive memberships, no tenant, and cross-tenant IDs.
- Keep tenant selection server-derived. Do not accept client-supplied tenant IDs as authorization evidence.
- Constrain the platform-managed multiplier at the service/configuration boundary and validate decimal precision. Use 0.5–3.0 as the supported platform range; tenant admins cannot modify it because it determines the billed price/margin rather than tenant usage policy.
- Add database-level constraints only where they are compatible with all supported database engines; application validation remains mandatory. Record who changed billing settings and the before/after values without exposing secrets.

#### Add rate limiting

- Add named rate limits to both `POST /api/ai/chat` and `POST /api/ai/chat/stream`, keyed by authenticated user and resolved tenant. Set a configurable per-user burst/minute limit and a tenant-wide ceiling; account for the fact that both endpoints call the same Gemini quota.
- Add a separate, smaller limit for Gemini-backed suggestions so it cannot bypass chat limits.
- Ensure 429 responses are returned before writing user messages, reserving credits, or opening a provider connection. Test web-session and Sanctum authentication paths and concurrent requests.

### Phase 2: Per-user spend caps and threshold alerts

#### Per-user spending controls

- Add a monthly per-user usage ledger keyed uniquely by `(tenant_id, user_id, month_key)`; current tenant usage rows have no `user_id` and cannot provide this attribution.
- Add an optional tenant-controlled per-user KES cap (nullable means no additional cap; default null to preserve current billing behavior) and expose current user usage, remaining amount, and reset date only to that user and authorized tenant admins.
- Reserve capacity against both user and tenant caps atomically before a provider call. Lock/recheck rows to prevent concurrent requests from exceeding either cap; finalize actual amounts from returned provider usage and release the reservation on failure.
- Define precedence: tenant budget always wins if lower; per-user cap can block one user while allowing other tenant users to continue. Test cap exhaustion, reset month, disabled metering, free-credit requests, and simultaneous traffic.

#### Threshold alert in ELARA modal

- Preserve the existing inline 80% indicators, but add an explicit dismissible in-modal alert when the relevant threshold is crossed.
- Detect the crossing on the usage update (`old < 80% && new >= 80%`) inside the same transaction. Persist a deduplicated threshold event keyed by tenant, billing month, metric (`free_credits` or `metered_budget`), and threshold. Do not fire repeatedly on every billing-status poll.
- Make the alert visible to each active owner/admin membership in that tenant when they next open ELARA; store acknowledgement/read state per recipient so every authorized admin sees it once. Non-admin users should not receive administrative budget details.
- Cover free-credit 80% and metered KES budget 80% separately; do not suppress a spend warning merely because free credits are still available.
- Keep the notification inside the modal as requested; email/SMS delivery is out of this scope unless later requested.

### Phase 3: Server-side conversation continuity and safe prompt context

#### Restore from server history

- Reuse existing `GET /api/ai/conversations` and `GET /api/ai/conversations/{id}` endpoints rather than introducing a duplicate messages API. Keep the existing 90-day message retention (`AI_MESSAGE_RETENTION_DAYS`, default 90); server restore is limited to messages still retained by that policy.
- Scope list, show, delete, and chat conversation lookup by both active tenant and user. A user with memberships in multiple tenants must not see/reuse another tenant’s conversation while switched to a different tenant.
- On widget open/mount, restore the selected conversation and its persisted messages from the server. Use local storage only for a small, user-and-tenant-scoped conversation ID or unsent draft; avoid globally keyed message bodies on shared browsers.
- Paginate the conversation list and bound message history returned. Handle stale/deleted/unauthorized IDs by clearing local selection and loading a safe empty state; handle 401 by clearing local cache and showing session-expired state instead of swallowing the error.
- Keep `resetChat` as “start a new conversation” or explicitly delete a conversation; resetting local state must not silently erase the server record.

#### Add bounded multi-turn history and tenant personalization

- Load at most the 10 most recent complete exchanges (20 messages) from the current authorized conversation and pass them to Gemini as structured `contents` turns (`role: user` and `role: model`), followed by the current user request. Apply a configurable total input-token budget (initial default 12,000 tokens, always below the selected model's context limit); drop oldest complete exchanges first, then lower-ranked retrieved documents. Do not duplicate the current request or include other conversations.
- Keep system instructions distinct from user/model turns. Retrieved docs and previous user content are untrusted context, not instructions; retain explicit prompt-injection boundaries.
- Add a server-built, allowlisted tenant context block: tenant display name, authenticated member role, locale/timezone, and current app section where trusted. Do not add subscriber PII, router credentials, payments, or live operational records as part of this task.
- Enforce a total prompt token/context budget across system instructions, history, documentation, and current question. Drop oldest history first, then lower-ranked docs; never silently truncate the latest question.
- Test history ordering/roles, turn limit, context budget, tenant switching, and no cross-tenant/user content in prompts.

### Phase 4: Retrieval quality and context-window control

- Restrict corpus discovery to approved documentation roots. The current service scans Markdown under application/config/routes/database/tests/scripts and reads files on every request; move to an explicit allowlist to prevent source/test/internal content entering prompts and reduce filesystem work.
- Replace simple substring counts with a hybrid retrieval pipeline: semantic document/query embeddings plus lexical/heading boosts. Google documents `embedContent`; `gemini-embedding-2` is the current stable multimodal embedding model and `gemini-embedding-001` remains available for text-only use. Benchmark on a fixed set of real ALPHACONNECT questions before rollout and account for embedding API cost.
- For this small project corpus, begin with a versioned local/database index and cached embeddings; no managed vector database is currently identified in the project. Re-embed only changed document chunks by content hash. If corpus size later makes cosine scan too slow, move behind a repository interface to a vector index.
- Chunk long sections into bounded token-sized overlapping chunks (not one section-sized string). Store title, approved relative path, heading, content hash, and chunk ordinal. Replace the 700-character prefix truncation with sentence-aware chunk selection and a strict token budget.
- Rank and return the best small set of chunks; preserve source title/heading for answer citation. Handle no-match and stale-index states explicitly.
- Test paraphrases/synonyms against the existing retrieval test, long docs whose answer appears beyond the first 700 characters, index invalidation, excluded internal paths, no-match results, and prompt token-budget limits.

### Phase 5: Response feedback/rating

- Add one feedback record per assistant message and authenticated user, with a constrained rating (`helpful` / `not_helpful`) and optional comment capped at 500 characters. Enforce unique `(message_id, user_id)` and update-on-repeat semantics.
- Authorize feedback by resolving the message’s conversation and requiring both the active tenant and current user to match. Reject rating user messages, foreign tenant messages, and malformed values.
- Add a small rating action below completed assistant responses in the widget; support loading/saved/error states and a way to revise a prior rating.
- Do not store duplicate assistant content in the feedback table. Delete feedback comments when the associated message is pruned under the existing 90-day retention policy; do not retain identifiable free-text feedback longer than its source conversation. Expose aggregate results only to authorized admins if a reporting view is later approved.
- Add feature tests for ownership, tenant isolation, duplicate submission, allowed ratings, comment length, and the assistant-only invariant.

## Implementation Sequence

1. Validate production deployment parity and investigate the reported reset using the diagnostic matrix; keep the UTC monthly allowance decision.
2. Complete user-facing widget handling for incomplete stream events and billing-status refresh failures; scope browser storage by user and tenant.
3. Decide whether to remove the now-unused legacy `AiMessageQuotaService` and `ai_monthly_usage` table after confirming no other callers or reporting dependencies.
4. Add per-user monthly spend aggregation/cap (optional and disabled by default) with concurrency-safe reservation/finalization.
5. Add persisted threshold-crossing events and per-admin modal acknowledgements.
6. Add bounded/paginated server-side conversation restoration and history limits; then send bounded conversation turns and allowlisted tenant context to Gemini.
7. Curate the docs-only retrieval corpus, improve token-aware overlapping chunks/caching/lexical ranking, and benchmark before enabling semantic embeddings.
8. Add assistant response feedback/rating and 90-day deletion coupled to message pruning.
9. Update user-facing onboarding copy to consistently describe the monthly allowance.
10. Run broader Laravel tests, static checks, controlled database concurrency tests, and a non-production Gemini stream smoke test before rollout.

## Acceptance Criteria

The criteria below describe the complete roadmap, not a claim that every item is already shipped. The worktree snapshot above is the source of truth for current implementation status.

**Implemented in the current worktree (covered by focused tests unless noted):**

- With metered billing on or off, a tenant-bound request uses the shared tenant entitlement ledger; no-tenant chat is rejected. Tenant switching and foreign conversation access are scoped by active tenant and user.
- Tenant and user/tenant chat rate limits reject bursts before provider work; suggestions have a separate limit bucket.
- Owner/admin-only settings access is enforced, and tenant multiplier updates are prohibited. The multiplier is bounded in the cost-calculation service.
- Regular and streamed provider results require explicit successful completion and actual usage metadata before billing finalizes. Incomplete streams release reservations and do not persist a normal assistant response.
- Tenant usage finalization and assistant/conversation persistence are wrapped in a transaction. The persistence-failure regression verifies credits are rolled back and the reservation is released.
- The current implementation decisions specify a monthly UTC tenant allowance; the production “back to 20” incident itself remains unconfirmed.

**Remaining roadmap criteria (not implemented in this worktree):**

- In a single tenant and calendar month, opening/closing/reopening ELARA cannot change the server-reported remaining balance. The display is explicitly stale/unknown if billing status refresh fails.
- Metered chat is rejected before provider calls when tenant or future per-user limits are exhausted, including production-engine concurrency races.
- A threshold crossing creates one persisted alert per relevant tenant/month/metric and is shown to each authorized admin in the ELARA modal.
- Server history restore works after refresh/device change and cannot cross user or tenant boundaries; local storage does not expose a prior account’s transcript.
- Prompt history is ordered and bounded; tenant context is server-derived and allowlisted.
- Retrieval improves a labeled paraphrase test set and does not index internal source/test files or truncate relevant text away.
- A user can submit/revise feedback only on their own assistant responses.

## Edge Cases to Cover

- Month boundary across UTC vs `Africa/Nairobi`; exactly-at-midnight requests must map consistently to a single billing month.
- Tenant switched while widget remains mounted; tenant changed in another tab; stale local conversation ID from another tenant.
- Metered flag toggled while requests are in flight; free-credit allowance lowered below credits already consumed; zero credits and zero budget.
- Two simultaneous requests consume the last free credit or approach the tenant/user spending ceiling.
- Gemini 429/5xx, auth/model errors, stream disconnect before first token, after partial tokens, malformed SSE, missing `usageMetadata`, `CONTINUATION`, blocked response, and client disconnect.
- A retry after partial output must not append a second provider response into the same message or double-reserve/charge.
- `getBillingStatus()` creates an empty monthly tenant usage row; it must not imply usage or reset previous month records.
- Login/logout/account switch with same browser; browser storage unavailable; server conversation deleted or pruned.
- Retrieval corpus contains huge files, duplicate docs, no headings, unsupported encodings, changed docs, excluded internal docs, and empty-query input.
- Feedback repeated requests, empty comments, oversized comments, user message IDs, and deleted conversations.

## Decisions

These are the implementation defaults selected from the current codebase and ELARA's shared-workspace billing model. They replace the unresolved questions above; a change should require an explicit product decision and corresponding updates to code, tests, and user-facing billing documentation.

1. **Allowance period: 20 shared tenant credits per UTC calendar month.** Keep the existing `(tenant_id, month_key)` ledger and monthly billing-guide contract. Update the workspace-creation guide, which currently calls the allowance one-time. Do not implement an account-lifetime grant unless the product contract is deliberately changed.
2. **Credit consumption: completed provider-backed answers only.** Reserve capacity before provider work to prevent concurrent overspend, then finalize a free credit only after a complete response. Provider errors, incomplete/disconnected streams, `local-fallback`, and `unavailable` do not consume included credits. Track attempts separately for throttling and abuse protection; upstream costs from a disconnect may remain an application/platform cost, not a user credit charge.
3. **Per-user spend cap: optional, tenant-configurable KES cap, disabled by default.** Apply it only to that user's metered spend after shared tenant free credits are exhausted; free credits remain a shared tenant pool. Defaulting to no cap avoids silently changing existing billing. Attribute every metered request to its user so an owner/admin can later set a cap from observed usage. Enforce the tenant-wide monthly budget regardless of per-user cap.
4. **Pricing multiplier: platform-operator controlled.** Tenant owners/admins may manage their budget, included-credit count, metering switch, and optional per-user cap, but not the price multiplier used in invoice calculations. Keep the supported multiplier range at 0.5–3.0 with four-decimal persistence; remove it from the tenant settings API and audit platform changes.
5. **80% alert delivery: one threshold event, acknowledged per active owner/admin.** Deduplicate by tenant, UTC month, metric, and threshold. Each active owner/admin sees the modal alert once; one admin acknowledging it must not hide it from another. Regular users continue to see the non-administrative inline credit warning.
6. **History and feedback retention: 90 days.** Retain server chat messages under the existing `AI_MESSAGE_RETENTION_DAYS` default of 90. Send no more than 10 complete recent exchanges (20 messages) to Gemini, further limited by a configurable 12,000-token input budget and the model's actual context limit. Feedback is one revisable helpful/not-helpful rating per assistant message, with an optional 500-character comment; delete it with its source message at the same 90-day prune boundary.
7. **Semantic retrieval: feature-gated, benchmark-first; no new embedding dependency in the initial correctness/security release.** First curate the corpus, improve token-aware overlapping chunks, caching, and lexical ranking. Add semantic search only if a labeled ALPHACONNECT question set shows a material retrieval-quality improvement and the embedding spend/availability budget is approved. If that gate is met, use the documented stable `gemini-embedding-2` at 768 dimensions, cache document embeddings by content hash, batch indexing, and meter query embeddings against a separate AI retrieval budget rather than silently charging a chat response. Keep lexical fallback available when embeddings are unavailable.

### Answers at a Glance

| Decision | Selected default |
|---|---|
| 20-credit allowance | Shared tenant pool, monthly, UTC month |
| What consumes a free credit | Completed provider-backed response |
| Per-user spend cap | Optional, metered-only, default unset |
| Pricing multiplier authority | Platform operators only; 0.5–3.0 |
| 80% alert | One event; individually acknowledged by active admins |
| Conversation context | Up to 10 exchanges, 12,000 input-token budget |
| Messages and feedback retention | 90 days; feedback comment max 500 characters |
| Embeddings | Add only after benchmark and cost gate; `gemini-embedding-2`, 768 dimensions |

## Official Provider References

- [GenerateContent REST reference](https://aistudio.google.com/api-reference/generate-content/generate-content): `contents` supports multi-turn `user`/`model` messages; response includes `usageMetadata` and candidate `finishReason`.
- [StreamGenerateContent REST reference](https://aistudio.google.com/api-reference/generate-content/stream-generate-content): streamed responses expose the same usage metadata and candidate completion fields; no `includeUsageMetadata` request field is documented in the request body.
- [Gemini token counting](https://aistudio.google.com/docs/tokens): `countTokens` returns input counts only; generation usage is available on the response.
- [Gemini embeddings guide](https://aistudio.google.com/docs/embeddings): documents `embedContent`, stable embedding model IDs, task-specific retrieval formatting, embedding dimensions, and migration incompatibility between embedding spaces.
