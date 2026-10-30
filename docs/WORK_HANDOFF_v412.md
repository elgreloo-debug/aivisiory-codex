# AIVisiory v412 — offline readiness and Work handoff

This is a **handoff package**, not a production-ready certification. All checks are local and offline; no external API, MySQL, PayPal, or browser execution was attempted.

## Executed checks
See `verification/v412/work_readiness.json` for the executable checks and their raw result excerpts. The gate covers 35-service batch fixtures, evidence-based factors, security, tenant isolation, billing policy, financial readability, and the 349-factor matrix. The factor matrix is an inventory and acceptance plan, **not** evidence of 349 working algorithms.

## Environment constraints
This container's PHP CLI has PDO but lacks DOM, mbstring, and pdo_mysql. Do not mark blocked tests as passed. A suitable integration environment must provide these modules and a disposable MySQL database. Do not assume a specific MySQL server version: inspect the actual server.

## Exact handoff sequence for Work / local integration environment
1. Extract the archive and inspect the project README and configuration templates; preserve the V8.13 approved public design.
2. Record `php -v`, `php -m`, `mysql --version`, and `SELECT VERSION()`; provision DOM, mbstring, PDO MySQL.
3. Run `python scripts/work_readiness_gate_v412.py` and the full PHP test suite; investigate all non-passing tests, preserving full output.
4. Create a **disposable** MySQL database; test migrations, rollback, and idempotent reruns. Never use real customer records or production payment balances.
5. Exercise tenant/project access controls and authenticated routes using two isolated test users.
6. Test wallet quote/reserve/run/charge/release, duplicate requests, partial failures and concurrent transactions with synthetic funds.
7. Run all 35 services with known positive and negative fixtures, verify persisted evidence, resulting recommendations, UI and billing. Report blocked/not measured separately.
8. Run browser tests for public site, dashboard, admin, mobile layouts, and EN/RU/UA; compare public design with V8.13.
9. Trace each of 349 factor IDs to measured inputs, local/provider algorithm, provenance, negative test, action, and recheck; unsupported factors must stay NOT_MEASURED.
10. Only after development is finished and explicit authorization, configure provider sandboxes / real APIs and PayPal sandbox; never put secrets in reports or archives.

## Exit conditions
- No unexplained failures in the full offline and integration suites.
- 35 service paths independently verified end-to-end, or explicitly documented as unsupported.
- Each of 349 factors individually certified or explicitly marked unmeasured with truthful UI.
- MySQL, wallet concurrency, auth/ACL and browser suites pass on the actual deployment stack.
- Production configuration, logging, backups, rate limits and secret handling reviewed.
