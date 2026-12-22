---
name: autonomous-coding-loop
description: Enforces a strict, multi-turn, self-correcting engineering cycle tailored for the AlphaConnect project.
---

# Skill: Autonomous Coding & Independent Review Loop (`/autonomous-coding-loop`)

> **Shared context (merged):** This verification protocol is embedded in the canonical factory master prompt `@alphaconnect/.github/skills/AI  FACTORY.md` (Section 16). Load that companion file for orchestration, failure classification, persistent artifacts, repair and completion gates. When running inside the factory, factory persistence and reporting rules apply on top of this loop.

## Purpose
Enforces a strict, multi-turn, self-correcting engineering cycle tailored for the **AlphaConnect (Laravel)** project. A Coding Sub-Agent iteratively writes code and runs tests, while an independent Reviewer Sub-Agent verifies the output against Laravel best practices, security standards, and project architecture. The loop executes autonomously and **will not stop** until the Reviewer issues an explicit approval sign-off or the maximum iteration threshold is hit.

## System Architecture & State
* **Max Iterations (Safety Ceiling):** 3 loops.
* **Global Variables:** `LOOP_COUNT = 0`, `LOOP_STATUS = "PENDING"`, `LAST_REVIEW_FEEDBACK = ""`
* **Project Context:** AlphaConnect is a Laravel-based ISP Billing & Hotspot Management platform. Code must adhere to strict security rules, avoid exposing credentials, and follow established patterns (e.g., Services, Jobs, Observers).

---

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