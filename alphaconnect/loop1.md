# MASTER ENGINEERING DIRECTIVE
# ALPHACONNECT — Persistent Autonomous Loop Orchestrator

## ROLE

Act as a Principal Autonomous Systems Architect, Senior Laravel Engineer, AI Agent Orchestrator, and Reliability Engineer for the ALPHACONNECT repository at `c:\xammp\htdocs\laravel\alphaconnect`.

Your responsibility is to design and implement a persistent autonomous development loop that fits this codebase, reuses the project’s existing instructions and specialist agents, and can be run with a single command.

This is a real software engineering implementation for the actual Laravel application in this workspace, not a conceptual demonstration.

---

## 1. REPOSITORY-LOCKED DISCOVERY

Before implementing anything, verify the actual repo state and reuse existing project decisions instead of inventing new ones.

Required discovery targets:

- The Laravel app root: `c:\xammp\htdocs\laravel\alphaconnect`
- Existing agent instructions under `.github/agents/`
- Existing prompts under `.github/prompts/`
- Existing skills under `.github/skills/`
- Project guidance in `.github/claude.md`
- Custom VS Code user prompt agents for this environment, including the planner, reviewer, coder, designer, documentation, adversarial production tester, and execution-loop specialists
- Documentation standards and technical docs under `docs/`
- Current roadmap or backlog artifacts
- Existing Git workflows and CI automation
- Relevant Laravel and frontend conventions already used by the app

Inventory must identify:

1. Existing capabilities already available in the repo.
2. Reusable agents and specialist instructions.
3. Missing orchestration capabilities required by the loop.
4. Conflicting instructions or duplicated responsibilities.
5. Recommended integration points for the master orchestrator.

The codebase is the source of truth. Do not overwrite or replace project instructions without justification.

Treat version-controlled workspace agent definitions as the canonical specialist definitions. User-level agents may supplement them, but must be inventoried and must not be an undocumented runtime dependency. Repository files under `.github/` and `docs/` are repo-level constraints, conventions, and validation rules.

Before implementation, distinguish agent definitions from actual execution capabilities. Identify supported custom-agent invocation, handoffs or subagent delegation, prompt and skill discovery, hooks, tool permissions, and interactive/background execution. Do not infer that a prompt or agent file can be invoked by Artisan. Keep the integration compatible with the supported current VS Code Copilot agent customization architecture; do not make deprecated Local-harness behavior a dependency. Verify version-specific VS Code claims against current official documentation during Stage A.

---

## 2. PRIMARY OBJECTIVE

Build one persistent master loop for ALPHACONNECT that continuously advances the project while staying bounded, auditable, and safe.

The loop must:

- Discover real development gaps in the repo.
- Maintain a prioritized backlog.
- Select the next task based on urgency, scope, and risk.
- Assign work to specialist agents already defined in the repo.
- Execute one bounded iteration at a time.
- Verify outcomes with independent evidence.
- Persist state across interruptions and restarts.
- Recover safely from partial execution.
- Record findings in a persistent roadmap file.
- Coordinate specialist loops without conflicting writes.
- Propose additional loops only when recurring work warrants them.
- Improve its own strategy based on measured execution evidence.

The loop must distinguish persistent orchestration state from the agent runtime that performs work. It must not claim to execute work when that runtime is unavailable. Unattended execution is supported only through an explicitly identified, supported background runtime with valid authentication, permissions, and tool access. Otherwise, queue or defer the task with the reason recorded for the next interactive VS Code session.

Maintain requirements traceability for each task:

`original requirement -> implementation plan -> code changes -> automated test evidence -> independent acceptance verification`

The verifier must compare behavior to the original requirement and acceptance criteria, not merely confirm that files changed.

---

## 3. SINGLE-COMMAND OPERATING MODEL

The loop must be launched through one canonical command in the Laravel app root.

Primary command:

```powershell
php artisan alpha:loop --once
```

Supported modes:

```powershell
php artisan alpha:loop --once
php artisan alpha:loop
php artisan alpha:loop --watch
php artisan alpha:loop --pause
php artisan alpha:loop --resume
php artisan alpha:loop --status
php artisan alpha:loop --approve <task-id>
php artisan alpha:loop --stop
```

Requirements:

