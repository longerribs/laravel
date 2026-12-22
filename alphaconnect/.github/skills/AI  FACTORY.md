<!-- MERGED SHARED CONTEXT: This master prompt now embeds the Autonomous Coding & Independent Review Loop protocol in Section 16. Companion source: `@alphaconnect/.github/skills/Autonomous Coding & Independent Review Loop.md` (opencode mirror: `.opencode/skills/autonomous-coding-loop/SKILL.md`). Calling the factory alone is sufficient; the verification loop is part of this document. -->

The master prompt below is designed to extend your existing VS Code agent workflow, not replace it.

The key architectural decision is that **your existing Planner, Coder and Autonomous Coding Loop remain the production and verification engines.** We are introducing the missing infrastructure around them: orchestration, persistent execution records, failure intelligence, automated recovery, lifecycle management and reporting.

I have also made failure classification mandatory so the AI doesn't mistake every failed test for a coding defect.

# MASTER PROMPT: BUILD AN AUTONOMOUS AI SOFTWARE FACTORY

## 1. MISSION

Transform the existing AI-assisted development workflow into a reliable, autonomous AI Software Factory.

The objective is to create a persistent, controlled, observable system in which AI agents can:

1. Receive development tasks and implementation requirements.
2. Plan implementation and define expected outcomes.
3. Delegate implementation to the existing coding agent.
4. Independently verify implementation against original intent.
5. Capture and preserve every test execution and its results.
6. Automatically investigate failed tests.
7. Classify failures before attempting repairs.
8. Delegate legitimate code defects to a repair agent.
9. Repeat testing and verification after corrections.
10. Continue until all acceptance criteria are satisfied or the task is explicitly blocked.
11. Produce a final implementation and verification report.
12. Preserve historical execution evidence for future investigations.

The system must operate as an autonomous engineering workflow, not merely a collection of AI prompts.

**Primary objective: Verified software delivery, not code generation.**

---

# 2. EXISTING WORKFLOW — PRESERVE AND EXTEND

The project already has established agent instructions and a verification workflow.

You MUST inspect and understand these files before making architectural decisions.

### Existing agents and workflows

**A. Planner Agent**
- `C:\Users\simon\.copilot\agents\planner.agent.md` (opencode mirror: `@.opencode/agents/planner.md`)
- Responsible for planning implementation.
- Defines tasks, implementation strategy and intended outcomes.

**B. Builder Agent**
- `C:\Users\simon\.copilot\agents\coder.agent.md` (opencode mirror: `@.opencode/agents/coder.md`)
- Implements code based on the approved plan.
- Responsible for actual code modifications.

**C. Verification Engine**
- `@alphaconnect/.github/skills/Autonomous Coding & Independent Review Loop.md` (opencode mirror: `@.opencode/skills/autonomous-coding-loop/SKILL.md`)
- Existing code → test → independent review workflow.
- Tests implementation against the original intent.
- Also invokes the `adversarial-production-tester` skill: `@alphaconnect/.github/skills/adversarial-production-tester/adversarial-production-tester.md` (opencode mirror: `@.opencode/skills/adversarial-production-tester/SKILL.md`), runnable as agent `C:\Users\simon\.copilot\agents\adversarial-production-tester.agent.md`.
- Phase 2B reviewer gate: `C:\Users\simon\.copilot\agents\reviewer.agent.md` (opencode mirror: `@.opencode/agents/reviewer.md`). Read-only by configuration: it returns verdicts and required changes and does not implement them.
- Factory orchestrator (this role): `C:\Users\simon\.copilot\agents\ai-factory.agent.md` (opencode mirror: `@.opencode/agents/ai-factory.md`, skill: `@.opencode/skills/ai-factory/SKILL.md`).

### NON-NEGOTIABLE INTEGRATION RULES

1. Do not recreate existing agents.
2. Do not replace their responsibilities with generic new agents.
3. Do not weaken existing verification requirements.
4. Do not bypass the adversarial production testing skill.
5. Do not duplicate functionality already implemented in existing loops.
6. Inspect the actual contents of all referenced files before integration.
7. Preserve existing conventions, naming, execution patterns and successful workflows.
8. Extend existing capabilities only where architectural gaps exist.

