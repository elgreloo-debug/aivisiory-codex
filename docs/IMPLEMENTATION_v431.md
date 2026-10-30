# AIVisiory v431 — offline evidence-integrity hardening

- B04 heading structure: zero headings with an empty jump list is NOT_MEASURED, not OBSERVED.
- B19 FAQ structure: missing nearby-answer candidate count is NOT_MEASURED, not OBSERVED. Conflicting counts also remain NOT_MEASURED.
- Added `tests/test_factor_evidence_guard_v431.php` (8 targeted positive and negative scenarios).
- Re-ran offline regression, service pipeline, factor matrix, and all PHP lint. Machine report: `verification/v431/checks.json`.
- No external API, MySQL, browser or live PDF integration tested. Do not claim production readiness.
- Keep approved V8.13 prototype unchanged.

## Next work
1. Run all 35 positive service cases with DOM and mbstring in isolated PHP runtime.
2. Run 34 SQL migrations against disposable MySQL with rollback/replay and concurrency checks.
3. Verify tenant isolation, wallet idempotency, HTTP security and browser routes.
4. Validate factor evidence coverage and EN/RU/UA UI, reports and mobile layout.
5. Only after offline/integration acceptance, test provider APIs with explicit approval.