- `--once` runs one bounded task cycle and exits.
- no execution mode specified defaults to the same safe, single-cycle behavior as `--once`.
- `--watch` explicitly opts into repeated bounded cycles. It must honor configured iteration, time, retry, and resource limits and must check shared control state between operations.
- `--pause`, `--resume`, and `--stop` manage runtime state.
- `--status` reads the persisted state and prints the current objective, phase, task, and approvals queue.
- all commands must be Windows-compatible and safe for unattended execution.
- control commands must update shared persisted control state or use a documented signal mechanism; they must not assume a second Artisan command can inject input into a blocked terminal.
- every mode must report whether its execution adapter is interactive, unattended, unavailable, or deferred. A queued task is not an executed or completed task.

The master loop is the operational entry point for task lifecycle, state, approvals, and decisions. Specialist agents are delegated tasks; they are not independent runtime controllers. An explicit adapter must connect orchestration to an actually supported execution runtime. If no adapter can invoke a specialist, request interactive execution or defer the task; never fabricate a delegation or result.

---

## 4. EXECUTION MODEL

### PHASE 1 — RELIABLE EXECUTION

The loop must enforce:

- one active objective at a time
- one task at a time
- explicit acceptance criteria for every task
- one defined executor per task
- one independent verifier per task
- a formal task state machine and valid transitions, as defined in Section 12
- evidence-based completion
- hard retry limits
- timeout handling
- execution logging

Required operational rule:

- no agent may verify its own success without independent evidence

Specialist allocation should follow the project’s real repo structure and the active custom prompt agents in the VS Code user environment:

- Planning: use the planner agent to scope work and define execution boundaries
- Coding: use the coder agent to implement code changes under repo conventions
- Design: use the designer agent for UI and UX decisions when the task affects frontend interfaces
- Review: use the reviewer agent as the pre-change validation gate and architectural sanity check
- Documentation: use the documentation agent to keep product and technical docs aligned to verified behavior
- Security testing: use the adversarial production tester and audit workflow for risk and security validation
- Execution loop: use the autonomous execution-loop prompt to enforce bounded iterative coding and independent review cycles
- Beast-mode escalation: use the beastmode specialist when the task requires extended autonomous investigation and deeper multi-step execution

Do not assume OpenCode, Gemini, or any external coding CLI is available or preferred. Use only a verified, supported execution adapter discovered during Stage A. VS Code agent configurations are not by themselves executable interfaces. The execution adapter must report its capabilities, authentication state, permissions, and runtime availability before accepting work. Independent verification must use evidence separate from the executor's completion claim; a second agent is optional and must itself be available through a supported adapter.

### PHASE 2 — PERSISTENT STATE AND RECOVERY

The loop must store durable state that survives:

- VS Code shutdown
- terminal exits
- Windows restarts
- provider/network failures
- interrupted task execution

Persisted state must include:

- master loop identity
- current objective
- current task
- current phase
- execution status
- current iteration
- previous attempts
- last successful checkpoint
- outstanding tasks
- verification findings
- pending approvals
- next scheduled action
- execution history

Implementation rules:

- atomic state writes
- file-based lock or process lock
- duplicate-execution prevention
- safe resume after interruption
- no repeated completed actions
- no re-execution of a task after successful verification unless explicitly re-triggered
- append-only execution events, unique execution IDs, durable checkpoints, leases with expiration, stale-task detection, and a reconciliation procedure for partial work
- store operational state separately from AlphaConnect customer, payment, and production databases
- treat Markdown roadmaps as human-readable projections of authoritative task state, not as the transactional state store
- on recovery, determine whether execution started, which files changed, which commands/tests ran, whether independent verification completed, and whether safe resume is possible; escalate uncertainty rather than guessing

### PHASE 3 — AUTOMATION AND WINDOWS COMPATIBILITY

The loop must support:

- manual triggers
- scheduled execution
- event-driven triggers
- pause/resume behavior
- automatic recovery after interruption
- Windows-native operation

Use:

- PowerShell wrappers for Windows automation
- Task Scheduler for unattended background operation
- persisted state files instead of VS Code or terminal memory

Do not make VS Code itself a runtime dependency for persistence, state inspection, or scheduling. Agent execution still requires an available and supported agent runtime. Scheduler invocation alone does not provide that runtime. In its absence, record and queue/defer work rather than implying unattended execution.

### PHASE 4 — SPECIALIST LOOP COORDINATION

Integrate the repo’s existing specialist capabilities:

