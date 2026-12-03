# AI Assistant Usage, Billing Controls, and Message Retention

**Status:** Implemented (tenant reservation/billing slice, 2026-12-02)

## Scope

This reference covers ELARA AI request limits, tenant usage accounting, provider-result validation, and scheduled pruning of old AI messages. It does not describe AI provider availability, model quality, or end-user pricing policy.

## Tenant usage and billing model

Both `POST /api/ai/chat` and `POST /api/ai/chat/stream` require an active tenant. A request without one is rejected with HTTP `409`.

- Usage is shared by the tenant and keyed by `(tenant_id, month_key)` in `ai_tenant_monthly_usage`.
- The default allowance is 20 free credits per UTC calendar month, controlled by `tenants.ai_free_tier_credits`.
- The metered flag only decides whether paid usage is allowed after the shared free credits are exhausted. Free usage is recorded regardless of the flag.
- `AiMeteredBillingService::reserve()` creates a pending row in `ai_usage_reservations` before provider work. Pending reservations serialize concurrent requests and prevent overspending.
- `finalize()` confirms the charge only after a completed provider response with numeric usage metadata. `release()` cancels the reservation when generation fails or is incomplete.
- Pending reservations expire after 10 minutes and are ignored in new budget checks.
- The monthly budget defaults to KES 2,000 (`tenants.ai_monthly_budget_ceiling_kes`). Pending metered reservations count toward the ceiling.
- The pricing multiplier is clamped to `0.5–3.0` in the cost service and is platform-controlled. The tenant settings endpoint rejects `ai_pricing_multiplier`.

Only completed provider-backed answers consume a free credit or create metered cost. Provider errors, incomplete streams, `local-fallback`, and `unavailable` results do not.

## Authorization and request limits

- Conversation list, show, delete, and chat reuse are scoped by both the authenticated user and the active tenant. Foreign conversations return `404`.
- `PATCH /api/ai/tenant-settings` requires an active `owner` or `admin` membership for the resolved tenant.
- Named rate limits are registered in `AppServiceProvider` and applied in `routes/api.php`:
  - `ai-chat`: 10 requests per minute per user and 120 per minute per tenant.
  - `ai-suggestions`: 5 requests per minute per user and 60 per minute per tenant.
- Limits are configurable through `AI_CHAT_RATE_LIMIT_PER_MINUTE`, `AI_CHAT_TENANT_RATE_LIMIT_PER_MINUTE`, `AI_SUGGESTIONS_RATE_LIMIT_PER_MINUTE`, and `AI_SUGGESTIONS_TENANT_RATE_LIMIT_PER_MINUTE`.
- Chat messages are validated to a maximum of 1,000 characters.

## Provider results and streaming

`GeminiProvider` returns structured result data, including text, serving model, prompt/completion/total tokens, completion state, usage availability, and finish reason.

- Primary model: `gemini-2.5-flash-lite`.
- Fallback model: `gemini-3.5-flash-lite`.
- The fallback is used only before any answer text is committed. A stream never switches models after partial output.
- Streamed usage is taken from provider `usageMetadata`; the controller no longer estimates billing from character counts.
- A stream is finalized only when it reports a completed `STOP` response with numeric usage metadata.
- Incomplete or failed streams emit an `error` event, release the reservation, and do not persist an assistant message. The partial bubble is removed by the widget.
- Assistant metadata records the model that actually served the answer.

## Message retention

`ai:prune-messages` deletes `ai_messages` rows older than the configured retention period in batches of 500. It leaves conversation records and monthly usage rows in place.

- Default retention: 90 days.
- Configuration: `AI_MESSAGE_RETENTION_DAYS`, mapped by `config/ai.php` as `ai.message_retention_days`.
- A one-off override is available with `--days=<number>`; the effective retention is clamped to at least one day.
- `--dry-run` reports the number of eligible messages without deleting them.
- Laravel's scheduler runs the command daily at 03:15 as configured in `routes/console.php`.

Before enabling the scheduler in another environment, confirm the scheduler itself is invoked by that environment's task runner. The cleanup permanently removes message content; use `--dry-run` to inspect the eligible count before manual execution.

## Implementation and tests

- `app/Http/Controllers/AIController.php` validates requests, resolves the active tenant, reserves usage, verifies completed provider usage, and finalizes persistence transactionally.
- `app/Http/Controllers/AIConversationController.php` enforces tenant and user scoping for conversation access.
- `app/Services/AI/AiMeteredBillingService.php` implements reservation, release, finalization, cost calculation, and billing status.
- `app/Models/AiUsageReservation.php` and `database/migrations/2026_12_02_000001_create_ai_billing_reservations_and_audits_tables.php` add reservation and audit storage.
- `app/Services/AI/GeminiProvider.php` handles model order, streaming, usage metadata, and completion state.
- `app/Providers/AppServiceProvider.php` registers the chat and suggestion rate limiters.
- `config/ai.php` and `config/services.php` contain model rates, limits, and model defaults.
- `app/Console/Commands/PruneAiMessages.php` implements dry-run and chunked deletion.
- `routes/console.php` registers daily pruning.
- Feature and unit tests cover tenant isolation, reservation behavior, provider completion, rate limits, model attribution, and pruning.

## Operational notes

- The legacy `AiMessageQuotaService` and `ai_monthly_usage` table are no longer used by the active chat controller. Confirm no reporting dependency before removing them.
- Production concurrency behavior of the reservation ledger should be validated with controlled simultaneous requests.
- The billing month is UTC-based. Do not derive the ledger month from a tenant-local display timezone.
- `getBillingStatus()` creates an empty usage row for the current month. This does not imply usage or reset a previous month.
- Pruning message rows does not rebuild usage accounting. Retention and billing remain separate concerns.
