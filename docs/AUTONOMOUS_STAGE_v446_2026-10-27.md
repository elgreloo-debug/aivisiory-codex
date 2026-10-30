# AIVisiory v446 — offline adversarial regression and Work preparation

## Scope
Continued autonomous development from v445 without Work, database server, browser, or external APIs. No production readiness claim.

## Added
- `tests/test_offline_adversarial_v446.php`: 51 assertions covering evidence-triggered recommendations, invalid/coerced evidence values, graph URL normalization and unsafe inputs, duplicate pages, link length limits, and static tenant/project/CSRF access-control contracts.
- `verification/v446/regression.json`: reproducible output from 17 PHP CLI test suites.

## Verified
- 17/17 selected regression suites passed; no failures in selected suites.
- PHP lint for src/, public/, tests/ found no syntax errors.
- No confirmed algorithmic defect identified in tested paths; no core behavior changed.

## Not verified / blockers
- 349 factors are not fully certified end-to-end. A catalog is not an implementation.
- 17 positive service scenarios previously blocked by runtime dependencies remain unverified here.
- Live tenant isolation, IDOR, RBAC and CSRF behavior over HTTP require a running server and MySQL.
- Wallet concurrency, transaction rollback, SQL migrations and real reconciliation require MySQL.
- EN/RU/UA visual behavior and approved V8.13 design parity require browser testing and original prototype.
- Groq, Claude, DataForSEO, Google OAuth/GA4/GSC and PayPal have not been called.

## Work sequence
1. Unpack ZIP and inspect AGENTS.md, this document and `docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt`.
2. Provision isolated PHP 8.x with DOM, mbstring, PDO MySQL and test MySQL; verify exact DB variant/version.
3. Run PHP lint and offline regression, then migrations and SQL tenant/finance concurrency tests.
4. Start local web app, run authenticated/unauthenticated HTTP security tests and browser journeys across EN/RU/UA.
5. Certify the 35 services and 349 factors using actual input -> evidence -> recommendation -> persisted result -> recheck. Report coverage without inflating it.
6. Preserve V8.13 design, minimize API costs, and defer live external APIs/payment until explicitly authorized.
7. Produce a clean release archive and PASS/FAIL/BLOCKED evidence.