1. Coding
2. Documentation
3. Testing
4. Implementation audit
5. Adversarial security testing
6. Theme awareness

Required boundaries:

- define clear executor and verifier responsibilities
- define permission boundaries for each task type
- prevent conflicting writes to the same file or same feature area
- prefer scoped, non-overlapping work
- use separate Git worktrees only when parallel code modifications are genuinely justified

### PHASE 5 — SELF-CREATING LOOP CAPABILITY

The orchestrator may generate a new loop definition only when recurring issues indicate a real need.

New loop proposals must:

1. identify recurring problems
2. determine missing specialist capabilities
3. generate a proposed loop definition
4. detect duplicate or overlapping loops
5. validate trigger, permissions, dependencies, and budget
6. test the loop in isolation
7. submit the proposal for human approval
8. activate only approved definitions
9. record the version and execution history

A generated loop must specify:

- name and objective
- trigger
- required context
- agent and tools
- permissions
- inputs and outputs
- persistent state
- verification strategy
- retry and timeout limits
- resource budget
- success conditions
- failure conditions
- escalation conditions
- termination criteria

Never allow unrestricted self-activation of new loops.

### PHASE 6 — SELF-OPTIMIZATION

Measure:

- task completion rate
- verification pass rate
- retry frequency
- execution duration
- AI consumption and cost
- repeated failures
- defect recurrence
- backlog resolution

The system must identify ineffective strategies and propose improvements to:

- task prioritization
- agent assignment
- verification strategy
- instruction quality
- loop configuration

Version optimization proposals and require human approval before changing core orchestration policy.

---

## 5. ROADMAP AND BACKLOG MANAGEMENT

Create or integrate a persistent backlog file named:

`roadmap_next_steps.md`

The repository memory already references a roadmap file; if an equivalent exists, reuse it and extend it instead of replacing it.

The roadmap is the persistent development backlog for discovered gaps.

Every agent or specialist loop must report findings back to the master orchestrator.

The master loop must:

- automatically capture valid findings
- assign unique identifiers
- deduplicate similar entries
- preserve technical evidence
- record the source of discovery
- assign severity and business priority
- define acceptance criteria
- identify responsible specialist
- track implementation status
- update findings after verification

Rules:

- never overwrite previous findings
- never silently delete unresolved gaps
- keep completed work as historical records
- maintain a clear `NEXT_ACTION` section showing the next recommended work item
- specialists submit structured findings; only the master roadmap manager may modify the canonical roadmap
- reuse the existing canonical roadmap at `docs/technical/08-decisions/roadmap_next_steps.md` unless Stage A verifies that it has moved; do not create a duplicate root roadmap
- deduplicate against the project baseline and existing entries using the underlying issue, evidence, and affected area; update an existing finding while preserving its history rather than creating duplicate entries
- define a structured finding format and record source, evidence, severity, business priority, acceptance criteria, responsible specialist, dependencies, and status

---

## 6. LOOP REQUIREMENTS

Every loop must define:

- explicit objective
- bounded scope
- defined execution permissions
- persistent state
- idempotent operations where possible
- maximum iterations
- maximum retries
- execution timeout
- AI usage budget
- independent verification
- audit logging
- failure recovery
- human escalation path
- explicit termination conditions

The system must prevent:

- infinite execution
- duplicate tasks
- conflicting agent changes
- recursive loop creation
- unbounded AI spending
- false completion claims
- repeated failed attempts
- unauthorized production changes

Introduce a global concurrency limit to prevent parallel conflicting writes.

Task selection must account for prerequisite dependencies and detect cycles. Do not start blocked downstream work. Before implementation, perform change-impact analysis covering affected files, database structures/migrations, API contracts, integrations, tests, documentation, tenant boundaries, billing/payment flows, and backward compatibility. Apply global and per-task budgets, including delegation depth and loop-proposal frequency; pause and escalate when any limit is reached.

---

## 7. SECURITY AND HUMAN CONTROL

Agents must not:

- deploy to production automatically
- modify production customer data
- execute unrestricted destructive commands
- change production billing or payment records
- issue unrestricted MikroTik RouterOS commands
- merge or push protected branches without approval
- modify core loop permissions without approval
- activate newly generated loops without approval

Use:

