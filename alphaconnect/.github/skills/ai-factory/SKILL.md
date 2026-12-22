---
name: ai-factory
description: Use when building, running or extending the AlphaConnect Autonomous AI Software Factory. It coordinates the existing Planner, Coder, Reviewer, autonomous coding loop and adversarial tester.
---

# AI Software Factory (AlphaConnect)

Load the merged canonical master prompt before making architectural decisions:

- `@alphaconnect/.github/skills/AI  FACTORY.md` — includes the Autonomous Coding & Independent Review Loop protocol in Section 16.
- Companion verification source: `@alphaconnect/.github/skills/Autonomous Coding & Independent Review Loop.md`

The factory is an orchestration and evidence layer around the existing project workflow. It does not replace the Planner, Coder, Reviewer or autonomous verification loop.

## Required workflow

1. Audit the existing workflow.
2. Present an implementation plan before broad architectural changes.
3. Register the task and acceptance criteria.
4. Delegate planning and implementation to the existing agents.
5. Execute verification through the autonomous coding loop.
6. Include adversarial-production testing.
7. Classify failures before requesting repairs.
8. Persist run evidence and state transitions.
9. Produce a final report only after the required quality gates pass.

## Persistent evidence

Store task state, run evidence, classifications and repairs under the repository's `.ai-factory/` directory.

Do not use temporary terminal history or conversational memory as the system of record.

## Safety boundaries

- Never treat a failed test as a code defect until it is classified.
- Never remove or weaken tests to make a suite pass.
- Never suppress exceptions or change acceptance criteria to hide failures.
- Never perform destructive database, migration, deployment, credential or Git operations without explicit approval.
- Never mark a task completed when required verification could not run.

All Laravel and frontend commands run from `C:\xammp\htdocs\laravel\alphaconnect`.
