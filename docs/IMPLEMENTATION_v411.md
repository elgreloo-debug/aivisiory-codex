# v411 — evidence-based factor measurement gate

## Changes
- B01/B02: duplicate HTML title/description declarations now generate explicit evidence-triggered review actions.
- B14: missing alt attributes trigger a dedicated review action (decorative images may use empty alt).
- B22: a numeric, finite, nonnegative average sentence length is required for OBSERVED; missing/null/INF cannot pass.
- B01/B02/B03/B14: inconsistent missing/empty counts above totals are NOT_MEASURED rather than misleading verdicts.
- tests/test_factor_measurements_v411.php validates positive, negative and contradictory fixtures, canonical 349 report and evidence-based recommendations.

## Verification
See verification/v411/php_lint.txt and verification/v411/selected_tests.txt. PHP CLI tests do not prove full browser or database operation. 349 factor entries do not imply 349 implemented measurements. DOM/mbstring-dependent tests remain blocked in this runtime.

## Remaining before integration testing
1. Continue mapping canonical factor IDs to verified local/HTTP/provider evidence with explicit not-measured states.
2. Run all 35 service positive and negative tests with DOM/mbstring-enabled PHP.
3. Expand tenant ACL, finance transaction and idempotency testing in MySQL.
4. Run end-to-end browser tests, multilingual UI and unified report checks.
5. Connect and test real providers only after development completion and explicit approval.