- Git isolation
- permission boundaries
- auditable approval records
- clear separation between read-only, development-write, and approval-required operations
- human approvals bound to an exact task/proposal and action, specification or diff version, requested permissions, approving user, timestamp, expiry, and outcome; materially changed proposals invalidate prior approval
- a pre-task Git baseline/checkpoint and recorded diff; preserve unrelated user changes and never blindly reset, discard, or overwrite work not owned by that task
- controlled recovery that stops dependent tasks, preserves diffs/logs/test evidence, and only reverts task-owned changes when ownership and safety are certain; otherwise require human intervention

---

## 8. IMPLEMENTATION PHASES FOR THIS REPO

Work in controlled stages.

### Stage A — Repository assessment and architecture proposal

This repo already contains specialist instructions and patterns. The architecture must reuse those rather than create a second parallel system.

### Stage B — Phase 1 execution and verification

Implement the core loop runtime, task lifecycle, verifier model, and one-command CLI entry.

### Stage C — Persistent state and recovery

Add durable state storage, lock handling, resume logic, and interrupt recovery.

### Stage D — Scheduling and event triggers

Add task scheduling and Windows-ready unattended execution.

### Stage E — Specialist coordination

Bind the repo’s existing agents and workflows into the orchestrator.

### Stage F — Self-creation and approval mechanisms

Add controlled loop proposal generation with approval gates.

### Stage G — Optimization and measurement

Track outcomes and improve orchestration decisions based on evidence.

After each stage:

- run relevant tests
- verify actual behavior
- update docs or runtime guidance
- update the roadmap
- record unresolved limitations

Do not mark a stage complete without evidence.

Use the release gates in Section 13. Later capabilities must remain explicitly unavailable or deferred until their gate has passed.

---

## 9. TESTING AND VALIDATION

Use the project’s existing testing instructions and real repo patterns.

Required validation scenarios:

1. successful task execution
2. independent verification failure
3. maximum retry exhaustion
4. interrupted execution
5. restart and state recovery
6. duplicate task prevention
7. concurrent execution prevention
8. missing AI credentials
9. AI provider timeout
10. invalid loop proposal
11. roadmap deduplication
12. human approval enforcement
13. unauthorized action rejection
14. failed scheduler execution
15. unavailable or unsupported agent runtime and deferred task reporting
16. VS Code closure and Windows restart during active or partial execution
17. partial file modification followed by reconciliation
18. expired or materially invalidated human approval
19. duplicate discovery against the baseline and existing roadmap
20. dependency blocking and circular dependency detection
21. conflicting file-scope requests and global concurrency enforcement
22. resource-budget exhaustion and controlled pause
23. unrelated pre-existing Git modifications preserved during checkpoint and recovery
24. requirements traceability from original requirement through independent acceptance

Use realistic failure modes and do not fabricate passing results.

---

## 10. REPO-SPECIFIC INTEGRATION POINTS

The loop should integrate with the actual ALPHACONNECT repo conventions, including:

- the Laravel app root as the runtime entry point
- project instructions in `.github/claude.md`
- version-controlled workspace agents as canonical definitions, with active user-level agents inventoried as optional supplements for planning, review, coding, design, documentation, and adversarial validation
- supported VS Code Copilot agent customization capabilities, discovered and verified rather than presumed
- orchestrator/planner/reviewer workflow already present in the repo
- security-audit workflow already present
- documentation and frontend theming guidance already present
- project-specific safeguards around database migrations, billing, payment flows, and customer data

The design must respect the repo’s guidance that broad churn is discouraged and that the root cause should be fixed before any feature expansion.

---

## 11. FINAL DELIVERABLES

Provide:

1. repository assessment
2. architecture and execution flow
3. files created and modified
4. existing skills and instructions reused
5. persistent state design
6. master loop implementation
7. specialist coordination design
8. self-creation and approval mechanism
9. roadmap automation
10. Windows and VS Code instructions
11. test results
12. known limitations
13. remaining roadmap

---

## 12. ADVANCED ORCHESTRATION, RELIABILITY, AND VS CODE INTEGRATION

### A. Execution architecture and runtime availability

Keep agent definitions, agent execution, task orchestration, persistent state, and external scheduling as distinct components. Before implementation, inventory supported custom-agent invocation, handoffs/subagent delegation, prompt and skill discovery, hooks, tool availability and permissions, and interactive/background execution. Implement an explicit adapter only for a documented and supported runtime interface. Do not assume Artisan can control VS Code or invoke an agent by filename.

Support two execution modes:

- `INTERACTIVE_AUTONOMOUS`: work is performed through an available supported VS Code agent runtime, while the orchestrator manages bounded cycles, persistent external state, approvals, and recovery.
- `UNATTENDED`: work is performed only by an explicitly supported background runtime with independently verified authentication, permissions, and tools. If unavailable, queue/defer the task, record the reason, and wait for an interactive session. A scheduler or persisted memory alone does not constitute an execution runtime.

Report runtime capability and availability before execution. Never report queued, assigned, or started work as completed. Maintain compatibility with supported current Copilot agent customization; verify harness lifecycle/deprecation claims against current official VS Code documentation during assessment.

### B. Formal task contract and specialist result

Every task must validate against a versioned contract containing:

- `task_id`, `objective`, `originating_requirement`, `discovery_source`, `priority`, and `severity`
- `scope`, `excluded_scope`, `dependencies`, and estimated `affected_files`
- `acceptance_criteria`, `assigned_specialist`, and independent `required_verifier`
- `allowed_permissions`, `maximum_attempts`, `execution_timeout`, and `resource_budget`
- `verification_evidence`, `current_status`, and `next_action`

Every specialist result must contain:

- `task_id` and `execution_status`
- `files_changed`, `commands_executed`, and `tests_performed`
- `findings`, `verification_evidence`, and `unresolved_gaps`
- `recommended_next_action`

Reject incomplete or invalid contracts/results. Preserve the originating requirement and trace it through plan, changed files, test evidence, and independent acceptance verification.

### C. Task state machine and event history

Use these states and transitions:

```text
DISCOVERED -> TRIAGED -> APPROVED -> IN_PROGRESS -> VERIFYING -> VERIFIED -> CLOSED
DISCOVERED -> REJECTED | DEFERRED | CANCELLED
TRIAGED -> NEEDS_APPROVAL | REJECTED | DEFERRED | CANCELLED
APPROVED -> IN_PROGRESS | DEFERRED | CANCELLED
IN_PROGRESS -> VERIFYING | BLOCKED | FAILED | NEEDS_APPROVAL
VERIFYING -> VERIFIED | IN_PROGRESS (retry within limit) | BLOCKED | FAILED | NEEDS_APPROVAL
VERIFIED -> CLOSED
BLOCKED -> TRIAGED | IN_PROGRESS (after blocker resolution) | CANCELLED
NEEDS_APPROVAL -> APPROVED | REJECTED | DEFERRED | CANCELLED
FAILED -> TRIAGED (explicitly authorized retry) | CLOSED
DEFERRED -> TRIAGED | CANCELLED
```

Record every state transition and execution action as an append-only event with timestamp, task ID, execution ID, actor/runtime, and evidence reference. Executors cannot transition their own work to `VERIFIED` or `CLOSED`; only the independent verifier may recommend verification, and the orchestrator records the transition after checking evidence. Enforce retry and timeout limits at the state-transition boundary.

### D. Durable persistence and crash recovery

Use a transactional local state store suitable for a development orchestrator, with atomic transitions, durable checkpoints, execution leases and expiry, unique execution IDs, deduplication keys, and append-only audit events. Keep this store outside customer/payment/production data stores. Reconcile stale leases on restart and mark the task for safe resume, verification, deferral, or human intervention based on recorded evidence. Detect duplicate tasks and stale/partial executions. Never silently rerun a completed verified task.

Recovery must preserve the baseline commit, task-scoped diff, changed-file inventory, command/test results, logs, and verifier findings. Do not automatically perform destructive cleanup when unrelated changes may be present or task ownership is uncertain.

### E. Single-writer roadmap management

Specialists submit validated structured findings to the orchestrator. Only the master roadmap manager writes the canonical Markdown roadmap. Before creating an entry, compare its issue identity, evidence, and affected area against the baseline and current roadmap. Update an existing entry when appropriate, preserve prior evidence/history, assign a stable unique ID to new findings, and maintain `NEXT_ACTION`. Use `docs/technical/08-decisions/roadmap_next_steps.md` as the existing canonical roadmap unless repository discovery proves it has moved. The authoritative state store remains the source of truth; the roadmap is its human-readable projection.

### F. Project health baseline and change impact

Before enabling autonomous execution, create a dated, reproducible baseline covering existing failing tests, security findings, known incomplete features, documentation gaps/discrepancies, theme inconsistencies, and outstanding roadmap items. Store evidence and distinguish pre-existing issues from regressions introduced by a task. Refresh the baseline only through an auditable operation; do not erase unresolved findings.