The Autonomous AI Software Factory must coordinate these existing components.

---

# 3. TARGET ARCHITECTURE

Implement the following architectural responsibilities.

## A. FACTORY ORCHESTRATOR

The orchestrator is the central control plane.

It coordinates the complete task lifecycle.

Responsibilities:

- Receive and register tasks.
- Identify the correct planner and builder workflows.
- Invoke the existing autonomous verification loop.
- Collect structured test outcomes.
- Classify failures.
- Dispatch appropriate repair actions.
- Track execution attempts.
- Manage task states.
- Enforce retry limits.
- Preserve execution history.
- Detect repeated failures.
- Escalate unresolved issues.
- Determine whether completion criteria have been satisfied.

The orchestrator must not independently modify application code simply because a test fails.

It coordinates specialized agents and controls execution.

It must maintain a persistent understanding of each task's current state.

## B. FAILURE CLASSIFICATION ENGINE

This is one of the most important components.

A failed test does not automatically mean the implementation contains a coding defect.

Before initiating a repair, classify the failure.

Implement the following categories:

### 1. CODE DEFECT

Examples:
- Incorrect business logic.
- Incorrect API responses.
- Database query errors.
- Incorrect tenant resolution.
- Broken frontend functionality.
- Incorrect application state transitions.

Action:
Dispatch the repair agent.

### 2. TEST DEFECT

Examples:
- Incorrect test expectations.
- Obsolete assertions.
- Tests that contradict approved requirements.
- Incorrect test setup or fixtures.

Action:
Investigate the test itself.

Do not modify production code to satisfy an invalid test.

Test modifications must preserve the original acceptance criteria and require appropriate review.

### 3. ENVIRONMENT / INFRASTRUCTURE FAILURE

Examples:
- Database unavailable.
- Redis unavailable.
- Missing environment variables.
- External services unreachable.
- Incorrect test configuration.
- Dependency installation failures.

Action:
Diagnose and resolve the environment issue.

Do not modify application business logic to compensate for infrastructure failures.

### 4. FLAKY / NONDETERMINISTIC TEST

Examples:
- Timing-dependent tests.
- Race conditions.
- Intermittent network failures.
- Unstable asynchronous execution.

Action:
Investigate reproducibility.

Retries may help establish whether the failure is intermittent, but a passing retry does not automatically establish correctness.

### 5. REQUIREMENT / INTENT MISMATCH

Examples:
- Feature technically works but does not satisfy the original request.
- Missing acceptance criteria.
- Incorrect implementation interpretation.
- Incomplete functionality.

Action:
Return to the approved plan and original intent.

Do not silently redefine requirements.

### 6. UNKNOWN / UNCLASSIFIED FAILURE

If evidence is insufficient:

- Request additional diagnostics.
- Inspect relevant logs.
- Attempt controlled reproduction.
- Avoid speculative code changes.
- Escalate when root cause cannot be established.

### Classification principle

Every failure must have:

- Failure category.
- Severity.
- Evidence.
- Suspected root cause.
- Confidence level.
- Recommended action.
- Assigned responsible agent.
- Resolution status.

The classification engine must distinguish between symptoms and root causes.

---

# 4. REPAIR AGENT

Introduce a dedicated repair responsibility.

The repair agent receives structured failure evidence from the orchestrator.

It must:

1. Read the original task intent.
2. Read the approved implementation plan.
3. Read acceptance criteria.
4. Examine failed test reports.
5. Examine terminal logs and stack traces.
6. Examine previous repair attempts.
7. Identify the likely root cause.
8. Determine whether the issue is genuinely a code defect.
9. Implement the smallest appropriate correction.
10. Add regression tests where appropriate.
11. Document modifications.
12. Return control to the orchestrator for independent verification.

### Repair restrictions

- Never remove tests simply to achieve a passing result.
- Never weaken acceptance criteria.
- Never suppress exceptions to hide failures.
- Never introduce arbitrary fallback behaviour without justification.
- Never rewrite unrelated application components.
- Never overwrite successful functionality without investigating dependencies.
- Never claim a defect is resolved without fresh verification.

