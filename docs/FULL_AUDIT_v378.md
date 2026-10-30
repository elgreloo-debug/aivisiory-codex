# AIVisiory v378 — code, contract and offline execution audit
Date: 2026-10-26. Scope: provided v377 project, modified into v378. No external API or MySQL connection attempted.

## Delivered changes
- `HtmlSignals::inspect()` accepts an **optional explicitly confirmed brand label**, instead of always passing `null` to `BrandConsistencyEvidence`.
- `PageReportPipeline::analyze()` accepts and forwards the optional brand label as a fifth argument. Existing four-argument calls remain compatible. A project settings adapter is **not** implemented; callers must obtain the verified brand from authorized project configuration, not from untrusted HTML.
- New `tests/test_brand_pipeline_input_v378.php`: tests brand mismatch, conservative unverified behavior, recommendation trigger and public pipeline input contract.
- Updated historical tests to match current contracts: `test_canonical_factor_semantics_v373.php`, `test_factor_local_signals_v367.php`, `test_factor_evidence_v308.php`, `test_readiness_boundary_v331.php`, `sql_migration_splitter_v199.php`. Historical expectations no longer equate missing G15 input with absence of G15 factor, or assume old service categories / fixed migration count. The readiness test still verifies 35 entries and all are non-billable/non-live-verified.

## Evidence and test outcomes
- `verification/v378/php_lint.txt`: 606 PHP files, 0 PHP syntax failures.
- `verification/v378/test_suite.json`: all 318 top-level PHP test scripts were invoked in parallel, each with 8-second limit. 299 exit 0, 8 exit 77 (explicit skip), 10 exit 255 and 1 exit 2. **Exit 0 is not proof of full coverage**: 7 scripts printed SKIP/BLOCKED but returned 0. One successful test prints the word FAIL as part of its positive assertion message.
- 11 nonzero failures all appear to be associated with missing DOM/mbstring in this container. A real PHP runtime with extensions must rerun these tests before classifying them as fixed or as application bugs.
- PHP runtime: DOM unavailable; mbstring unavailable; PDO drivers empty. Therefore actual DOM-driven `HTML → Page Analyzer → SEO Audit → factors → score → UI` is **not verified**. Real MySQL transactions, authorization, billing and browser rendering were not exercised.
- Canonical registry: 349 factors. Service registry: 35 entries. `FactorEvidence::fromSignals(['source'=>'HTML_ONLY'])` currently emits only 27 explicit page-local factor mappings; this is **not** 349 implemented measurement algorithms.
- `OfflineServiceGateway::readiness()` states: 22 LOCAL_PROCESSOR, 3 LOCAL_EVIDENCE_PROCESSOR, 4 BOUND_FIXTURE_ONLY, 6 NEEDS_CONNECTION_OR_IMPLEMENTATION. These are classifications, not independent end-to-end validations.

## Findings (prioritized)
### P0 — Release blockers
1. **Runtime / real HTML pipeline unverified.** Install/enable `dom`, `mbstring`, and appropriate PDO MySQL driver in the target PHP 8.x environment. Rerun the 11 nonzero test scripts and all 318 tests; then execute Page Analyzer and SEO Audit on diverse saved HTML fixtures and real local HTTP requests. Current environment cannot establish the pipeline works.
2. **Real MySQL integration not tested.** Execute all 32 versioned SQL migrations on a clean MySQL instance, test idempotency and rollback, schema compatibility, queue locking, concurrent jobs, reservation/charge/release and reconciliation. No production billing until passing.
3. **Billing is not live-ready.** Verified price/provider connections, PayPal settlement/webhooks, refunds and reconciliation remain unverified. Preserve billing disabled/blocked rather than guessing price or claiming readiness.
4. **35 services not independently verified end-to-end.** Registry count is not execution coverage. Six are explicitly needs-connection/implementation; four fixture-bound; three local evidence. Every service needs input→processor→contract→report→UI tests, with provider-backed services held until API stage.
5. **349 factors not implemented end-to-end.** Only 27 factor IDs have explicit page-local mappings in `FactorEvidence` for the current HTML evidence pathway. Other factors may have HTTP/capture or service-specific sources, so this is not an overall count of all possible implementations. Build a per-factor matrix of measurement, evidence provenance, score effect, recommendation, service and test; default to NOT_MEASURED.
6. **Customer UI and admin authorization not browser-verified.** Perform full navigation, project isolation, ACL, CSRF, locale EN/RU/UA, mobile responsiveness, error states and single-page analysis/recommendation flows with actual PHP server and MySQL.

### P1 — Functional, reliability and quality gaps
7. **Brand reference not wired from authenticated project settings.** v378 introduces optional verifiedBrand at pipeline boundary, but caller and project ownership validation are still required. Never accept a client-supplied brand as authoritative without project authorization.
8. **Scoring quality and SEO/GEO semantics require calibration.** Presence of markup, authorship or dates cannot prove ranking impact, freshness, truthfulness, brand recognition or AI citations. Keep provenance/limitations visible and avoid treating unmeasured factors as passing.
9. **Some historical tests were stale.** Five test files were updated; maintain tests alongside evolving contracts, avoid weakening security assertions and keep a release gate that distinguishes PASS, SKIP, BLOCKED and FAIL.
10. **DOM-dependent test failures are not automatically app bugs.** Eleven nonzero scripts need a proper environment; do not hide failures or claim fixes without rerunning.
11. **API and third-party providers remain intentionally deferred.** Groq, Claude, GSC, GA4, DataForSEO, PayPal, OAuth and SMTP need isolated live tests later with quotas, secrets handling, failure/retry logic and verified costs.
12. **Operational and deployment acceptance pending.** Confirm production configuration, secrets, cron/worker recovery, logging, retention, backups, migrations, data deletion, alerts, monitoring and security headers on a deployable target.

### P2 — Maintainability / packaging
13. **Test suite should be environment-aware.** A number of scripts raise fatal errors when DOM/mbstring are absent rather than emitting explicit SKIP/blocked exit codes. Standardize prerequisite checks and CI reporting.
14. **Project archive still contains many historical documentation/test artifacts.** Do not delete unreviewed migrations, fixtures or baselines. Produce a canonical-file manifest, identify redundant generated files and remove only demonstrably obsolete artifacts, retaining immutable V8.13 baseline.
15. **Contract drift risk.** Keep canonical factor IDs, service IDs, score semantics and recommendation triggers versioned and covered by change-detection tests.

## Release conclusion
**NOT RELEASE READY.** Offline syntax and most local tests passed, but missing runtime extensions, unverified MySQL/billing/browser/API, and incomplete 35-service/349-factor coverage are material gaps. The project is not fully audited in the sense of live runtime or security penetration testing; this is a comprehensive available offline static/test audit with explicitly scoped limits.
