# AIVisiory v407 — offline service coverage and defect audit

## Completed
- Expanded the batch service evidence test from 9 to 18 positive passing cases on curated user-supplied datasets. Added scenarios for keyword research, cannibalization, revenue attribution, CTR/ranking opportunities, decline detection, growth opportunities, action planning, stored history/report reads, conversion opportunities and post-fix impact (not all passed where mbstring is missing). The exact per-service outcome is in `verification/v407/service_batch.json`.
- Verified invalid project ID is rejected for all 35 registered services. Verified oversized JSON input is rejected for all 23 services with curated fixtures. These tests do **not** establish tenant authorization in an HTTP/MySQL environment.
- Fixed `conversion_opportunities` dispatch: a structured Wilson interval object containing descriptive method text must not be passed into numeric-only metric provenance. The interval remains in `detail.metrics.converted_session_rate_interval`; scalar metrics remain in `metrics`.
- Corrected the environment-report runner to recognize `DOM_EXTENSION_REQUIRED` as missing DOM, not a product failure.
- PHP syntax lint passed for 653 PHP files. Regression tests `local_additional_v240.php`, `test_conversion_metrics_v284.php`, and `test_service_batch_evidence_v407.php` passed.
- Full PHP suite via `scripts/run_php_unit_with_environment_report.py`: 328 PASS, 0 FAIL, 19 BLOCKED_ENV (347 total); DOM and mbstring absent. `verification/v287_php_test_report.json` records each test.

## Limitations / next work before Work
1. 12/35 services still have no curated positive fixture in this batch, largely HTML/DOM-backed services and `fix_verification` (which needs baseline report). Five more fixtures are blocked by absent mbstring. 18/35 positive passes do not establish 18 fully complete services.
2. Install/enable PHP DOM, mbstring, and PDO SQLite in a suitable environment; rerun all blocked tests. No successful installation is claimed here.
3. Test each service with realistic positive, empty, malformed, boundary, duplicate, and cross-project evidence. The oversized-payload guard is only one negative scenario.
4. Audit all 349 factor mappings individually against the canonical source prompt; implement missing evidence and recommendations without claiming unmeasured facts.
5. Complete user-facing one-page report and authenticated project workflow; verify EN/RU/UA, mobile UI, role separation and data isolation.
6. Expand security and financial property tests, including concurrency, rollback, idempotency, webhook replay, and quote/reservation/settlement invariants.
7. Validate schema migrations and transactional workflows against actual MySQL and browser-driven XAMPP/PHP deployment; these remain untested here.
8. External API integration (Groq, Claude, DataForSEO, GSC, GA4, PayPal) is deferred until the offline development stage is complete, as requested. Use mocks until then.
9. Preserve public prototype v8.13 unchanged; do not introduce unsupported frameworks, CMS or subscriptions.

## Evidence caveat
All positive cases use explicitly supplied synthetic fixtures. No search engine, live website, provider, browser or payment service was queried. PASS means the tested local contract path behaved as asserted, not end-to-end launch readiness.