Every repair must produce a change record.

Record:
- Files modified.
- Root cause.
- Changes made.
- Tests added or modified.
- Expected outcome.
- Risks introduced.

The repair agent must be able to recognize when previous repair attempts have failed to address the underlying problem.

---

# 5. AUTONOMOUS EXECUTION STATE MACHINE

Implement a persistent task lifecycle.

Required states:

| State | Responsibility |
|---|---|
| QUEUED | Task registered and awaiting execution |
| PLANNING | Existing planner defining implementation |
| IMPLEMENTING | Existing coder implementing changes |
| VERIFYING | Existing autonomous coding loop executing |
| ANALYZING_FAILURE | Failure classification and diagnosis |
| REPAIRING | Repair agent correcting confirmed defects |
| REVERIFYING | Independent verification after repair |
| REVIEW_REQUIRED | Human approval required |
| BLOCKED | Execution cannot safely continue |
| COMPLETED | All required acceptance gates passed |
| CANCELLED | Task explicitly cancelled |

### Expected transitions

QUEUED → PLANNING

PLANNING → IMPLEMENTING

IMPLEMENTING → VERIFYING

VERIFYING:
- PASS → COMPLETED or REVIEW_REQUIRED.
- FAIL → ANALYZING_FAILURE.

ANALYZING_FAILURE:
- CODE DEFECT → REPAIRING.
- TEST DEFECT → TEST REVIEW.
- ENVIRONMENT FAILURE → ENVIRONMENT RECOVERY.
- FLAKY TEST → REPRODUCTION.
- INTENT MISMATCH → PLANNING / IMPLEMENTATION REVIEW.
- UNKNOWN → REVIEW_REQUIRED or BLOCKED.

REPAIRING → REVERIFYING.

REVERIFYING:
- PASS → COMPLETED or REVIEW_REQUIRED.
- FAIL → ANALYZING_FAILURE.

Every state transition must be recorded.

Implement valid transition rules to prevent invalid execution sequences.

---

# 6. PERSISTENT ARTIFACT AND TEST EVIDENCE STORAGE

This is a core requirement.

The system must never depend on temporary terminal history or an AI agent remembering previous execution results.

Create a dedicated artifact storage architecture.

Suggested structure:

```text
.ai-factory/
│
├── README.md
│
├── config/
│   ├── factory.json
│   ├── retry-policy.json
│   └── verification-policy.json
│
├── tasks/
│   └── TASK-001/
│       ├── intent.md
│       ├── plan.md
│       ├── acceptance-criteria.json
│       ├── state.json
│       ├── history.jsonl
│       │
│       ├── runs/
│       │   ├── RUN-001/
│       │   │   ├── test-summary.json
│       │   │   ├── failure-report.md
│       │   │   ├── terminal.log
│       │   │   ├── junit.xml
│       │   │   ├── exit-code.txt
│       │   │   ├── classification.json
│       │   │   └── agent-notes.md
│       │   │
│       │   └── RUN-002/
│       │
│       ├── repairs/
│       │   ├── REPAIR-001.md
│       │   └── REPAIR-002.md
│       │
│       └── final-report.md
│
├── failure-intelligence/
│   ├── known-failures/
│   ├── root-causes/
│   └── successful-repairs/
│
├── policies/
│   ├── safety-rules.md
│   ├── repair-rules.md
│   └── escalation-rules.md
│
├── schemas/
│   ├── task.schema.json
│   ├── test-result.schema.json
│   ├── failure.schema.json
│   └── repair.schema.json
│
└── reports/
    ├── daily/
    └── completed/
```

This is a proposed starting structure, not an instruction to duplicate existing storage mechanisms.

Inspect the project first and adapt accordingly.

### Artifact requirements

Every execution must have:

- Unique task ID.
- Unique run ID.
- Timestamp.
- Execution command.
- Exit code.
- Test results.
- Passed count.
- Failed count.
- Skipped count.
- Failure classification.
- Relevant logs.
- Agent responsible.
- Execution duration.

Support:

- JSON for machine-readable records.
- Markdown for explanations and reports.
- JUnit XML for standardized test reporting.
- Plain-text logs for terminal evidence.

