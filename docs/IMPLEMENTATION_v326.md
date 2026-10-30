# AIVisiory v326 — validation of persisted factor coverage

## Implemented
- Hardened `StoredFactorCoverage::read` to reject internally inconsistent stored summaries before returning them to the client-facing action progress endpoint.
- Validates exactly 16 A–P categories, per-category OBSERVED/NEEDS_REVIEW/NOT_MEASURED counts and their global sums, allowed evidence sources and their measured totals, and review count/list consistency.
- Retains compatibility with reports without a stored summary (`null` result); older incomplete/invalid summaries now return `null` rather than misleading numbers.
- Added adversarial tests `tests/test_stored_factor_coverage_v326.php` and updated older v325 fixture.

## Local verification
- 515 PHP files linted, 0 syntax errors (`verification/v326/php_lint.json`).
- Six selected tests passed (`verification/v326/selected_tests.json`).
- ZIP integrity tested separately.

## Not verified / blockers
- No MySQL, full browser, external APIs, PayPal, or live integration tests.
- The 349 factors are not all implemented; the 35 services are not verified end-to-end.
- UI/admin/billing and launch-readiness remain incomplete. Do not claim production readiness.
