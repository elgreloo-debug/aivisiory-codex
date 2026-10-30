# AIVisiory v430 — Work acceptance and release gates (2026-10-27)

## Scope
Continued from v429. Added `scripts/work_acceptance_v430.py`, a reproducible, **offline-only** acceptance runner. It invokes PHP lint, selected regressions, service pipeline, factor matrix, international SEO and migration plan. It inventories and hashes all 34 migrations. No database, payment, provider, or HTTP connection is made. The original approved V8.13 design is not modified.

## Verified
- PHP syntax: 673/673 files.
- Release regression, service pipeline, factor matrix, international SEO and migration plan: subprocess exit code 0.
- SQL manifest: 34 files with SHA256 fingerprints.
- Service pipeline success **does not** mean 35/35 positive service cases: last validated summary is 18 positive PASS, 17 BLOCKED_ENV; negative/oversize checks passed.

## Blocking findings (strict sequence)
1. **Work environment:** PHP 8.x with DOM, mbstring and PDO MySQL; isolated disposable MySQL; approved V8.13 reference and prompt text. Never use customer data or production credentials.
2. **35-service coverage:** rerun `php tests/test_service_pipeline_v422.php`; require 35 positive PASS, 35 invalid-project PASS, 35 oversize PASS; review output schemas, metric provenance, checks, recommendations and reports.
3. **Database:** `php scripts/migrate.php --plan` first; inspect exact DB engine/version, then apply migrations only to disposable DB; verify reapply, recovery and rollback plan. Numbers 033–038 are not present; do not invent files.
4. **Wallet/security:** test concurrent reserve/charge/release, idempotency, ledger reconciliation, RBAC/CSRF, cross-project ownership, sessions, XSS and IDOR with synthetic accounts.
5. **SEO/GEO:** audit 349 factors individually. Catalog presence is not proof of measurement. Every observed result needs source evidence and applicable limitations; otherwise NOT_MEASURED.
6. **UI/UX:** real browser checks for all public/client/admin routes, EN/RU/UA, mobile, one-page report, CSV/PDF, V8.13 visual comparison and accessibility.
7. **Performance/release:** bounded loads, queues, cache, cost caps, backups, incident recovery, clean distribution ZIP after dependency review. Historical verification folders are preserved in v430 to avoid losing evidence.
8. **External integrations:** only after local gates and explicit user authorization, use sandbox GSC/GA4, DataForSEO, Groq, Claude and PayPal. Do not put secrets in archives.

## Work command
`python scripts/work_acceptance_v430.py`

Review `verification/v430/acceptance.json`. This runner exits nonzero for an actual test failure; it reports missing infrastructure as BLOCKED/NOT_RUN and never sets `production_ready=true`.

**Release verdict: NOT PRODUCTION READY.** No claims about real MySQL, browser, API, payments, or all 349 measured factors are supported by these offline tests.
