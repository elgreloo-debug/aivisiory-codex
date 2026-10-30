# v410: Factor matrix integrity and keyword evidence hardening

- Added repeatable test covering all 349 canonical factor matrix rows, unique factor IDs, required evidence and acceptance fields. No factor is claimed end-to-end certified without independent tests.
- Fixed `LocalContentGapEvaluator` to reject invalid UTF-8 during lexical grouping instead of allowing a type error.
- Fixed `LocalCannibalizationEvaluator` to reject malformed normalized input explicitly.
- Added adversarial UTF-8 and duplicate keyword regression tests. The tests do not prove Google ranking or SERP cannibalization.
- Full HTML/DOM and mbstring-dependent suite still cannot be certified in this PHP CLI. MySQL, browser, payment and live provider tests were not performed.
- Preserve approved public prototype V8.13; no external API integration.

Next: replace factor-by-factor unverified entries with measured evidence + positive/negative tests; install DOM/mbstring in a suitable PHP environment; validate 35 service executions and finance/ACL integration.
