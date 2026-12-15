Below is a master implementation prompt designed for your existing coding workflow. It instructs your Builder to **audit Elara AI first, understand the existing implementation, and extend it without rebuilding or breaking existing functionality.**

One important research finding: NVIDIA exposes this model through an OpenAI-compatible Chat Completions API, supports function calling and structured output, and provides a free development endpoint. NVIDIA also documents possible `429` and `503` errors during periods of high demand. [NVIDIA NIM](https://build.nvidia.com/nvidia/nemotron-3.5-lightning-30b-a3b/apireference?utm_source=chatgpt.com)

Also, Google lists Gemini 2.5 Flash-Lite as retired on October 20, 2026, with Gemini 3.5 Flash-Lite as its replacement. Have the Builder verify actual API availability before preserving the old configuration. [Google Cloud Documentation](https://docs.cloud.google.com/gemini/platform/models/gemini/2-5-flash-lite?utm_source=chatgpt.com)

## Master implementation prompt

# PROJECT: ELARA AI – MULTI-PROVIDER AI EXPANSION

## 1. OBJECTIVE

Extend the EXISTING Elara AI implementation by introducing NVIDIA NIM as an additional AI provider, while preserving the existing Google Gemini integration.

This is an extension, not a replacement or a complete rebuild.

The objective is to evolve Elara into a provider-independent AI assistant capable of:

- Fast conversational question answering.
- Technical question answering.
- Reliable function/tool calling.
- Multi-step tool execution.
- Intelligent model selection based on task complexity.
- Automatic provider failover.
- Conversation history management.
- AI usage and token tracking.
- Response latency monitoring.
- Reuse of the existing Google metered-usage method for NVIDIA requests.

The architecture must also anticipate a future AI Model Evaluation Dashboard.

**IMPORTANT: Research the existing codebase before making any modifications.**

Do not assume that features are missing simply because they are not explicitly mentioned here.

---

# 2. EXISTING AI CONFIGURATION

Elara currently uses Google Gemini.

Existing configuration:

Primary model:
`gemini-2.5-flash-lite`

Fallback model:
`gemini-3.5-flash-lite`

The fallback is automatically used when the primary model is unavailable.

Preserve the existing provider integration, conversation behaviour, system instructions, tools, frontend interactions and other existing capabilities.

However, investigate whether the existing Gemini model IDs remain available. Do not silently retain a retired model or silently change the configuration.

Introduce NVIDIA as an additional provider.

## New NVIDIA provider

Provider: NVIDIA NIM

Model:
`nvidia/nemotron-3.5-lightning-30b-a3b`

Official model documentation:
https://build.nvidia.com/nvidia/nemotron-3.5-lightning-30b-a3b

API reference:
https://build.nvidia.com/nvidia/nemotron-3.5-lightning-30b-a3b/api-reference

API base URL:
`https://integrate.api.nvidia.com/v1`

Endpoint:
`/chat/completions`

Full endpoint:
`https://integrate.api.nvidia.com/v1/chat/completions`

Authentication:
`NVIDIA_API_KEY`

NVIDIA provides an OpenAI-compatible API, meaning the existing application can use the OpenAI SDK or compatible HTTP client to communicate with the model.

Model capabilities documented by NVIDIA:
- Function calling.
- Structured output.
- Reasoning.
- Long context.
- Agentic workflows.

---

# 3. PHASE ONE: CODEBASE AUDIT

Before writing code, investigate the existing Elara implementation.

Identify:

1. Existing AI service classes.
2. Gemini provider implementation.
3. Primary/fallback selection logic.
4. API configuration and environment variables.
5. Existing system prompts.
6. Existing function/tool calling implementation.
7. Existing tool definitions and execution handlers.
8. Conversation history implementation.
9. Frontend chat components.
10. Streaming response implementation.
11. Error handling and retry mechanisms.
12. Existing database tables and migrations.
13. Existing logging and monitoring.
14. Existing authentication and authorization mechanisms.

Produce a concise architecture assessment.

Identify:
- What already works.
- What is incomplete.
- What can be reused.
- What requires modification.
- What should remain untouched.

Do not duplicate existing functionality.

Do not introduce unnecessary database tables or services.

After the audit, implement the changes incrementally.

---

# 4. PHASE TWO: NVIDIA NIM INTEGRATION

Introduce NVIDIA as an independent AI provider.

Create a dedicated provider implementation following the architecture already established in the codebase.

Suggested configuration:

NVIDIA_API_KEY=
NVIDIA_BASE_URL=https://integrate.api.nvidia.com/v1
NVIDIA_MODEL=nvidia/nemotron-3.5-lightning-30b-a3b

Never expose API keys to the frontend.

Store credentials securely using the existing configuration and secret-management conventions.

## API implementation

Use the OpenAI-compatible Chat Completions interface.

Illustrative PHP/Laravel implementation:

```php
$client = OpenAI::factory()
    ->withBaseUri('https://integrate.api.nvidia.com/v1')
    ->withApiKey(config('services.nvidia.api_key'))
    ->make();

$response = $client->chat()->create([
    'model' => 'nvidia/nemotron-3.5-lightning-30b-a3b',

    'messages' => $messages,

    'temperature' => 0.7,

    'max_tokens' => 2048,

    'stream' => true,

    'extra_body' => [
        'chat_template_kwargs' => [
            'enable_thinking' => false,
        ],
    ],
]);
```

This is an illustrative integration. Verify the actual request format against the NVIDIA API and the installed SDK version before implementation.

Use streaming for conversational responses where supported.

Implement appropriate handling for:
- Streaming chunks.
- Completion responses.
- Tool calls.
- Multiple tool calls.
- API errors.
- Timeouts.
- Invalid responses.
- Interrupted streams.

Do not expose internal reasoning traces to users or store them as conversation messages.

For ordinary conversational interactions, disable unnecessary reasoning where supported to reduce latency.

For complex tasks, allow controlled reasoning when beneficial.

---

# 5. PHASE THREE: PROVIDER ABSTRACTION

The application must not become dependent on NVIDIA-specific implementation details.

Introduce or extend a common AI provider interface.

Suggested conceptual structure:

```text
AI/
|
|-- Contracts/
|   |-- AIProviderInterface
|
|-- Providers/
|   |-- GeminiProvider
|   |-- NvidiaProvider
|
|-- Services/
|   |-- AIOrchestrator
|   |-- ModelRouter
|   |-- ProviderFailover
|   |-- ConversationManager
|   |-- AIUsageTracker
|   |-- AIResponseMonitor
|
|-- Tools/
|   |-- ToolRegistry
|   |-- ToolDispatcher
```

Adapt this structure to the existing project instead of forcing a parallel architecture.

The provider abstraction should support:

- Sending messages.
- Streaming responses.
- Function calling.
- Structured outputs.
- Model identification.
- Token usage extraction.
- Latency measurement.
- Provider health checks.
- Error normalization.

Future providers must be addable without rewriting the AI orchestration layer.

---

# 6. PHASE FOUR: INTELLIGENT MODEL SELECTION

Implement task-based model selection.

Do not send every request to the same model unnecessarily.

The orchestrator should classify requests into task categories.

### Category A: Simple conversational requests

Examples:
- Greetings.
- Basic questions.
- Short explanations.
- Simple documentation queries.

Prefer the fastest available lightweight model.

### Category B: Technical questions

Examples:
- MikroTik configuration explanations.
- RADIUS troubleshooting.
- PPPoE questions.
- Network diagnostics.
- Application documentation questions.

Select the model that provides the best combination of speed and instruction-following reliability.

### Category C: Tool calling

Examples:
- Retrieve customer information.
- Check router connectivity.
- Retrieve active sessions.
- Retrieve payment history.
- Generate reports.

Prefer NVIDIA Nemotron when it demonstrates reliable tool selection and argument generation.

### Category D: Complex multi-step operations

Examples:
- Investigate why a router is offline.
- Compare network usage across multiple periods.
- Diagnose a customer authentication problem.

Use the model that demonstrates the best multi-step tool execution performance.

Model selection must be configurable.

Do not hardcode routing rules throughout controllers.

Create a central ModelRouter.

The router should consider:

- Task complexity.
- Tool requirements.
- Provider availability.
- Historical latency.
- Model capabilities.
- Configured model preferences.

Do not use an additional LLM call for simple classification if deterministic rules can identify the task reliably.

---

# 7. PHASE FIVE: AUTOMATIC PROVIDER FAILOVER

Preserve the existing Gemini fallback behaviour and extend it to NVIDIA.

Implement a provider fallback chain.

Example:

```text
Incoming request
       |
       v
   Model Router
       |
       v
  Selected Provider
       |
       v
   API Request
       |
       +------ Success ------> Return response
       |
       v
   Provider Failure
       |
       v
   Retry Policy
       |
       v
  Alternative Provider
       |
       v
   Successful Response
```

Example provider configuration:

```text
Provider priority:

1. NVIDIA Nemotron
2. Google Gemini
3. Available secondary model
```

This is an illustrative configuration, not a mandatory priority for every task.

The ModelRouter should select the appropriate provider first.

### Error handling

Handle:

- HTTP 429: Rate limited.
- HTTP 500: Internal provider error.
- HTTP 502: Bad gateway.
- HTTP 503: Service unavailable.
- HTTP 504: Gateway timeout.
- Connection failures.
- Invalid API credentials.
- Provider timeouts.

Implement:

- Exponential backoff.
- Jitter.
- Bounded retries.
- Provider cooldown.
- Circuit breaker.
- Health-state tracking.

Do not retry indefinitely.

Do not retry authentication failures repeatedly.

When a provider is unavailable, automatically route to an available alternative.

### Important streaming consideration

A provider failure before any response tokens are delivered can safely trigger failover.

If a stream has already delivered content, do not silently restart the entire response with another model. This can duplicate or contradict content.

Implement a deliberate recovery strategy for interrupted streams.

---

# 8. PHASE SIX: TOOL CALLING

Inspect existing Elara tools before modifying anything.

Preserve working tool definitions and handlers.

Ensure NVIDIA supports the application's existing tool-calling architecture.

NVIDIA's model supports function calling.

The expected interaction is:

1. Send conversation messages and tool definitions.
2. Receive a tool call from the model.
3. Validate the requested tool.
4. Validate its arguments.
5. Execute the tool through the application backend.
6. Return the tool result to the model.
7. Receive the final response.
8. Display the response to the user.

Example tool definition:

```json
{
  "type": "function",
  "function": {
    "name": "get_router_status",
    "description": "Retrieve the connectivity status of a router.",
    "parameters": {
      "type": "object",
      "properties": {
        "router_id": {
          "type": "string"
        }
      },
      "required": ["router_id"]
    }
  }
}
```

Use the OpenAI-compatible `tools` and `tool_choice` request format.

Test actual NVIDIA responses rather than assuming that Gemini and NVIDIA return identical tool-call structures.

Normalize provider responses into a common internal representation.

### Security requirements

- Never allow arbitrary SQL execution.
- Never allow unrestricted shell execution.
- Never trust model-generated tenant IDs.
- Resolve tenant identity from authenticated application context.
- Validate all tool arguments server-side.
- Enforce existing role and permission checks.
- Audit sensitive write operations.
- Require confirmation for destructive or consequential operations.

---

# 9. PHASE SEVEN: CONVERSATION HISTORY

Inspect the existing conversation persistence implementation.

Preserve existing functionality.

Ensure conversation history works consistently across providers.

The conversation manager should retain:

- Conversation ID.
- User ID.
- Relevant tenant context.
- Message role.
- Message content.
- Provider.
- Model.
- Tool calls.
- Tool results.
- Timestamp.
- Usage metadata.

When switching providers during a conversation, convert messages into the appropriate provider format.

Do not assume that provider-specific conversation IDs or internal context can be transferred between Gemini and NVIDIA.

Use application-managed conversation history.

Implement context management so that long conversations do not unnecessarily consume tokens.

Consider:
- Message truncation.
- Conversation summarisation.
- Relevant-history retrieval.
- Token budgeting.

Preserve the existing conversation ownership and authorization rules.

---

# 10. PHASE EIGHT: TOKEN AND USAGE TRACKING

Reuse the existing Google metered-usage method for NVIDIA requests.

Do not create a separate NVIDIA metering system, database table, invoice path,
budget calculation, or billing service. The NVIDIA provider must emit normalized
usage data into the existing metered-usage flow used by Google Gemini.

Extend the existing method only where necessary to identify the provider/model
and to accept NVIDIA's reported usage values. Preserve the existing workspace,
monthly allowance, budget, invoice, and free-tier behavior.

Capture the following for each completed request:

- Provider.
- Model.
- Input tokens.
- Output tokens.
- Total tokens.
- Request duration.
- Time to first token.
- Tool-call count.
- Success/failure status.
- Error category.
- Retry count.
- Timestamp.

Use provider-reported usage values whenever available.

If a provider does not return a metric, record it as unavailable rather than inventing a value.

The existing metered-usage method remains the source of truth for:
- Workspace usage.
- Monthly allowance and budget enforcement.
- Token usage.
- Invoice and platform-billing totals.
- Actual billed cost.

If NVIDIA usage is not yet supported by the existing pricing configuration,
record it as unavailable or estimate it only through the existing metering
configuration. Do not create a second pricing implementation.

Free API requests should not automatically be assigned a monetary cost of zero unless the pricing and quota information establish that fact.

Any future provider additions should feed the same existing metering method
rather than creating another metering subsystem.

Avoid storing sensitive customer information inside monitoring records.

---

# 11. PHASE NINE: RESPONSE LATENCY MONITORING

Implement central response monitoring.

Measure:

1. Total request duration.
2. Time to first token.
3. Time to completion.
4. Tokens generated.
5. Output tokens per second.
6. Provider response status.
7. Tool execution duration.
8. Failover duration.

Use consistent timestamps and measurement units.

Store timestamps using the application's existing conventions.

Support aggregations:

- Average latency.
- Median latency.
- p95 latency.
- Requests per model.
- Failure rate.
- Provider availability.
- Tool-call success rate.

Do not introduce expensive monitoring queries into the normal chat-response path.

Use asynchronous jobs or efficient event recording where appropriate.

---

# 12. PHASE TEN: FUTURE AI MODEL EVALUATION DASHBOARD

IMPORTANT ARCHITECTURAL REQUIREMENT:

A future AI Model Evaluation Dashboard will be introduced.

Do not build the entire dashboard now unless relevant components already exist.

However, design the implementation so the dashboard can consume structured data without requiring architectural changes.

Create reusable metrics and a consistent evaluation schema.

Future dashboard requirements include:

### Provider performance

- Provider name.
- Model name.
- Availability.
- Request count.
- Success rate.
- Failure rate.

### Performance benchmarks

- Average latency.
- Median latency.
- p95 latency.
- Average TTFT.
- Average output tokens/second.

### AI quality evaluation

- Tool-selection accuracy.
- Tool-argument validity.
- JSON validity.
- Task completion rate.
- Multi-step task success.

### Usage analytics

- Input tokens.
- Output tokens.
- Total tokens.
- Usage by model.
- Usage over time.
- Estimated provider cost.
- Free-tier quota consumption, where available.

These analytics must read from the existing metered-usage records. Do not create
a separate NVIDIA usage analytics store.

### Evaluation infrastructure

Prepare a benchmark service that can execute standardised test cases against different providers.

The same prompt and tool schemas should be used when comparing models.

Do not treat response speed as the sole measure of model quality.

Keep benchmark execution separate from normal user conversations.

Use versioned test cases so future comparisons remain meaningful.

---

# 13. PHASE ELEVEN: CONFIGURATION AND ENVIRONMENT

Follow existing configuration conventions.

Suggested environment variables:

```env
# NVIDIA
NVIDIA_API_KEY=
NVIDIA_BASE_URL=https://integrate.api.nvidia.com/v1
NVIDIA_MODEL=nvidia/nemotron-3.5-lightning-30b-a3b

# GOOGLE
GEMINI_API_KEY=
GEMINI_PRIMARY_MODEL=gemini-2.5-flash-lite
GEMINI_FALLBACK_MODEL=gemini-3.5-flash-lite

# AI ORCHESTRATION
AI_DEFAULT_PROVIDER=
AI_ENABLE_FAILOVER=true
AI_ENABLE_MODEL_ROUTING=true
AI_ENABLE_USAGE_TRACKING=true
AI_ENABLE_LATENCY_MONITORING=true
AI_MAX_RETRIES=2
AI_REQUEST_TIMEOUT=30
```

These are proposed names.

Adapt them to existing configuration rather than creating duplicate variables.

Do not commit secrets to Git.

Provide appropriate validation when required API credentials are missing.

Provider configuration should be extendable to future models.

---

# 14. PHASE TWELVE: TESTING AND VERIFICATION

Use the existing Builder → Verifier workflow.

The implementation is not complete merely because an API request returns a successful response.

Test the following independently.

### Provider tests

- Gemini requests still work.
- NVIDIA requests work.
- Invalid NVIDIA credentials are handled.
- Missing API credentials are handled.
- Streaming works.
- Non-streaming responses work.

### Failover tests

- NVIDIA unavailable.
- Gemini unavailable.
- HTTP 429.
- HTTP 503.
- Connection timeout.
- Invalid API key.
- Both providers unavailable.

### Tool-calling tests

- Correct tool selected.
- Correct arguments generated.
- Invalid arguments rejected.
- Multiple tool calls handled.
- Tool results returned correctly.
- Final response generated successfully.

### Conversation tests

- Existing conversations continue working.
- Provider switching preserves application-managed context.
- Tool history is preserved.
- Tenant isolation remains intact.

### Monitoring tests

- Token usage captured through the existing Google metered-usage method.
- NVIDIA usage included in the same workspace/monthly usage records.
- Latency captured.
- Failed requests recorded.
- Retries recorded.
- Failover recorded.
- Missing provider metrics handled correctly.
- No separate NVIDIA metering table, service, or invoice path exists.

### Regression tests

Verify that existing Elara functionality has not been broken.

The Verifier must independently inspect the implementation and run the relevant tests.

Use the existing autonomous coding loop and adversarial-production-tester skill.

Do not modify the verifier's standards to make failing tests pass.

---

# 15. IMPLEMENTATION RULES

1. Research before coding.
2. Reuse existing services.
3. Avoid duplicate implementations.
4. Do not rebuild the existing chatbot.
5. Preserve existing Gemini functionality.
6. Introduce NVIDIA as an independent provider.
7. Keep provider-specific logic isolated.
8. Keep model selection centralised.
9. Keep tool execution inside the backend.
10. Maintain tenant isolation.
11. Avoid unnecessary database migrations.
12. Do not expose API credentials.
13. Do not store internal reasoning traces.
14. Keep monitoring lightweight.
15. Design for future providers and evaluation dashboards.

Do not implement speculative abstractions that add complexity without a current use case.

Prefer small, independently testable components.

---

# 16. REQUIRED DELIVERABLES

At completion, provide:

1. Existing Elara architecture assessment.
2. Files and services modified.
3. NVIDIA integration details.
4. Gemini integration changes, if any.
5. Provider selection logic.
6. Failover implementation.
7. Tool-calling implementation.
8. Conversation history changes.
9. Usage tracking implementation, including reuse of the existing Google metered-usage method.
10. Latency monitoring implementation.
11. Database migrations, if necessary.
12. Environment variables required.
13. Tests executed and their results.
14. Known limitations.
15. Future dashboard integration points.

Include a clear explanation of how to add another AI provider without rewriting existing services.

## FINAL ACCEPTANCE CRITERION

Elara must continue working as before while gaining NVIDIA Nemotron support.

The application must be capable of selecting models according to task requirements, recovering from provider failures, executing tools safely, preserving conversation context and collecting structured performance metrics.

The architecture must be ready for a future AI Model Evaluation Dashboard.

**Do not declare completion until the independent Verifier has confirmed the implementation against these requirements.**

## NVIDIA implementation references

These are the important technical references for your Builder:

- [NVIDIA Nemotron 3.5 Lightning model and playground](https://build.nvidia.com/nvidia/nemotron-3.5-lightning-30b-a3b?utm_source=chatgpt.com)
- [NVIDIA API Reference – Chat Completions](https://build.nvidia.com/nvidia/nemotron-3.5-lightning-30b-a3b/apireference?utm_source=chatgpt.com)
- [NVIDIA Tool Calling and MCP documentation](https://docs.nvidia.com/nim/large-language-models/2.0.10/get-started/advanced/get-started-nemotron-3.5-lightning?utm_source=chatgpt.com)
- [NVIDIA model deployment documentation](https://catalog.ngc.nvidia.com/orgs/nim/nvidia/containers/nemotron-3.5-lightning-30b-a3b/-?utm_source=chatgpt.com)

**One architectural decision I particularly recommend:** Keep the AI usage and latency records provider-neutral from day one. That way, when you eventually introduce the evaluation dashboard, it can compare Gemini, NVIDIA and future providers using the same metrics without restructuring Elara's database. NVIDIA usage must enter the existing Google metered-usage flow; it must not create a separate NVIDIA metering subsystem.