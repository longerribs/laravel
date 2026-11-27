# AI Assistant Quota and Message Retention

**Status:** Implemented

## Scope

The AI chat endpoints enforce a monthly message quota per authenticated user. They also support scheduled pruning of old AI message content. This reference covers those controls; it does not describe the AI provider's availability, model quality, or a tenant-wide quota.

## Monthly message quota

`POST /api/ai/chat` and `POST /api/ai/chat/stream` both use `AiMessageQuotaService` before recording a user message or calling the AI service.

- Default limit: 20 user messages per calendar month.
- Configuration: `AI_MONTHLY_MESSAGE_LIMIT`, mapped by `config/ai.php` as `ai.monthly_message_limit`.
- The service keys usage by `user_id` and `YYYY-MM` in `ai_monthly_usage`; each user's count resets with the next calendar month.
- Usage is incremented transactionally with the user message insert. The usage row is locked while checking/updating the count.
- Existing user messages in the current month are counted when the usage row is first initialized, so the first post-deployment request does not grant an extra month of quota.
- When the limit is reached, chat returns HTTP `429` with the configured limit and reset timestamp. No user message is inserted for the rejected request.
- Assistant replies do not consume quota.

The `ai_monthly_usage` table has a unique `(user_id, month_key)` key and cascades with user deletion. Its migration also adds an index on `ai_messages.created_at` for retention queries. These are application schema migrations; they are applied during deployment, not in response to chat requests.

## Message retention

`ai:prune-messages` deletes `ai_messages` rows older than the configured retention period in batches of 500. It leaves conversation records and monthly usage rows in place.

- Default retention: 90 days.
- Configuration: `AI_MESSAGE_RETENTION_DAYS`, mapped by `config/ai.php` as `ai.message_retention_days`.
- A one-off override is available with `--days=<number>`; the effective retention is clamped to at least one day.
- `--dry-run` reports the number of eligible messages without deleting them.
- Laravel's scheduler runs the command daily at 03:15 as configured in `routes/console.php`.

Before enabling the scheduler in another environment, confirm the scheduler itself is invoked by that environment's task runner. The cleanup permanently removes message content; use `--dry-run` to inspect the eligible count before manual execution.

## Implementation and tests

- `app/Http/Controllers/AIController.php` validates the request, checks conversation ownership, reserves monthly quota, and only then performs chat/stream generation.
- `app/Services/AI/AiMessageQuotaService.php` performs the monthly count and atomic reservation.
- `database/migrations/2026_11_15_000001_create_ai_monthly_usage_table.php` creates quota storage and the retention index.
- `app/Console/Commands/PruneAiMessages.php` implements dry-run and chunked deletion.
- `config/ai.php` contains the defaults and environment-variable mappings.
- `routes/console.php` registers daily pruning.
- `tests/Feature/AiAssistantTest.php` covers quota enforcement for both endpoints, counting existing current-month user messages, and message pruning behavior.

## Limits and operational notes

- The quota is per user, not shared across a tenant; there is no tenant-level cap or administrator quota UI in this implementation.
- The quota is based on accepted user-message records, not tokens, provider cost, assistant response length, or successful provider response. A provider failure after the user message is stored still consumes the message allowance.
- Pruning message rows does not currently decrement or rebuild `ai_monthly_usage`; quota accounting is intended to remain separate from content retention for the current month.
- Conversation metadata and titles remain after their messages are pruned. If conversation-level retention or deletion is required, define that policy separately.
- The monthly usage row is keyed by user, not tenant. User memberships or tenant switches do not reset that user's quota.
