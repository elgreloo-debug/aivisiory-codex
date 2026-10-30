# Test Results — v459

## Environment

- Ubuntu 24.04 container.
- PHP 8.3.6 installed from the configured Ubuntu snapshot; DOM, mbstring, PDO MySQL, curl and zip present.
- MySQL client/server core version 8.0.46 installed. `mysqld` initializes a scratch datadir, but server start is blocked by managed sandbox denial of UNIX socket creation. `mysql-server` package setup cannot add the `mysql` system group through the audit interface. No database process is accepting connections.
- Apache 2.4.58 binary and mod_php 8.3 installed. Custom config syntax is valid; runtime fails because sandbox denies `setgid` to `www-data`.
- Existing Chrome binary is malformed (`missing section headers`, segfault); Playwright is not installed.
- Original v456 ZIP SHA `a73c6200af481e95525c1531538631af633ac4ba19c6f624417328c475a2c37b`.

## Current pass results

- Offline regression runner: **22/22 PASS**, 0 failed, 0 blocked. Includes service pipeline offline suite.
- PHP lint: **275 files, 0 syntax errors**.
- Local PHP HTTP public smoke: **9/9 PASS**: EN/RU/UA home and features, competitor landing, registration, unknown-route 404. This did not connect to the database.
- Guest auth/privacy HTTP checks: **6 PASS**, all tested private routes returned 401/403 and no private content. Playwright browser subcheck: **BLOCKED** (`playwright missing`).
- Static contract gate PASS; route alignment PASS (`63 routes`); service traceability PASS (`35`).

## Not run / blocked

- MySQL migrations clean/repeat/restore against current MySQL: blocked (server unavailable).
- DB-backed registration, recovery, authenticated RBAC/CSRF/IDOR/SQLi/XSS, tenant/project isolation, queue, report/export, admin and wallet HTTP flows: not run in this attempt.
- Full Apache HTTP route tests: blocked by sandbox UID/GID restrictions.
- Browser visual/mobile/accessibility E2E: blocked by broken Chrome/Playwright absence.
- Live provider/payments/OAuth: not run by instruction.
- Production backup, load and pilot acceptance: not run.

Prior v453 test metrics remain historical and are not re-labelled as current v457 tests. Current machine-readable test records are in `verification/v457/`.

## v457 continuation test run (2026-10-28)

- Offline gate: 22/22 suites PASS; PHP lint 275 files, 0 syntax errors.
- Dashboard mode regression: PASS for Business/Professional/Agency across EN/RU/UA; invalid mode falls back to Business; workspace links and selected project are preserved.
- Existing dashboard regression: navigation/localization/project switcher/growth dashboard tests PASS.
- HTTP public smoke: 9/9 PASS.
- Guest protected-route HTTP checks: 6/6 PASS; browser subcheck BLOCKED (Playwright unavailable).
- Route alignment 63 routes, service traceability 35 services, static contract gate: PASS.
- MySQL-backed migration, Apache runtime and browser UI checks remain BLOCKED by the current environment.

## v458 unified-interface audit

- Removed all Business/Professional/Agency mode selection and mode query propagation as directed.
- `tests/dashboard_shared_ui_v458.php`: PASS in EN/RU/UA; common workspace navigation is retained; mode-specific UI and render parameter are absent.
- Existing dashboard navigation, project switcher, localization and growth-dashboard regressions: PASS.
- Full offline suite rerun after the removal: 22/22 PASS; PHP lint 275 files.
- Public HTTP smoke rerun: 9/9 PASS. Guest protected route/privacy checks: 6/6 PASS; browser engine subcheck unavailable.
- Route alignment (63), service mapping (35), static contract gate: PASS.
- Historical v453 MariaDB test metrics remain historical; current MySQL 8/Apache/browser limitations still prevent a complete launch audit.

- Additional v458 MySQL-specific attempts: MySQL Community Server 8.0.46 was started in multiple TCP-only configurations; each aborted before listening because UNIX socket creation is denied by the sandbox. Direct TCP probe was refused. No MariaDB was used as a substitute in the current run.
- Additional Apache attempt: the sandbox blocks setgid to `www-data`; Apache also refuses running as root under its security guard. No unsafe root-serving override was used.

- Последнее указание пользователя разрешает применять все доступные методы. В текущем runtime нет настроенных provider/API environment variables или подключённых тестовых аккаунтов; поэтому live-provider/payment tests не запускались. Секреты не читались; внешние запросы не выполнялись.

## v459 critical-work continuation (2026-10-28)

