# OpenCode project config

Canonical agent definitions live in `C:\Users\simon\.copilot\agents\`
(VS Code `.agent.md` files). The files in `.opencode/agents/` are the OpenCode
mirrors: same body text, OpenCode V2 frontmatter (`description`, `mode`,
`permissions`, optional `name`). When a `.agent.md` file changes, update its
mirror body to match and leave the frontmatter in OpenCode form.

Skills and prompts are generated from `alphaconnect/.github`. OpenCode discovers
this `.opencode/` folder from the repo root.

## Agents  (`.opencode/agents/`)

Run one with `/agent-id` (e.g. `/reviewer ...`) or select with Shift+Tab.

| Agent ID | Mirror | Canonical source |
|---|---|---|
| upt-roadmap | `upt-roadmap.md` | `upt-roadmap.agent.md` |
| orchestrator | `orchestrator.md` | `orchestrator.agent.md` |
| planner | `planner.md` | `planner.agent.md` |
| coder | `coder.md` | `coder.agent.md` |
| designer | `designer.md` | `designer.agent.md` |
| reviewer | `reviewer.md` (read-only: edit/shell denied) | `reviewer.agent.md` |
| beastmode | `beastmode.md` | `beastmode.agent.md` |
| aislop | `aislop.md` | `aislop.agent.md` |
| agents | `agents-docs.md` | `agents.agent.md` |
| ai-factory | `ai-factory.md` | `ai-factory.agent.md` |
| adversarial-production-tester | `adversarial-production-tester.md` | same |
| frontend-design-pro | `frontend-design-pro.md` | same |
| impeccable-asset-producer | `impeccable-asset-producer.md` | same |
| impeccable-documenter | `impeccable-documenter.md` | same |
| impeccable-finish-reviewer | `impeccable-finish-reviewer.md` | same |
| impeccable-manual-edit-applier | `impeccable-manual-edit-applier.md` | same |

### Naming rule

Do not name an agent file `agents.md`, `AGENTS.md`, `claude.md`, or `CLAUDE.md`
inside `.opencode/agents/`. On case-insensitive filesystems those names resolve
to the instruction files `AGENTS.md` / `CLAUDE.md`, so OpenCode loads the agent
prompt as project instructions for every session that reads this folder. The
documentation agent is therefore mirrored as `agents-docs.md` with
`name: agents` in frontmatter so its ID stays `agents`.

## Skills  (`.opencode/skills/`)

Load with `@skill-id` in a prompt, or via the matching slash command.

| Skill ID | Mirror | Canonical source |
|---|---|---|
| impeccable | `impeccable/SKILL.md` + `reference/`, `scripts/` | `alphaconnect/.github/skills/impeccable/` |
| adversarial-production-tester | `adversarial-production-tester/SKILL.md` | `alphaconnect/.github/skills/adversarial-production-tester/adversarial-production-tester.md` |
| autonomous-coding-loop | `autonomous-coding-loop/SKILL.md` | `alphaconnect/.github/skills/Autonomous Coding & Independent Review Loop.md` |
| ai-factory | `ai-factory/SKILL.md` | `alphaconnect/.github/skills/AI  FACTORY.md` (note the double space) |
| shadcn-ui-necessity-gate | `shadcn-ui-necessity-gate/SKILL.md` | `alphaconnect/.github/shadcn-ui-gate.SKILL.md` |
| theming-specialist | `theming-specialist/SKILL.md` | `alphaconnect/.github/theming specialist.md` |
| frontend-design-pro | `frontend-design-pro.md` | agent mirror |
| rules | `rules.md` | `alphaconnect/.github/skills/rules.md` |

Skill bodies may point at their canonical source instead of duplicating it
(`ai-factory` is a short router to the master prompt). Keep those paths valid
when files move.

## Commands  (`.opencode/commands/`)

One command per agent (`/docs` maps to the `agents` agent) plus:
`/security-audit`, `/phone-validation`, `/review-findings` (read-only review
through the `reviewer` agent). Name command files after their command, not
after the agent ID, so a command file never resolves to `AGENTS.md`.

Note: application code lives in `alphaconnect/`; run OpenCode from the repo root
or from `alphaconnect/`. Config changes hot-reload (`/reload`).
