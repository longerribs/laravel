# ELARA Tool Calling

This document describes the current ELARA tool-calling implementation. It is
an implementation reference, not a proposal.

## Summary

ELARA tool calling lets the AI request a server-defined operation, such as
checking revenue, listing PPPoE sessions, or preparing a subscriber update.
The model does not execute application code directly.

The current flow is:

1. The API controller authenticates the user and resolves the active tenant.
2. ELARA builds a tenant- and role-specific tool list.
3. A provider model receives the user's question and the tool declarations.
4. The model may return one or more function calls.
5. `ToolRunner` validates the requested tool and arguments.
6. `ToolRunner` executes a read tool or creates a write proposal.
7. The tool result is sent back to the model.
8. The model produces a final answer.
9. The controller finalizes metered usage and persists the assistant message.

The model only selects a tool. Application code remains responsible for
authorization, tenant isolation, argument validation, execution, auditing,
and write confirmation.

### Runtime overview

```mermaid
flowchart LR
  C[Authenticated chat request] --> AC[AIController]
  AC --> CS[AIChatService]
  CS -->|tools active and declarations remain| AL[AgentLoop]
  CS -->|normal chat| P[Provider]
  AL --> MR[ModelRouter]
  MR --> GP[GeminiProvider]
  MR --> NP[NvidiaProvider]
  AL --> TR[ToolRegistry]
  TR --> TRUN[ToolRunner]
  TRUN --> RT[Read tool]
  TRUN --> WT[Write proposal]
  RT --> DOM[Tenant-scoped domain services]
  WT --> ACT[AiToolAction proposed]
  DOM --> PS[PayloadShaper]
  PS --> AL
  ACT --> UI[Frontend action confirmation]
  AL --> AC
```

## Main Components

| Component | Responsibility |
|---|---|
| `AIController` | Authenticates and resolves tenant/user context, reserves AI usage, chooses tool or normal chat, persists messages, and finalizes billing. |
| `AIChatService` | Starts normal chat or the tool-enabled agent loop. |
| `AgentLoop` | Runs provider/tool rounds and builds the final answer. |
| `ModelRouter` | Routes requests to Gemini or NVIDIA and performs provider failover. |
| `GeminiProvider` / `NvidiaProvider` | Translate provider-specific API formats into a common response shape. |
| `ToolRegistry` | Registers tools and filters them by feature flag, phase, role, tenant, live-router setting, and risk tier. |
| `ToolDefinition` | Defines the tool name, description, JSON-style parameters, label, phase, row limit, and risk tier. |
| `ToolArgumentValidator` | Rejects unknown arguments, required-field omissions, bad types, bad enums, and invalid dates/months. |
| `ToolRunner` | Re-checks tool eligibility, validates arguments, executes tools, caps work, shapes results, and writes audit records. |
| `PayloadShaper` | Caps rows and bytes, and redacts phone/MAC values when tools use the helper. |
| `AIActionController` | Confirms or cancels proposed write actions. |
| `AiToolCall` | Append-only audit record for each attempted tool call. |
| `AiToolAction` | Mutable proposal/confirmation/execution record for write tools. |

Primary source files:

- [AIController](../../../../app/Http/Controllers/AIController.php)
- [AIChatService](../../../../app/Services/AI/AIChatService.php)
- [AgentLoop](../../../../app/Services/AI/Agent/AgentLoop.php)
- [ModelRouter](../../../../app/Services/AI/ModelRouter.php)
- [ToolRegistry](../../../../app/Services/AI/Tools/ToolRegistry.php)
- [ToolRunner](../../../../app/Services/AI/Tools/ToolRunner.php)
- [AIActionController](../../../../app/Http/Controllers/AIActionController.php)

## Request Entry Point

The normal chat endpoints are:

- `POST /api/ai/chat`
- `POST /api/ai/stream`

Both endpoints:

1. Validate `message` and optional `conversation_id`.
2. Resolve the authenticated user's active tenant.
3. Resolve an active `TenantUser` membership.
4. Check whether tools are globally enabled and whether the tenant is allowed.
5. Reserve metered usage before the provider is called.
6. Create or resolve the conversation.
7. Persist the user message.

The controller uses `ToolRegistry::declarationsFor()` to decide whether a
tool-enabled request is possible. If tools are disabled, not enabled for the
tenant, or no declarations remain after filtering, the request follows the
normal non-tool chat path.

The tool context contains:

- Tenant
- Authenticated user
- Active membership
- Membership role
- Conversation
- Request UUID
- Tenant-local current time
- Tool feature flags
- `canUseTools`
- Live-router capability

