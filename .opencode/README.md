# OpenCode project config

Generated from `alphaconnect/.github` (agents, skills, prompts). OpenCode
discovers this `.opencode/` folder from the repo root and from `alphaconnect/`.

## Agents  (`.opencode/agents/`)
Run one with `/agent-id` (e.g. `/reviewer ...`) or select with Shift+Tab.
- upt-roadmap, orchestrator, planner, coder, designer, reviewer, beastmode,
  aislop, adversarial-production-tester, frontend-design-pro,
  impeccable-asset-producer, impeccable-documenter,
  impeccable-finish-reviewer, impeccable-manual-edit-applier

## Skills  (`.opencode/skills/`)
Load with `@skill-id` in a prompt, or via the matching slash command.
- impeccable, adversarial-production-tester, autonomous-coding-loop,
  shadcn-ui-necessity-gate, frontend-design-pro, rules, theming-specialist

## Commands  (`.opencode/commands/`)
One command per agent plus: /security-audit, /phone-validation, /review-findings.

Note: application code lives in `alphaconnect/`; run OpenCode from the repo root
or from `alphaconnect/`. Config changes hot-reload (`opencode reload`).