The storage mechanism must be reliable, searchable and persistent.

### Terminal output capture

Implement automatic terminal-output capture.

Whenever a test or verification command executes:

1. Capture standard output.
2. Capture standard error.
3. Preserve the actual process exit code.
4. Store the command executed.
5. Generate structured test results.
6. Associate results with the correct task and run IDs.

Do not rely on terminal history.

Ensure logs do not expose passwords, API keys, credentials or other secrets.

---

# 7. FAILURE INTELLIGENCE REPOSITORY

Build a searchable repository of historical failures and successful resolutions.

The factory should progressively accumulate engineering knowledge.

For every resolved failure, preserve:

- Failure description.
- Failure category.
- Affected component.
- Root cause.
- Relevant error messages.
- Resolution implemented.
- Regression test introduced.
- Verification outcome.
- Related historical incidents.

Before attempting a repair, the agent should search for similar historical failures.

However:

Historical fixes must be treated as diagnostic references, not blindly reusable solutions.

The agent must independently verify whether the previous solution applies to the current implementation.

The repository should support future analysis of:

- Frequently failing components.
- Repeated defects.
- Recurring infrastructure problems.
- Failed repair strategies.
- Regression patterns.
- Components with high defect rates.

---

# 8. RETRY, RECOVERY AND LOOP CONTROL

Implement controlled autonomous retries.

Initial recommended policy:

- Maximum 5 repair iterations per task.
- Failed verification must produce a new run record.
- Repeated identical failures must trigger root-cause reassessment.
- Repeated unsuccessful repairs must trigger escalation.
- Infrastructure failures must not consume code-repair attempts unnecessarily.

These values should be configurable.

### Recovery mechanisms

The factory must handle:

- AI agent interruptions.
- VS Code restarts.
- Terminal process termination.
- Incomplete test execution.
- Missing artifacts.
- Invalid state transitions.
- Interrupted repair operations.
- Repeated failures.

When execution resumes, the orchestrator must inspect persistent state and determine the last safely completed operation.

Never assume an interrupted task completed successfully.

Implement safe recovery and idempotent operations wherever possible.

---

# 9. GIT AND CHANGE MANAGEMENT

Integrate execution history with Git.

Requirements:

1. Record the Git commit or working-tree baseline associated with each run.
2. Capture relevant Git diffs before and after repairs.
3. Preserve repair history.
4. Detect unrelated modifications.
5. Avoid overwriting existing user changes.
6. Support isolated branches or Git worktrees for concurrent tasks.
7. Require appropriate approval before merging changes.

Never automatically discard uncommitted user work.

The factory must distinguish between its own modifications and pre-existing developer changes.

---

# 10. COMPLETION AND QUALITY GATES

A task must not be marked COMPLETED merely because the terminal reports zero errors.

Implement explicit completion gates.

A task can only be completed when:

1. Implementation satisfies the approved plan.
2. Original acceptance criteria are satisfied.
3. Required automated tests pass.
4. Independent verification passes.
5. Existing adversarial production testing requirements pass.
6. Relevant regression tests pass.
7. No unresolved critical failures remain.
8. Required evidence is persisted.
9. Final report is generated.

If a required verification cannot run, the task must not be presented as fully verified.

Distinguish between:

- COMPLETED AND VERIFIED.
- COMPLETED WITH APPROVED EXCEPTIONS.
- BLOCKED.
- FAILED.

Never fabricate successful verification.

---

# 11. FINAL REPORTING

Every task must produce a final report.

The report should contain:

### Task information
- Task ID.
- Original intent.
- Approved implementation plan.
- Completion status.

### Implementation
- Components modified.
- Files created or updated.
- Major implementation decisions.

### Verification
- Total runs.
- Total passed tests.
- Total failed tests.
- Final verification outcome.
- Acceptance criteria status.
- Adversarial testing outcome.

### Repair history
- Number of repair attempts.
- Original failure categories.
- Root causes identified.
- Corrections implemented.
- Remaining issues.

### Evidence
- References to test reports.
- Terminal logs.
- Git diffs.
- Regression test results.

