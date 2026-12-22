---
name: ai-factory
description: Use when building, running or extending the AlphaConnect Autonomous AI Software Factory (orchestrator, failure classification, repair agent, persistent run artifacts, task state machine). Loads the canonical master prompt and routes work to the existing planner, coder, autonomous-coding-loop and adversarial-production-tester components instead of recreating them.
---

# Skill: AI Software Factory (AlphaConnect)

## Canonical source
Read and follow the merged master prompt before making architectural decisions:

- `@alphaconnect/.github/skills/AI  FACTORY.md` — includes the Autonomous Coding & Independent Review Loop protocol in Section 16.
- Companion verification source (same protocol): `@alphaconnect/.github/skills/Autonomous Coding & Independent Review Loop.md` / `.opencode/skills/autonomous-coding-loop/SKILL.md`.

Note the double space in the filename (`AI  FACTORY.md`). Calling `ai-factory` alone now loads both factory orchestration and the verification loop context.

## Existing components — coordinate, do not recreate

| Role | Canonical file | Opencode mirror |
|---|---|---|
| Planner | `C:\Users\simon\.copilot\agents\planner.agent.md` | `.opencode/agents/planner.md` |
| Coder / Builder | `C:\Users\simon\.copilot\agents\coder.agent.md` | `.opencode/agents/coder.md` |
| Verification engine | `alphaconnect/.github/skills/Autonomous Coding & Independent Review Loop.md` | `.opencode/skills/autonomous-coding-loop/SKILL.md` |
| Independent review gate (Phase 2B) | `C:\Users\simon\.copilot\agents\reviewer.agent.md` | `.opencode/agents/reviewer.md` |
| Adversarial testing | `alphaconnect/.github/skills/adversarial-production-tester/adversarial-production-tester.md` | `.opencode/skills/adversarial-production-tester/SKILL.md` |

The Planner, Coder and Autonomous Coding Loop remain the production and verification engines. The factory adds orchestration, persistent artifacts, failure classification, repair delegation, recovery and reporting around them.

## Non-negotiables
1. Audit the existing workflow and referenced files before modifying anything.
2. Do not recreate, replace or weaken existing agents or verification requirements.
3. Do not bypass the adversarial-production-tester skill.
4. Classify every failure (code defect / test defect / environment / flaky / intent mismatch / unknown) before repair.
5. Persist every run's evidence under `.ai-factory/`; never rely on terminal or chat history.
6. No destructive DB, migration, deployment, credential, or Git operations without explicit approval.
7. Never claim completion without fresh verification.

## Working directory
All artisan, npm and artisan serve commands run from `c:\xammp\htdocs\laravel\alphaconnect`.
