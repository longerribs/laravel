# RUN-2026-12-15-AI-FAILOVER

## What was built

`tests/Feature/AiFailoverTest.php` — three cases:

1. **Model failover** — Gemini primary returns 404; the same question is re-sent to the configured Gemini fallback model and the fallback model is reported.
2. **Provider failover** — both Gemini models fail (503); `ModelRouter` fails over to NVIDIA and returns the NVIDIA answer.
3. **One question, all hops** — asserts the exact same question body reaches the primary model, the fallback model, and the fallback provider in order.

## Live one-question probe

Same question sent to three targets through the real providers:

| Hop | Provider | Model | Result | Tokens | ms |
|---|---|---|---|---|---|
| Primary model | gemini | `gemini-3.5-flash-lite` | FAILOVER-OK | 26/26 | 2813 |
| Fallback model | gemini | `gemini-flash-lite-latest` | FAILOVER-OK | 26/26 | 1706 |
| Fallback provider | nvidia | `nvidia/nemotron-3.5-lightning-30b-a3b` | FAILOVER-OK | 44/28 | 1614 |

All three returned the `FAILOVER-OK` sentinel and completed without error. This is a reachability check per hop, not a forced-failure test; forced-failure behavior is covered by the unit/feature tests.

## Verification

- `php artisan test` focused AI suites: **16 passed, 86 assertions**.
- No failures or skips.
- Independent reviewer: **PASS** (decision recorded in `state.json.review`).

## Scope notes from review

- Model-level failover is **first-turn only**. `AgentLoop` pins the served model after turn 1, so `GeminiProvider::models()` collapses to one model on later turns. The new tests exercise turn-1 semantics.
- Coverage is fake-HTTP only; no CI/contract test guards a real model alias being retired.
- Pre-existing gap (not introduced here): Gemini HTTP 429 sets `provider_rate_limited`, which `ModelRouter::isFailoverError()` does not list, so a 429 does not fail over to NVIDIA. Tracked separately as `TASK-2026-12-16-PROVIDER-429-FAILOVER`.

## State

`COMPLETED` — implementation, verification, and independent review done.
