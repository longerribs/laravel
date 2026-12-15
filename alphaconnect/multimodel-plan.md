# Elara AI Multi-Provider Expansion Plan

## 1. Codebase Audit Summary

### What Already Works & Should Be Reused
- **Gemini Provider (`app/Services/AI/GeminiProvider.php`)**: Handles `generate()`, `generateWithUsage()`, `stream()`, `generateContents()`, and `streamContents()` with SSE parsing, normalized response arrays (`text`, `prompt_tokens`, `completion_tokens`, `total_tokens`, `model`, `completed`, `usage_available`, `finish_reason`, `error`, `function_calls`), and model fallback (`models()`).
- **Agent & Tool Loop (`app/Services/AI/Agent/AgentLoop.php`)**: Orchestrates multi-step tool execution, `UsageAccumulator`, and streaming/non-streaming final responses. Currently type-hints `GeminiProvider` directly.
- **Metered Billing & Usage (`app/Services/AI/AiMeteredBillingService.php`)**: Manages `reserve()`, `release()`, `finalize()`, and `calculateCost(string $model, int $promptTokens, int $completionTokens, ...)`. It already looks up per-model pricing in `config('ai.pricing.models', [])` and falls back to `gemini-3.5-flash-lite` if a model key is missing. **No separate NVIDIA billing or usage subsystem is needed**—NVIDIA usage records can flow directly through `AiMeteredBillingService::finalize()`.
- **Conversation Storage (`app/Models/AiConversation.php`, `app/Models/AiMessage.php`, `app/Http/Controllers/AIController.php`)**: Handles conversation resolution, message persistence, and `ToolContext` construction.
- **Configuration (`config/services.php`, `config/ai.php`)**: `services.gemini` holds API key, primary model (`gemini-2.5-flash-lite`), fallback models (`gemini-3.5-flash-lite`), CA bundle, max output tokens, and agent timeout. `ai.pricing.models` holds per-million token USD rates.

### What Requires Modification
- **Provider Abstraction**: `AgentLoop` and `AIChatService` currently depend concretely on `GeminiProvider`. Introduce a shared provider contract (interface) so `GeminiProvider` and the new `NvidiaProvider` are interchangeable.
- **Model Configuration**: `gemini-2.5-flash-lite` is in legacy/limited availability on Google's Gemini API, whereas `gemini-3.5-flash-lite` is active and recommended. Confirm active API access for `gemini-2.5-flash-lite` in the target environment and promote `gemini-3.5-flash-lite` if unavailable.
- **Pricing Config**: Add `nvidia/nemotron-3.5-lightning-30b-a3b` to `config/ai.php` under `pricing.models` so `AiMeteredBillingService::calculateCost()` meters NVIDIA requests accurately.

---

## 2. Ordered Implementation Steps

### Phase 1: Configuration & Provider Contract
1. **Verify Gemini Model Availability**: Test `gemini-2.5-flash-lite` and `gemini-3.5-flash-lite` against the configured `GEMINI_API_KEY`. Update `GEMINI_MODEL` / `services.gemini.model` if `gemini-2.5-flash-lite` returns 404/403.
2. **Add NVIDIA Configuration**: Add `services.nvidia` to `config/services.php` (`api_key`, `base_url` defaulting to `https://integrate.api.nvidia.com/v1`, `model` defaulting to `nvidia/nemotron-3.5-lightning-30b-a3b`, `timeout`, `ca_bundle`).
3. **Register NVIDIA Pricing**: Add `nvidia/nemotron-3.5-lightning-30b-a3b` rates to `config/ai.php` under `pricing.models` so `AiMeteredBillingService::finalize()` meters NVIDIA token usage through the existing Google metering flow.
4. **Define `AiProviderInterface`**: Extract a common contract matching the normalized return shape of `GeminiProvider` (`generate`, `generateWithUsage`, `stream`, `generateContents`, `streamContents`). Have `GeminiProvider` implement it without changing its external behavior.

### Phase 2: Independent NVIDIA NIM Provider
5. **Implement `NvidiaProvider`**: Create `app/Services/AI/NvidiaProvider.php` implementing `AiProviderInterface` against `https://integrate.api.nvidia.com/v1/chat/completions` using Laravel's `Http` client.
   - Translate internal Gemini-style `contents` and tool declarations into OpenAI-compatible `messages` and `tools` (`type: "function"`, `tool_choice: "auto"`).
   - Handle SSE streaming (`stream: true`), accumulating both `delta.content` and `delta.tool_calls` chunks.
   - Normalize responses, token usage (`usage.prompt_tokens`, `usage.completion_tokens`, `usage.total_tokens`), and finish reasons into the exact same array structure as `GeminiProvider`.
6. **Verify `NvidiaProvider` Independently**: Test non-streaming, streaming, tool-calling, and `AiMeteredBillingService::finalize()` with `NvidiaProvider` in isolation before introducing routing.

### Phase 3: ModelRouter & Failover
7. **Implement `ModelRouter`**: Only after `NvidiaProvider` works independently, create `app/Services/AI/ModelRouter.php` implementing `AiProviderInterface`.
   - Select the primary provider/model based on task complexity or configuration (e.g., fast conversational vs. technical/agentic/tool-heavy).
   - Inject `ModelRouter` (or bind it to `AiProviderInterface`) in `AgentLoop` and `AIChatService`.
8. **Add Provider Failover & Streaming Recovery Rules**:
   - **Non-streaming / Pre-first-chunk failure**: On `429`, `503`, timeout, or `provider_unavailable` before any text chunk is emitted, transparently fail over to the secondary provider/model.
   - **Mid-stream failure**: Once at least one text chunk has been emitted to the client, do **not** restart or splice a second provider's response onto the partial stream; instead, emit a clean error/termination event, mark `completed: false`, and finalize/release the usage reservation based on partial or zeroed usage.
   - **Tool-loop consistency**: Pin the selected provider/model for the duration of a single `AgentLoop` turn so tool calls and their follow-up tool results stay on the same provider.

---

## 3. Edge Cases to Handle
- **NVIDIA `429` / `503` Rate Limits**: NVIDIA NIM documents `429` and `503` under high demand; ensure `NvidiaProvider` maps these to retryable/failover error codes without exposing raw provider payloads to the frontend.
- **Reasoning / Thinking Tokens**: `nvidia/nemotron-3.5-lightning-30b-a3b` may emit reasoning traces before final text or tool calls; decide whether to disable thinking (`enable_thinking: false`) for latency-sensitive chat or strip/separate reasoning chunks.
- **Tool Schema Differences**: Gemini `functionDeclarations` vs. OpenAI `tools` (`function.parameters`); ensure empty parameter objects and nested schemas translate cleanly.
- **Usage Missing in Stream**: If an SSE stream aborts before the final usage chunk, `usage_available` must be `false` and `AiMeteredBillingService` must handle `0` tokens or release the reservation cleanly.

---

## 4. Open Questions
1. **Default Routing Policy**: Should `ModelRouter` default to Gemini for all requests with NVIDIA as failover, or route specific task types (e.g., tool-calling / technical queries) to NVIDIA by default?
2. **NVIDIA Pricing**: What `input_per_million_usd` and `output_per_million_usd` rates should be configured in `config/ai.php` for `nvidia/nemotron-3.5-lightning-30b-a3b` (especially if using the free development endpoint)?
3. **Thinking Mode**: Should `enable_thinking` be enabled or disabled on `nvidia/nemotron-3.5-lightning-30b-a3b` for Elara's chat and tool-calling flows?
