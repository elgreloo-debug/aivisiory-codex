# v390 — Autonomous security and factor evidence

## Implemented
- Financial release policy fails closed when the reservation amount is missing, zero, noninteger, or negative. Existing positive integer reserves remain eligible for release on FAILED/REJECTED jobs. This is a policy decision, not a verified database transaction.
- B22 Content Readability requires at least one sentence with four or more words; empty text cannot produce OBSERVED.
- Regression test: `tests/test_finance_readability_guard_v390.php`.
- Updated legacy policy test to provide an explicit positive reserve.

## Verification
- PHP CLI lint: 622 PHP files, no syntax errors (`verification/v390/php_lint.txt`).
- Passed: v390 finance/readability guard, v352, v386, v387 financial tests, v374 readability test.
- No MySQL, browser, real DOM, external API or concurrency test was executed.

## Open priorities
1. Review financial state transitions and all authorization boundaries; run transaction/concurrency tests when MySQL is available.
2. Expand real SEO/GEO measurement algorithms, validating factor-to-catalog mappings and measured/unmeasured status.
3. Run end-to-end tests of 35 service handlers and report UI when DOM/mbstring/browser available.
4. Maintain no-live-API policy until integration phase.
