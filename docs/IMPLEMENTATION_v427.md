# AIVisiory v427 — offline migration readiness gate

## Implemented
- `scripts/migration_static_gate_v427.php`: checks all migration files used by the real CLI migration runner, parses them with the project's production SQL splitter, checks version duplication, empty SQL, SQL statement validity, CREATE TABLE inventory and references to tables defined later or not defined by any migration. Generates a SHA-256 manifest. Does not connect to MySQL.
- `verification/v427/migrations.json`: machine-readable static migration audit and manifest.
- `verification/v427/migration_plan.txt`: output of the production CLI `--plan` mode, which makes no database connection.
- `verification/v427/release_gates_stdout.txt`, `service_pipeline_stdout.txt`, `php_lint.txt`: actual offline test output.

## Findings
- 34 migration files, 62 parsed SQL statements, 58 CREATE TABLE declarations, 55 FOREIGN KEY references; static gate PASS.
- Versions 033–038 do not exist. These are gaps, **not automatically missing migrations**. The production migrator processes the files it finds in lexical order. Verify history on disposable MySQL.
- 20/20 release-gate groups passed; service pipeline 18 positive PASS, 17 BLOCKED_ENV, 35 invalid-project PASS, 35 oversized-input PASS.
- PHP lint passed on all files. The static checker does not validate SQL syntax or DDL compatibility against the target server; MySQL migration execution, rollback and data persistence are NOT TESTED.

## Work handoff priority
1. Verify actual PHP extensions DOM, mbstring, pdo_mysql; use synthetic accounts and a disposable MySQL database.
2. Compare migration plan to database migration history; apply and rerun all migrations, inspect foreign keys and rollback/restore. Do not apply to production first.
3. Re-run 35 positive service fixtures; investigate any failures and preserve logs.
4. Run HTTP tenant-isolation and concurrent wallet settlement tests; then report/UI/PDF and API sandboxes only after local acceptance.

No public design changes, live API calls, MySQL access, or deletion of historical verification files in v427.
