# AlphaConnect AI Factory

This directory is the persistent execution evidence store for the Autonomous AI Software Factory.

## Layout

- `config/`: factory, retry and verification policies
- `tasks/`: task intent, plans, state, runs, repairs and final reports
- `failure-intelligence/`: known failures and successful repairs
- `policies/`: safety, repair and escalation rules
- `schemas/`: JSON schemas for task and evidence records
- `reports/`: daily and completed reports

## Operating rules

- Every task must have a unique task ID and preserve its original intent.
- Every verification must have a unique run ID.
- Every state transition must be recorded.
- Terminal logs must have the command, exit code, timestamp and duration.
- Secrets must not be copied into logs or reports.
- An interrupted task is not complete until persistent state is recovered and independently verified.

The master prompt is `../.github/skills/AI  FACTORY.md`.