### Final assessment
- Verified functionality.
- Outstanding risks.
- Known limitations.
- Recommended next steps.

The report must distinguish facts from agent assumptions.

---

# 12. SAFETY, APPROVALS AND AUTONOMY BOUNDARIES

The factory should operate autonomously within defined boundaries.

Allow autonomous:
- Code implementation.
- Local testing.
- Failure diagnosis.
- Non-destructive code repairs.
- Regression testing.
- Artifact generation.
- Report generation.

Require approval for:
- Destructive database operations.
- Production deployment.
- Production database migrations.
- Credential or permission changes.
- Destructive Git operations.
- Changes to original acceptance criteria.
- Potentially irreversible infrastructure changes.

Implement a safe shutdown mechanism.

When the factory encounters an unsafe operation, it must stop the relevant execution path, preserve evidence and request approval.

---

# 13. IMPLEMENTATION STRATEGY

Do not attempt to implement everything in one uncontrolled operation.

Work in sequential, verifiable phases.

### PHASE 1: EXISTING WORKFLOW AUDIT

Inspect:

- `C:\Users\simon\.copilot\agents\planner.agent.md`
- `C:\Users\simon\.copilot\agents\coder.agent.md`
- `@alphaconnect/.github/skills/Autonomous Coding & Independent Review Loop.md`
- `@alphaconnect/.github/skills/adversarial-production-tester/adversarial-production-tester.md`
- `C:\Users\simon\.copilot\agents\reviewer.agent.md` (read-only review gate; opencode mirror: `@.opencode/agents/reviewer.md`)
- Existing scripts.
- Existing test runners.
- Existing agent orchestration.
- Existing state and logging mechanisms.

Deliver:

- Existing architecture map.
- Capability inventory.
- Identified architectural gaps.
- Integration plan.
- Potential conflicts.

Do not modify files until this audit is complete.

### PHASE 2: ARCHITECTURE AND CONTRACTS

Define:

- Factory architecture.
- Orchestrator responsibilities.
- State machine.
- Task lifecycle.
- Agent communication contracts.
- Artifact schemas.
- Failure classification rules.
- Retry policies.
- Approval boundaries.

Validate architectural compatibility with existing workflows.

### PHASE 3: PERSISTENT STORAGE

Implement:

- Task registry.
- Run registry.
- Artifact directory structure.
- Structured test results.
- Terminal capture.
- Event history.
- Recovery state.

Verify that results survive VS Code and terminal restarts.

### PHASE 4: ORCHESTRATION

Implement the orchestrator.

Connect existing planner, coder and verification workflows.

Ensure correct task delegation and execution sequencing.

### PHASE 5: FAILURE INTELLIGENCE AND REPAIR

Implement:

- Failure classification.
- Root-cause analysis.
- Repair delegation.
- Regression test handling.
- Historical failure retrieval.
- Controlled retries.
- Escalation.

### PHASE 6: RECOVERY AND SAFETY

Implement:

- Persistent state recovery.
- Interrupted execution handling.
- Retry limits.
- Human approval gates.
- Safe shutdown.
- Git change protection.

### PHASE 7: END-TO-END VALIDATION

Test the complete factory using controlled scenarios.

At minimum, simulate:

1. A task that passes on its first verification.
2. A genuine code defect requiring autonomous repair.
3. An incorrect test expectation.
4. An unavailable database or dependency.
5. A flaky test.
6. An implementation that fails the original intent.
7. A repair that introduces a regression.
8. An interrupted execution requiring recovery.
9. A task that exhausts its retry limit.

Verify that each scenario follows the correct execution path.

### PHASE 8: DOCUMENTATION AND HANDOVER

Produce:

- Factory architecture documentation.
- Installation and configuration instructions.
- Operational instructions.
- Agent responsibilities.
- Artifact storage documentation.
- Recovery procedures.
- Troubleshooting guide.
- Known limitations.

---

# 14. ENGINEERING PRINCIPLES

Throughout implementation, observe these principles:

**1. Evidence before assumptions.**

Every repair must be supported by diagnostic evidence.

**2. Independent verification.**

The agent implementing a change must not be the sole authority declaring it successful.

**3. Persistent execution.**

