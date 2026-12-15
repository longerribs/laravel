# R4 outcome record

**Date:** 2026-12-14
**Run:** `RUN-2026-12-14-R4-EVIDENCE`
**Status:** PASS

## Terminal result

- `ElaraR2R4WriteToolsTest`: 2 passed
- `ToolPrimitivesTest`: 6 passed
- Total: 8 passed, 53 assertions
- Exit code: 0
- Duration: 22.199 seconds

## Verified behavior

- R4 tools are hidden when `ai.tools.r4_enabled=false`.
- Owner-only typed confirmation is enforced.
- Wrong typed confirmation returns 422.
- Exact typed confirmation returns 200.
- A non-owner cannot confirm an R4 action.

## Remaining tenant-1 coverage gap

The following tenant-1 prompts are not covered by a dedicated prompt test:

1. Suspend PPPoE account `john_doe`.
2. Terminate the active PPPoE session for `john_doe`.
3. Generate a RouterOS provisioning script for `Nairobi Core CCR2004`.

The existing R4 test uses a generic router and verifies the general `generate_router_script` flow. It does not prove the three tenant-1 prompt paths.

## Safety boundary

No destructive R4 action was executed by this run. The tenant-1 prompts remain proposal-only until dedicated tests and confirmation behavior are added.