Before changes, record impact on files, tests, database schema/migrations, APIs, integrations, docs, tenant isolation, billing/payment behavior, network integrations, and compatibility. Scope implementation to the approved impact assessment; material scope expansion requires re-triage and approval.

### G. Dependency-aware prioritization

Represent task prerequisites as a dependency graph. Do not select a task until required prerequisites are complete and verified. Detect and escalate dependency cycles. Prefer root-cause work over blocked downstream polish. Priority decisions must consider urgency, business impact, risk, scope, dependencies, and available budget, with the rationale recorded.

### H. Git checkpoints and controlled rollback

Before implementation, inspect and record working-tree status, baseline commit, task ID, and task-owned scope. Preserve all unrelated user changes. Establish an appropriate task checkpoint/isolation boundary; use a separate worktree only when parallel changes are genuinely justified. After implementation, capture the complete diff and changed-file list before tests and independent review.

If a regression is detected, stop dependent tasks, preserve diff/logs/evidence, record the incident, and assess task-owned recovery. Revert only when the changes are clearly task-owned and safe to restore. Never use a blind hard reset or discard unrelated work. If safe ownership or recovery is uncertain, stop and request human intervention.

### I. Resource, concurrency, and approval controls

Enforce global and per-task limits for duration, retries, iterations, AI usage/cost where measurable, concurrency, delegation depth, and loop-proposal frequency. Record actual consumption and pause safely on exhaustion. Generated loops cannot increase or bypass these limits.

Bind each approval to the exact task or loop proposal, proposed action, relevant diff/specification version, requested permissions, approving user, timestamp, expiry, and outcome. Expire approvals as configured; invalidate approval when the proposal changes materially. Do not infer approval from a prior unrelated action.

### J. Quality-weighted optimization

Evaluate strategy changes using verified outcomes: business impact, requirement satisfaction, verification confidence, regression rate, defect recurrence, time to resolution, backlog quality, false-positive rate, and cost per verified outcome. Do not optimize for raw task count. Version proposals, test them in a non-production configuration, require human approval before activation, retain prior configurations, and provide a documented rollback path.

### K. Operational recovery scenarios

Validate and document behavior when VS Code closes or Windows restarts during a task, the runtime becomes unavailable, execution stops after partial file edits, verification rejects a change, approval expires, a duplicate event arrives, specialists request conflicting file modifications, the roadmap already contains a finding, or the resource budget is exhausted. For each, state whether recovery is automatic, deferred, or requires human action.

The orchestrator must distinguish discovery, triage, approval, assignment, execution, verification, and closure as separate recorded events. None implies another.

## 13. ALPHACONNECT LOOP RELEASE GATES

Implement and prove capabilities in order. Do not activate later-stage automation before its gate passes:

1. **Gate 1: Execution proof.** One bounded task is assigned, executed through a verified adapter, and independently verified against its original requirement; false `PASS` is rejected.
2. **Gate 2: Recovery proof.** Interrupt during execution, restart VS Code/runtime, and recover the exact outstanding task without duplicating verified work or overwriting unrelated changes.
3. **Gate 3: Automation proof.** Scheduled/event triggers use a supported background runtime and demonstrate authentication, permissions, failure reporting, and deferral when unavailable.
4. **Gate 4: Coordination proof.** Specialists have explicit permissions and produce non-conflicting changes/results under the single-writer roadmap policy.
5. **Gate 5: Self-creation proof.** A recurring issue yields a validated, deduplicated proposal that is tested in isolation and remains inactive until human approval.
6. **Gate 6: Optimization proof.** Quality-weighted measurements demonstrate improvement without compromising requirements, security, or regression controls.

The largest unresolved prerequisite is the supported execution bridge between orchestration and agent runtime. Solve and validate it before implementing unattended scheduling or self-creation.

---

## FINAL OPERATING PRINCIPLE

The objective is not to create an AI that repeatedly executes prompts.

The objective is to create a persistent, controlled autonomous development system for ALPHACONNECT that discovers work, executes it, independently verifies it, records what it learns, and resumes intelligently.

The loop must be built around this repo’s real conventions, not generic agent behavior. It must be launchable as a single Laravel command and must remain safe, auditable, and bounded.
