# Semantic review of divergent branch implementations — 2026-11-20

Canonical branch: `AIVisiory.com_work_last`. This is a **scoped code review**, not exhaustive certification.

## Verified improvements to retain

- `src/MigrationIntegrity.php`: target rejects unreadable/non-file migration inputs and duplicate basenames; rechecks source SHA before writing integrity records. `audit/restore-historical-modules-batch2-20261119` lacks these guards. **Keep target**.
- `src/Operations/BackupAlert.php`: target verifies chmod/flock success and fails closed if locking fails; batch2 source does not check those return values. **Keep target**.
- `src/ServiceWorkbench/CsvDataset.php`: target checks NUL bytes, validates URLs, currency code shape, minor-unit money bounds, and period membership more strictly than `ci/port-main-inventory-20261119`. **Keep target**.

These conclusions are based on fetched file contents, not on file timestamps or branch names. No older implementation was copied into target.

## Remaining blockers before branch deletion

1. Review other differing code blobs, especially 19 historical r8 src/public/sql files and 103 differing main src/public/sql files.
2. Preserve 241 historical tests, 44 scripts, 5798 verification files and other historical-only files with durable independent archive or explicitly reasoned retention policy.
3. Run latest HEAD CI and review results, including MySQL, wallet, tenant ACL and evidence gates.
4. Resolve PR #6, #7, #10, #11 and verify Codex/automation references.
5. Ensure an independently retained Git bundle/archive of unique branch histories. A text SHA list is not an archive.

**Decision: retain all 11 divergent refs until these gates pass.**