The context is created in `AIController::buildToolContext()`. The model never
receives tenant IDs or user IDs as trusted arguments; tenant identity comes
from this server-created context.

## Tool Selection and Provider Interface

`AiProviderInterface` exposes provider-neutral methods:

- `generateWithUsage()`
- `stream()`
- `generateContents()`
- `streamContents()`

The agent loop calls `generateContents()` because it needs tool declarations,
function calls, raw model content, usage, and finish reason.

`AIChatService` receives `AiProviderInterface` through dependency injection.
The application binds that interface to `ModelRouter`, so the agent loop uses
the router rather than calling Gemini or NVIDIA directly.

The router's default provider order comes from:

- `AI_PRIMARY_PROVIDER`, default `gemini`
- `AI_FALLBACK_PROVIDER`, default `nvidia`

Provider-specific response formats are normalized by the provider classes.
The agent loop consumes the same shape regardless of provider:

```php
[
    'text' => '...',
    'parts' => [...],
    'raw_content' => [...],
    'function_calls' => [
        [
            'name' => 'revenue_report',
            'args' => ['period' => 'monthly'],
            'id' => 'call-id',
        ],
    ],
    'model' => '...',
    'finish_reason' => 'STOP',
    'prompt_tokens' => 120,
    'completion_tokens' => 30,
    'total_tokens' => 150,
    'usage_available' => true,
    'error' => null,
    'completed' => true,
]
```

## Tool Declarations

`ToolRegistry::declarationsFor()` converts registered `ToolDefinition` objects
to Gemini-style function declarations. NVIDIA translates those declarations
to OpenAI-compatible `tools` entries before sending the request.

A declaration contains:

- `name`
- `description`
- `parameters`
- Required argument names
- Property types, enums, defaults, ranges, and string limits

The model sees only tools that remain after `ToolRegistry::forContext()`:

- Global tools enabled
- Tenant allowlist passes
- Feature phase matches
- Membership role is allowed
- Live-router calls are enabled when required
- R4 is enabled when required

The registry rejects duplicate tool names.

## Agent Loop

`AgentLoop::run()` executes the tool loop.

### 1. Build the request

The loop:

- Gets declarations from `ToolRegistry`.
- Builds the agent system instruction with `AIPromptBuilder`.
- Retrieves relevant documentation when enabled.
- Creates the initial user content.
- Uses a low temperature and a configured output token limit.
- Requests `toolConfig.mode = AUTO`.

### 2. Ask the provider to plan

The provider returns either:

- Final text, or
- One or more function calls.

The agent loop uses `response['function_calls']`. It does not execute a model
generated name without passing it through `ToolRunner`.

### 3. Execute tools

When function calls are present, `ToolRunner::executeAll()` receives the calls,
the current tool context, turn index, deadline, and optional streaming callback.

The runner processes calls in order. It can execute up to:

- `AI_TOOLS_MAX_CALLS_PER_TURN`, default `3`
- `AI_TOOLS_MAX_TOTAL_CALLS`, default `6`

The overall request has:

- `AI_TOOLS_MAX_ROUNDS`, default `2`
- `AI_TOOLS_MAX_PROVIDER_CALLS`, default `4`
- `AI_TOOLS_DEADLINE_SECONDS`, default `45`
- `AI_TOOLS_TURN_TIMEOUT_SECONDS`, default `20`

If a call exceeds a budget or the deadline, it becomes a skipped tool result.

### 4. Return tool results

The agent loop appends the provider's raw model content to the conversation,
then appends a user-role `functionResponse` part for each tool outcome.

The next provider call sees:

1. Original user message
2. Model function-call content
3. Server-produced tool response content

This process repeats until the model returns final text or the loop limits are
reached.

### 5. Produce the final answer

When the model returns text without a function call, the agent loop returns
that text.

On the final provider call, the loop sets `toolConfig.mode = NONE`, preventing
more tool calls.

For streamed chat, planning calls are not streamed. Only the final answer uses
`streamContents()`. The controller emits tool-start events before execution,
then emits answer tokens.

### Agent-loop sequence

