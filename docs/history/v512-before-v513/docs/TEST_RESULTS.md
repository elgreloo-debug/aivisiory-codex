# Last Test Results — v492 (no tests run for v493–v500)

- PHP test scripts: **394 PASS / 0 FAIL / 0 BLOCKED_ENV**.
- Selected offline gate: **26/26 PASS**.
- PHP lint: **734 files, 0 errors**.
- Python AST: **96 files, 0 errors**.
- JSON syntax: **620 files, 0 errors**.
- Admin locale/source contract: **94 assertions PASS**.
- Public local HTTP route audit: **75 PASS / 0 FAIL / 3 ENV_BLOCKED** (three database-backed blog pages).
- Migration static parser: **39 files, 69 statements, 63 CREATE TABLE, 64 references, 0 parser issues**.

MySQL 8 migration execution did not run: the sandbox prevents mysqld from creating its UNIX socket before TCP starts. Apache config testing and browser tests did not run. All 35 services and 349 factors remain individually uncertified. This evidence does not imply production readiness and does not validate any v493–v500 source changes. No tests were run for v493–v500; see `STATIC_DEVELOPMENT_GAP_AUDIT_v499_RU.md` and `IMPLEMENTATION_v500_RU.md` for the static code reviews.

Machine reports: verification/v492/php_test_report.json, offline_gate.json, php_lint.json, public_route_http_audit.json, migration_static_gate.json, mysql_disposable_migration.json.

The prior v459 report is preserved in TEST_RESULTS_v459.md.
