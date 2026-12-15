# RUN-2026-12-15-MODEL-PROBE

## Question sent

"Reply with the exact token SMOKE-OK, then in one sentence explain what ELARA helps an ISP do."

## Outcome

- `gemini-2.5-flash-lite` (configured primary): **HTTP 404 NOT_FOUND**.
  - Provider message: "This model models/gemini-2.5-flash-lite is no longer available to new users. Please update your code to use models/gemini-3.5-flash-lite..."
- `gemini-3.5-flash-lite` (configured fallback): **HTTP 200**.
  - Response: "SMOKE-OK ELARA helps an ISP automate and streamline subscriber management, network provisioning, and service orchestration to improve operational efficiency."
  - 24 prompt tokens / 26 output tokens / ~1.68s.
- Function calling on `gemini-3.5-flash-lite`: **PASS**.
  - Tool probe returned `functionCall { name: "sms_balance", args: {} }`.
- App-level `GeminiProvider::generateContents()`: **PASS via fallback**.
  - Served model `gemini-3.5-flash-lite`, completed true, 24/25 tokens, ~9.39s including the failed primary attempt.

## Classification

ENVIRONMENT / INFRASTRUCTURE (provider retired the model), severity HIGH, confidence HIGH.

## Impact

ELARA still answers because the fallback works, but:
1. Every request first sends a doomed call to the retired primary, adding latency and warning logs.
2. Config, pricing, docs, and tests still name `gemini-2.5-flash-lite`.
3. `config/ai.php` still prices the retired model, so any future pin to it would bill against a dead model.

## Recommended fix (needs approval)

1. `.env`: `GEMINI_MODEL=gemini-3.5-flash-lite`.
2. `.env.example`: same.
3. `config/services.php`: default `gemini-3.5-flash-lite`.
4. `config/ai.php`: keep/deprecate 2.5 pricing, ensure 3.5 pricing is authoritative.
5. Update model docs/tests that assert the primary.
6. `php artisan config:clear` / `config:cache`; re-run this probe.

## Not done

No configuration or code was changed; this run only tested and recorded evidence.