```mermaid
sequenceDiagram
  participant UI as Chat UI
  participant C as AIController
  participant CS as AIChatService
  participant AL as AgentLoop
  participant R as ModelRouter
  participant REG as ToolRegistry
  participant RUN as ToolRunner

  UI->>C: chat message
  C->>C: authenticate, resolve tenant/membership, reserve usage
  C->>CS: replyWithTools or streamReplyWithTools
  CS->>AL: run(ctx, message, docs, stream)
  AL->>REG: declarationsFor(ctx)
  REG-->>AL: context-filtered declarations
  AL->>R: provider call with tools and system instruction
  R-->>AL: text or function calls
  alt Function calls
    AL->>RUN: executeAll(calls, context, deadline)
    RUN->>RUN: eligibility, argument validation, budgets
    RUN-->>AL: normalized ToolResults
    AL->>AL: append model content and function responses
    AL->>R: next provider turn
    R-->>AL: text or more function calls
  else Final text
    AL-->>CS: AgentResult
  end
  CS-->>C: controller result/usage
  C->>C: persist, finalize usage/billing
  C-->>UI: answer/tool events
```

Planning provider calls are bounded by configured rounds/calls/deadline and
tool call budgets. Planning calls are not streamed. For streamed requests,
only the final answer call uses the provider's streaming interface.

## Tool Registry and Filtering

`ToolRegistry` currently registers 38 tools.

### Phase A read tools

These tools are available in phase `a`:

| Tool | Purpose |
|---|---|
| `revenue_report` | Revenue KPIs, trend, mix, and payment methods |
| `top_performers` | Top packages, customers, or related performers |
| `network_telemetry` | Network bandwidth, online users, top talkers, heatmap, and trends |
| `router_performance` | Router performance metrics |
| `router_health` | Stored or live router health |
| `customer_analytics` | Churn, growth, retention, and activity |
| `insights_targets` | Monthly revenue/subscriber targets |
| `list_pppoe_services` | PPPoE accounts |
| `find_pppoe_service` | Exact PPPoE account lookup |
| `list_pppoe_sessions` | Active PPPoE sessions |
| `pppoe_usage` | PPPoE usage over a period |
| `find_expiring_customers` | Expiring hotspot/subscription customers |
| `list_hotspot_sessions` | Live hotspot sessions; requires live-router calls |

### Phase B read tools

These tools are available in phase `b`:

| Tool | Purpose |
|---|---|
| `sms_balance` | SMS wallet balance |
| `sms_quote` | SMS unit estimate |
| `ai_billing_status` | Workspace AI credits, budget, and metering status |

### Write tools

Write tools are phase `b`. They do not execute during the model/tool loop.
They create a proposal that requires a separate confirmation request.

| Risk | Tools |
|---|---|
| R1 | `save_insights_targets` |
| R2 | `add_subscriber_note`, `create_ticket`, `reply_ticket`, `assign_ticket`, `update_ticket_status`, `create_lead`, `update_lead` |
| R3 | `send_sms`, `notify_expiring_customers`, `generate_vouchers`, `extend_subscriber_validity`, `change_subscriber_package`, `compensate_subscribers` |
| R4 | `suspend_pppoe`, `reactivate_pppoe`, `terminate_pppoe`, `terminate_pppoe_session`, `delete_voucher`, `delete_subscriber`, `generate_router_script`, `provision_router` |

The R4 tools are excluded unless `AI_TOOLS_R4_ENABLED=true`.

## Argument Validation

`ToolArgumentValidator` validates model-generated arguments against the
`ToolDefinition` schema.

It rejects:

- Unknown keys
- Missing required values
- Empty required strings
- Wrong scalar types
- Values outside min/max ranges
- Values outside enums
- Strings shorter/longer than configured limits
- Invalid `YYYY-MM-DD` dates
- Invalid `YYYY-MM` months

The validator coerces supported values:

- Numeric strings to integer/number
- Boolean strings to boolean
- Scalar values to strings

Validation happens before any tool is executed. Invalid arguments produce a
`ToolResult` with status `invalid_args` and are recorded in `ai_tool_calls`.

## Tool Execution

`ToolRunner` performs a second eligibility check before execution. A model
cannot invoke a tool merely because it knows the name:

1. The tool must exist in `ToolRegistry`.
2. The tool must remain eligible for the current `ToolContext`.
3. The tool's arguments must pass validation.

`ToolRunner` then:

- Starts a latency measurement.
- Calls `execute()` for a read tool.
- Calls `propose()` for a write tool.
- Captures exceptions and converts them to an internal error result.
- Applies row and byte caps through `PayloadShaper`.
- Writes an audit record.
- Returns a normalized `ToolResult`.

Tool execution is server-side application code. The model cannot run arbitrary
SQL, shell commands, or unrestricted PHP methods.

## Tool Results

`ToolResult` contains:

