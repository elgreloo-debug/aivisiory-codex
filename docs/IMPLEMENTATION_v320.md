# AIVisiory v320 — audit and source-integrity hardening

## Actual changes
- `FactorReportAssembler` now requires HTML_ONLY top-level source and validates per-factor source before merging HTTP_CAPTURE data.
- `CanonicalFactorCatalog` rejects unsupported sources, non-array evidence and non-string limitations. It still never claims factor certification.
- New `tests/test_factor_source_boundary_v320.php` checks forged/malformed source rejection and valid evidence.
- Repaired outdated test fixtures in v313/v316/v318/v319 so their source fields and expected rule types reflect the implemented contracts.

## Verification and limits
- PHP lint result in `verification/v320/php_lint.json`.
- Selected tests include factor evidence, HTTP, recommendations, action status and wallet contracts; see `verification/v320/selected_tests.json` (initial run includes pre-fixture failures, later corrected; do not interpret initial failures as final results).
- No live MySQL, DOM/mbstring, browser, external API or PayPal tests performed. No certification of 349 factor algorithms or 35 services.

## Remaining blockers
1. Complete factor-specific algorithms, evidence sources and test vectors for all 349 factors, including provider-only signals.
2. Verify each of 35 service workflows and client UI outputs end to end.
3. Run full integration and concurrency tests for wallet, billing, admin ACL and queues on MySQL.
4. Validate runtime in ChatGPT Work with PHP extensions, browser, OAuth providers and payment sandbox before launch.
