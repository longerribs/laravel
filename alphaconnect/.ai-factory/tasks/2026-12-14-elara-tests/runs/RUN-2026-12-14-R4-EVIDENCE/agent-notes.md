# R4 evidence run notes

- **Run:** `RUN-2026-12-14-R4-EVIDENCE`
- **Task:** `TASK-2026-12-14-ELARA-TESTS`
- **Command:** `php artisan test tests/Feature/ElaraR2R4WriteToolsTest.php tests/Unit/Services/AI/Tools/ToolPrimitivesTest.php`
- **Outcome:** PASS
- **Counts:** 8 passed, 0 failed, 0 skipped, 53 assertions
- **Exit code:** 0
- **Duration:** 22.199 seconds (wall time captured by the terminal wrapper)

## What this run proves

- R4 tools are hidden when `ai.tools.r4_enabled=false`.
- R4 registry/role filtering behaves as expected.
- Owner-only typed confirmation is enforced.
- Wrong typed confirmation returns 422.
- Exact typed confirmation returns 200.
- A non-owner cannot confirm an R4 action.

## What this run does not prove

- Tenant-1 `john_doe` suspension prompt coverage.
- Tenant-1 `john_doe` session termination prompt coverage.
- Tenant-1 `Nairobi Core CCR2004` provisioning-script prompt coverage.

Those three tenant-1 prompts remain proposal-only and need dedicated prompt tests.

## Safety

No destructive R4 action was executed by this run.