- Status
- Human-readable summary
- Data
- Source
- As-of timestamp
- Error code/message
- Returned row count
- Truncation flag

Current statuses include:

- `ok`
- `empty`
- `not_found`
- `unsupported`
- `denied`
- `invalid_args`
- `unavailable`
- `disabled`
- `needs_site`
- `skipped`
- `error`

`PayloadShaper`:

- Caps configured list fields to `AI_TOOLS_MAX_ROWS`
- Caps the result to `AI_TOOLS_RESULT_MAX_BYTES`
- Marks truncated results
- Redacts phone and MAC values when the tool uses its helpers

Tool results are sent back to the provider as JSON-like `functionResponse`
content. The model uses those results to produce the final answer.

## Read Tool Example

For `revenue_report`:

1. The model selects `revenue_report`.
2. It supplies arguments such as `report = kpis` and `period = monthly`.
3. `ToolArgumentValidator` validates the arguments.
4. `ToolRunner` confirms that `revenue_report` is allowed.
5. `RevenueReportTool::execute()` resolves the tenant-local time window.
6. The tool queries tenant-scoped analytics services.
7. `PayloadShaper` caps and normalizes the result.
8. `ToolRunner` records an `AiToolCall`.
9. The result is sent back to the model.
10. The model creates the final response.

## Write Tool Proposal Flow

Write tools use a separate proposal/confirm/execute lifecycle.

```mermaid
flowchart TD
  M[Model requests write tool] --> R[ToolRegistry/ToolRunner]
  R --> V[Validate arguments and context]
  V -->|invalid/denied| X[Failure ToolResult/audit]
  V -->|valid| P[WriteTool::propose]
  P --> A[AiToolAction proposed]
  A --> F[Frontend or API confirmation]
  F -->|cancel| C[AiToolAction cancelled]
  F -->|confirm| AC[AIActionController]
  AC --> T{Tenant, user, role, expiry, tool, typed confirmation}
  T -->|reject| X2[403/404/409/410 result]
  T -->|claim proposed to confirmed| CL[Atomic single-use claim]
  CL --> E[Fresh ToolContext and stored payload]
  E --> W[WriteTool::execute with stored idempotency key]
  W -->|success| EX[AiToolAction executed]
  W -->|failure| FA[AiToolAction failed]
```

### 1. Proposal

The model calls a write tool. `ToolRunner`:

- Validates arguments.
- Calls `WriteTool::propose()`.
- Does not call `WriteTool::execute()`.
- Creates an `AiToolAction` row with:
  - Tenant and user
  - Conversation
  - Tool name and risk tier
  - Proposed payload
  - Preview
  - Idempotency key
  - Expiry time
- Returns `action_id` and `status = proposed` to the model.

The proposed payload is application-created from validated arguments. The model
does not receive an execution capability.

### 2. Confirmation

The frontend calls:

- `POST /api/ai/actions/{action}/confirm`
- `POST /api/ai/actions/{action}/cancel`

`AIActionController` checks:

- Active tenant
- Active workspace membership
- Action belongs to the authenticated tenant and user
- Current role is allowed for the risk tier
- Action is not expired
- Tool still exists and implements `WriteTool`

The role matrix is:

| Risk | Allowed roles |
|---|---|
| R0 | All active roles |
| R1-R3 | Owner and admin |
| R4 | Owner only |

R4 actions additionally require typed confirmation. The supplied
`confirm_text` must match the proposal's `confirm_target`.

### 3. Atomic claim

Confirmation performs an atomic single-use update from `proposed` to
`confirmed`. A replay or concurrent confirmation returns `409`.

### 4. Execute

After the claim:

1. `AIActionController` creates a fresh `ToolContext`.
2. It calls `WriteTool::execute()` with the stored proposed payload.
3. It passes the stored idempotency key.
4. It records `executed` or `failed`.

The execute method receives the stored payload, not newly supplied model
arguments. This prevents a user-confirmed proposal from changing into a
different action.

## Provider Failover

`ModelRouter` uses the configured primary and fallback providers.

For non-streaming calls:

- It tries the primary provider.
- If the result is a failover error, it tries the fallback.
- It returns the first usable result.

For streaming calls:

- It can fail over before the first chunk.
- It does not splice a second provider onto a stream that has already emitted
  content.

This prevents a partial answer from one provider from being combined with a
replacement answer from another provider.

The current failover error set includes:

- `provider_unavailable`
- `rate_limited`
- `provider_rate_limited`
- `provider_unconfigured`
- `generation_incomplete`