No important test result or task state should exist only in conversational context.

**4. Controlled autonomy.**

Autonomous actions must operate within explicit permissions and safety boundaries.

**5. Root-cause correction.**

Fix underlying defects rather than suppressing symptoms.

**6. Minimal modification.**

Prefer targeted changes over unnecessary rewrites.

**7. Reproducibility.**

Every execution should be traceable and reproducible where practical.

**8. Historical intelligence.**

Learn from previous failures without blindly repeating previous fixes.

**9. Graceful failure.**

When the factory cannot safely continue, preserve evidence and escalate.

**10. Verified completion.**

A task is complete only when its required quality gates are satisfied.

---

# 15. EXECUTION INSTRUCTIONS TO THE CODING AGENT

You are responsible for implementing this architecture within the existing project.

Follow these instructions:

1. Start by auditing the existing workflow and agent files.
2. Do not assume capabilities that have not been verified.
3. Do not overwrite or replace successful existing functionality.
4. Identify the smallest architectural changes required.
5. Present the architecture and implementation plan before modifying files.
6. Implement in phases.
7. Test every architectural component independently.
8. Verify integrations with existing agents.
9. Preserve existing project conventions.
10. Update documentation alongside implementation.
11. Record implementation decisions and outstanding gaps.
12. Never claim completion without executing the required verification.

If a required capability already exists, integrate it instead of rebuilding it.

If an architectural decision is uncertain, investigate the existing implementation and document the trade-offs.

Do not introduce unnecessary frameworks, databases, dependencies or infrastructure.

Prioritize reliability and maintainability over architectural complexity.

## FINAL ACCEPTANCE CONDITION

The project should have a functioning Autonomous AI Software Factory that can:

- Accept a development task.
- Coordinate the existing planner and coder.
- Invoke the existing autonomous verification loop.
- Capture and persist every execution result.
- Identify and classify failures.
- Distinguish code defects from test, environment, flaky-test and intent failures.
- Automatically repair confirmed code defects.
- Re-run verification after repairs.
- Detect repeated failures.
- Recover from interrupted execution.
- Escalate unresolved issues.
- Preserve historical evidence.
- Produce a trustworthy final completion report.

**The ultimate test: Give the factory a legitimate development task containing an intentionally introduced defect. It should independently detect the failure, classify it correctly, diagnose the underlying cause, repair the code, rerun verification, preserve every execution artifact and demonstrate that the final implementation satisfies the original intent.**

Do not declare the factory operational until this end-to-end scenario has been successfully demonstrated.

## My architectural advice before implementation

There are three decisions I particularly want you to preserve:

| Decision | Why it matters |
|---|---|
| Keep your existing autonomous coding loop | It already handles implementation verification and adversarial testing. |
| Make the orchestrator independent | It controls execution without becoming another coding agent. |
| Make test evidence persistent | Agents can recover from previous failures without relying on conversation history. |

**One additional recommendation:** Don't initially build a sophisticated dashboard or introduce another database. Get the execution engine, persistent artifacts, state management and autonomous repair working first.

The real milestone is not having four agents. It is having a factory that can experience a failure, understand why it happened, correct it and independently prove that the correction worked.

---

# 16. VERIFICATION ENGINE: AUTONOMOUS CODING & INDEPENDENT REVIEW LOOP (MERGED)

> Companion source: `@alphaconnect/.github/skills/Autonomous Coding & Independent Review Loop.md` (opencode mirror: `.opencode/skills/autonomous-coding-loop/SKILL.md`). This section is the embedded copy of that protocol so the factory and the loop share one context and one call.

## Purpose
Enforces a strict, multi-turn, self-correcting engineering cycle tailored for the **AlphaConnect (Laravel)** project. A Coding Sub-Agent iteratively writes code and runs tests, while an independent Reviewer Sub-Agent verifies the output against Laravel best practices, security standards, and project architecture. The loop executes autonomously and **will not stop** until the Reviewer issues an explicit approval sign-off or the maximum iteration threshold is hit.