- Corrected a code defect: the shared database policy accepted MariaDB 10.6+/11.x although the requested production database is MySQL. `MySqlServerPolicy` accepts MySQL/Percona Server 5.7+ without restricting the target to MySQL 8.4; it rejects MariaDB, TiDB and OceanBase. The connection and migration paths enforce the shared policy.
- Runtime vendor policy: 13/13 cases PASS, including supported MySQL versions, MariaDB versions, Percona, unsupported MySQL 5.7/9.0 and malformed versions.
- Full repository PHP test runner: 383 PASS, 0 FAIL, 0 BLOCKED_ENV.
- Offline regression gate: 22/22 PASS; PHP syntax lint: 275 files, 0 errors.
- Public HTTP smoke: 9/9 PASS; unauthenticated security route checks: 3/3 PASS.
- All 35 supplied-data service workflows pass positive/negative/oversized fixtures; 35/35 server-side client-report render checks pass. This is not browser E2E or per-service recheck acceptance.
- Migration static gate: 35 migrations, 63 SQL statements, 59 create-table declarations, 56 FK references, no static issues. Gaps 033–038 remain untouched. Migration application/repeat/restore was not run because MySQL could not start.
- MySQL-only environment gate reports PDO MySQL installed but no DSN/server. `migrate.php --plan` enumerated all 35 migrations and made no DB changes; apply was not attempted.
- Browser, Apache, MySQL runtime, full DB-backed security/finance, 349-factor E2E, live service integrations, and production operations remain BLOCKED or unverified. Current exact run artifacts are in `verification/v459/`.

## v460 phpMyAdmin test-environment solution (2026-10-28)

- User clarification adopted: phpMyAdmin is the requested administration UI; the backend test database is MySQL. No Oracle Database is used. The MySQL policy is not restricted to 8.4.
- Added configurable Docker Compose stack: default MySQL 8.4 (override `AIVISIORY_TEST_MYSQL_IMAGE`), phpMyAdmin 5.2.3, PHP 8.3/Apache, CLI integration runner, Chromium/Selenium 4.51.0.
- Added Windows PowerShell and Bash launch scripts. They generate disposable credentials, bind web/database/admin ports to loopback, use an internal Compose network and temporary MySQL data storage, and save current reports in `verification/v460/`.
- PHP policy: MySQL/Percona Server 5.7+ accepted, MariaDB/TiDB/OceanBase rejected; 19/19 policy cases PASS, including ambiguous MariaDB-style version strings.
- Static Compose structure, Bash syntax and Python syntax checks PASS. Full PHP test runner: 383 PASS, 0 FAIL; offline gate 22/22 PASS; PHP lint 275 files, 0 errors.
- Follow-up added a static contract test for safe MySQL/phpMyAdmin Compose wiring and disposable restore opt-in. PHP test runner: 384 PASS, 0 FAIL, 0 BLOCKED_ENV; offline gate remains 22/22 PASS.
- The test-stack launcher was attempted here and exited 77 with `Docker Compose v2 is required`; Docker Engine/Compose are not installed. Consequently no v460 MySQL migrations, Apache runtime, phpMyAdmin session or Chromium checks are claimed as run. The supplied launcher is ready for a Docker Desktop/Engine host.


## v461 — форсаж альтернативного тестирования сервисов (2026-10-28)

- Свежий полный PHP runner в изолированной копии: 384 PASS, 0 FAIL, 0 BLOCKED_ENV; offline regression 22/22 PASS; PHP lint 275 файлов, 0 ошибок.
- ServiceWorkbench curated pipeline: 35/35 positive, 35/35 negative, 35/35 oversized и 35/35 server-side report render PASS. DB persistence, browser E2E, export и recheck остаются NOT_TESTED.
- 819 service-semantic assertions PASS; 117 локализованных EN/RU/UA PDF рендеров; 9 mock AI fixture сценариев PASS, provider calls 0.
- PHP built-in HTTP server: public routes 9/9 PASS, unauthenticated checks 3/3 PASS; публичные HTML страницы 75/75 по PHP render (25 × 3 локали).
- Apache config `Syntax OK`; попытка unprivileged запуска остановлена ограничением sandbox `runuser: cannot set groups`. MySQL 8.0.46 `--validate-config` PASS, но сервер не стартует из-за `UNIX Socket: Operation not permitted`. Docker Compose test stack exit 77; секреты не генерировались, база не затрагивалась.
- Migration static gate: 35 migrations, 63 statements, 59 table declarations, 56 FK references, no static issues; database execution NOT_TESTED.
- Современный pipeline выполняет all 35 curated workflows, но старый OfflineEvidenceExecutors test имеет только 4 fixture execution и 31 contract-only path. Не объявлять эти проверки полной функциональной E2E сертификацией. Полная сертификация факторов — 0/349.
- Итог: NOT READY FOR CLIENTS OR PRODUCTION. Машинные отчёты — `verification/v461/`; подробный closeout — `CRITICAL_WORK_CLOSEOUT_v461_RU.md`.