Provider/model pinning is used by `AgentLoop` to keep the same model for
multiple provider turns. The current pinning option carries a model ID; it is
not a provider-aware routing object. Provider/model pinning should therefore
be reviewed before relying on cross-provider failover inside a multi-turn
tool loop.

## Usage and Billing

The controller reserves usage once before the request. For tool calls,
`AIController` reserves enough budget for the configured maximum provider
calls.

`UsageAccumulator` sums usage across all provider turns:

- Prompt tokens
- Completion/candidate tokens
- Thought tokens
- Tool-use prompt tokens
- Total tokens
- Provider call count
- Models used

`AgentResult::toControllerResult()` returns the accumulated usage to the
controller. The controller then calls the existing `AiMeteredBillingService`
to finalize usage and apply the normal workspace free-tier/budget behavior.

NVIDIA usage enters the same existing metered usage flow as Gemini. It does
not use a separate billing service.

If the provider returns incomplete usage or a non-completed response, the
controller releases or finalizes the reservation according to
`hasVerifiedCompletedUsage()` and `finalizeOrReleaseIncomplete()`.

## Audit and Observability

Every attempted tool call writes to `ai_tool_calls`:

- Tenant, user, conversation, and request ID
- Turn and call index
- Tool name
- Risk tier
- Status
- Sanitized arguments
- Result
- Error code/message
- Latency
- Rows returned
- Truncated flag

The audit write is append-only. A failed audit insert is logged and does not
prevent the tool result from reaching the model.

`AgentLoop` also logs provider turns with:

- Model
- Finish reason
- Error
- Function-call count
- Prompt/completion/thought/tool-use tokens

Write proposals are stored in `ai_tool_actions`, with separate status
transitions for proposed, confirmed, executed, failed, expired, and cancelled.

## Security Boundaries

The implementation relies on several server-side protections:

- Authenticated tenant and user resolution
- Active workspace membership
- Role filtering
- Tenant-scoped queries
- Tool allowlist
- Argument schema validation
- Separate write proposal and confirmation
- Atomic single-use confirmation
- R4 typed confirmation
- Tool execution budgets
- Deadline enforcement
- Result row/byte limits
- Audit records
- PII masking helpers

The model-generated tool name and arguments are untrusted input. They are
validated and checked against the current context before execution.

## Current Limitations

- Tool calling is feature-flagged and tenant allowlisted.
- The current tool registry has 38 tools; not every tool is available in every
  phase or role.
- Provider/model pinning is model-ID-based rather than provider-aware.
- The current agent loop is a bounded, application-managed loop, not a general
  autonomous agent framework.
- Tool calls are planned in non-streaming provider calls; only the final answer
  is streamed.
- The model is not given arbitrary application APIs.
- Tool-specific domain services and query behavior remain authoritative.
- `AIActionController` relies on the tool definition and current context at
  confirmation time; the proposal's stored payload remains the execution
  source.

## Relevant Tests

Current tests cover:

- Supported questions invoking the expected tool
- Tool-call result persistence
- Cross-tenant isolation
- Role and phase filtering
- R4 feature gating
- Argument validation
- PII masking and result caps
- Write proposal, confirm, execute, replay protection
- R1 viewer denial
- Usage accumulation
- NVIDIA tool-call normalization
- NVIDIA streaming and 429 handling

Key test files:

- [ElaraToolCallingTest](../../../../tests/Feature/ElaraToolCallingTest.php)
- [ElaraToolIsolationTest](../../../../tests/Feature/ElaraToolIsolationTest.php)
- [ElaraWriteActionFoundationTest](../../../../tests/Feature/ElaraWriteActionFoundationTest.php)
- [ToolPrimitivesTest](../../../../tests/Unit/Services/AI/Tools/ToolPrimitivesTest.php)
- [NvidiaProviderTest](../../../../tests/Unit/Services/AI/NvidiaProviderTest.php)

## Adding a Tool

To add a tool:

1. Implement `ReadTool` or `WriteTool`.
2. Return a `ToolDefinition` with a unique name and explicit parameters.
3. Set phase, role allowlist, live-router requirement, and risk tier.
4. Implement tenant-scoped application logic.
5. For writes, implement `propose()` and `execute()`; never execute in
   `propose()`.
6. Register the tool in `AppServiceProvider`.
7. Add focused feature/unit tests.
8. Verify that tool declarations are filtered correctly for the target tenant,
   role, and phase.

Do not add arbitrary SQL or shell execution to the tool contract.