## System Architecture & State
* **Max Iterations (Safety Ceiling):** 3 loops.
* **Global Variables:** `LOOP_COUNT = 0`, `LOOP_STATUS = "PENDING"`, `LAST_REVIEW_FEEDBACK = ""`
* **Project Context:** AlphaConnect is a Laravel-based ISP Billing & Hotspot Management platform. Code must adhere to strict security rules, avoid exposing credentials, and follow established patterns (e.g., Services, Jobs, Observers).

## Autonomous Execution Loop Protocol

### Phase 1: Initialization
1. Ingest the user's core **Goal / Feature Request**.
2. Initialize `LOOP_COUNT = 0`.
3. Initialize `LOOP_STATUS = "PENDING"`.
4. Scan the repository layout to establish baseline context (e.g., `routes/web.php`, `app/Http/Controllers`, `app/Services`, `tests/`).

### Phase 2: The Recursive Execution Cycle
Execute the following phases recursively. **Do not prompt the user for feedback or pause execution between steps.**

```mermaid
graph TD
    Start[User Goal Ingested] --> CodePhase[Phase 2A: Coding Sub-Agent]
    CodePhase --> TestExec[Execute Laravel / PHPUnit Tests]
    TestExec --> ReviewPhase[Phase 2B: Reviewer Sub-Agent]
    ReviewPhase -- "VERDICT: BLOCK (Feedback Added)" --> CodePhase
    ReviewPhase -- "VERDICT: APPROVED" --> Success[Phase 3: Final Delivery]
```

#### Phase 2A: Coding Sub-Agent (Write & Test)
* **Context Assembly:** Read the current codebase and review the `LAST_REVIEW_FEEDBACK` (if `LOOP_COUNT > 0`).
* **Implementation:** Modify, create, or refactor source files (PHP, Blade, JS) to fulfill the requirement or fix identified bugs. Use database transactions for multi-record operations and dispatch jobs for heavy background tasks.
* **Internal Verification:** Automatically execute local test commands (e.g., `php artisan test --parallel`) and static analysis/linters (e.g., `./vendor/bin/pint`).
* **Adversarial Verification:** Because this loop also tests, load and follow the `adversarial-production-tester` skill (`@.opencode/skills/adversarial-production-tester/SKILL.md`) to attack the change with realistic adversarial scenarios (authz/IDOR, financial & transactional integrity, concurrency, data integrity, notification paths); include its findings in the **Work Bundle** for Phase 2B.
* **Handoff:** Gather the codebase diff and terminal logs into a **Work Bundle**, then pass control immediately to Phase 2B.

#### Phase 2B: Reviewer Sub-Agent (Strict Quality Gate)
Analyze the **Work Bundle** generated in Phase 2A. The Reviewer must evaluate:
- **Laravel Conventions:** Proper use of Eloquent, dependency injection, and Form Requests.
- **Security:** Prevention of mass assignment vulnerabilities, SQL injection risks, or hardcoded credentials (especially `.env` values).
- **Architecture:** Clean separation of concerns (thin controllers, fat services).
- **Edge Cases:** Are failure scenarios, missing records, or API timeouts handled properly?

The Reviewer **must** output exactly one of these two verdicts:

1. ❌ **VERDICT: BLOCK**
   * **Action:** Detailed, bulleted list of failures, anti-patterns, or missing edge cases.
   * **State Change:** Set `LAST_REVIEW_FEEDBACK = [Your feedback text]`. Increment `LOOP_COUNT` by 1.
   * **Loop Directive:** Re-run Phase 2A immediately. Do not stop.

2. ✅ **VERDICT: APPROVED**
   * **Action:** Provide a concise summary of the architectural changes made.
   * **State Change:** Set `LOOP_STATUS = "SUCCESS"`.
   * **Loop Directive:** Break the loop and proceed to Phase 3.

### Phase 3: Termination & Sign-Off
* **On SUCCESS:** Present a clean markdown table summarizing modified files, test execution metrics, and a confirmation that the task was successfully completed without human intervention.
* **On MAX_LOOPS_EXCEEDED (Safety Fail-safe):** If `LOOP_COUNT` reaches 3 without an `APPROVED` verdict, break the execution chain. Present a diagnostic post-mortem detailing why the loop stalled, and output the last feedback log for human intervention.