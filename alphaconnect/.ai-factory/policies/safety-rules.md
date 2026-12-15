# Safety Rules

- Autonomous code implementation and local verification are allowed.
- Production deployment, production migrations, destructive database operations and credential changes require explicit approval.
- Destructive Git operations and test fixtures against live systems require explicit approval.
- Preserve pre-existing user changes and identify the Git baseline for every run.
- Stop unsafe execution, preserve evidence and escalate when authorization is absent.
