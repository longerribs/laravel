# ELARA AI Gemini Model Update Plan

## Summary

Set ELARA's configured default to `gemini-2.5-flash-lite` and use only `gemini-3.5-flash-lite` as its fallback. Keep configuration, persisted conversation defaults, provider request order, metered-billing rates, and model attribution aligned. Google currently limits 2.5 model access to accounts that have actively used them before, so the fallback protects accounts where the requested primary is unavailable.

This plan is based on Google's official model and pricing documentation checked on 2026-12-02. It is not a claim that every account has access to every listed model; deployment credentials and quotas must be verified.

## Recommended Model Order

1. Primary: `gemini-2.5-flash-lite` (stable; Standard paid rates are $0.10 input / $0.40 output per 1M tokens; free API tier is rate-limited and access is restricted to prior users).
2. Fallback: `gemini-3.5-flash-lite` (stable; $0.30 / $2.50; Google's recommended option for new projects).

Keep the explicit stable IDs rather than `gemini-flash-latest`, whose target can change. Do not configure costlier Flash or Hydrogen models as automatic fallbacks.

## Implementation Steps

1. Update `config/services.php` defaults and `.env.example` documentation so `GEMINI_MODEL` is `gemini-2.5-flash-lite` and `GEMINI_FALLBACK_MODELS` contains only `gemini-3.5-flash-lite`. Review deployment environment overrides separately; an existing `GEMINI_MODEL` value takes precedence over the code default.
2. Align every fallback/default in `GeminiProvider` so regular generation and streaming use the same ordered model list. Remove retired or incorrect model strings and keep de-duplication of primary plus fallbacks.
3. Align ELARA's model defaults in `AiConversation`, `AIConversationController`, `AIChatService`, and `AIController`. Avoid creating new conversations with the obsolete `gemini-1.5-flash` default.
4. Ensure usage and billing record the model that actually served a response. Streaming captures the serving model through an optional provider callback; local fallback and unavailable responses keep their own attribution and are not charged at Gemini rates.
5. Replace stale and unused model pricing entries in `config/ai.php` with accurate rates for the primary and sole fallback. Avoid adding rates for models that are not in the automatic fallback chain.
6. Update the outdated ELARA model lifecycle/pricing section in `docs/technical/08-decisions/roadmap_next_steps.md`. Treat `docs/.vitepress/dist/technical/09-working-notes/ELARA AI.html` as generated output; no source Markdown counterpart was found, so do not edit the built HTML directly.
7. Add or adjust focused tests for configuration defaults/order, regular and streamed fallback behavior, model attribution, and per-model metered cost calculations.

## Edge Cases and Risks

- **2.5 access restrictions:** A new or inactive API project may reject `gemini-2.5-flash-lite`; verify the configured account and ensure the first fallback is usable.
- **Free tier versus ELARA credits:** Google's rate-limited free API tier is distinct from ELARA's own free-credit/metered-billing policy. Keep those concepts and their billing behavior separate.
- **Streaming retries:** Do not retry another model after emitting partial answer text to the client, or the user may receive concatenated duplicate content. Fallback should happen only before output has been committed.
- **Actual model tracking:** Streaming returns answer text and reports its serving model through an optional callback. Billing/conversation metadata must not assume the primary model when a fallback served the answer.
- **Provider unavailable/local mode:** These responses must use `unavailable` or `local-fallback` attribution and must not be billed at a Gemini model's rate.
- **Environment precedence:** `.env`, deployment secrets, or cached Laravel configuration may retain the prior model chain after code defaults change.
- **Availability and limits:** Model catalog status does not guarantee access for a particular API key, region, account, or rate limit. Failover and logging must remain useful when all candidates reject a request.
- **Stale conversation rows:** Existing conversation `model` values are historical metadata; decide whether they remain historical or are updated only when a new response is recorded.

## Validation

- Assert the default model is `gemini-2.5-flash-lite` and the fallback list is exactly `gemini-3.5-flash-lite`, without duplicates or `-preview`/`-latest` aliases.
- Fake API responses so the preferred model fails and the next model succeeds; verify both non-streaming and streaming paths use that order.
- Verify streaming does not switch models after sending a partial answer.
- Verify saved conversation/assistant usage metadata identifies the serving model and metered billing uses that model's configured rate.
- Run the focused provider, assistant, and metered-billing tests, then the broader relevant Laravel test suite.
- In a non-production environment, confirm each configured model is listed/usable for the deployment API key before rollout.

## Open Questions

- Is `gemini-2.5-flash-lite` already enabled for the production API key through prior active use? If not, the requested primary will immediately fall through to `gemini-3.5-flash-lite`.
- Should ELARA's internal metered billing represent Google's Standard paid tier even while the API account is using Google's free tier? This is separate from changing the default model and should remain an explicit product decision.

## Official References

- [Gemini models catalog](https://aistudio.google.com/docs/models)
- [Gemini Developer API pricing](https://aistudio.google.com/docs/pricing)
- [Gemini 2.5 Flash-Lite model details](https://aistudio.google.com/docs/models/gemini-2.5-flash-lite)
- [Gemini 3.5 Flash-Lite model details](https://aistudio.google.com/docs/models/gemini-3.5-flash-lite)
