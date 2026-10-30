# AIVisiory v434 — autonomous correctness pass

## Changes
- `src/Seo/FactorEvidence.php`: FAQ evidence (`B19`) is `NOT_MEASURED` if question-form headings or independently extracted question headings exceed the supplied total heading count.
- `G14` organization evidence is `NOT_MEASURED` if question-form headings exceed the supplied total heading count.
- `tests/test_heading_question_bounds_v434.php`: seven positive/negative boundary cases.

## Verified locally
- New tests: 7/7 PASS.
- Previous G14 evidence integrity: 7/7 PASS.
- Release gates: 20/20 PASS.
- PHP syntax: 677/677 PASS.
- Service pipeline: 18/35 positive PASS, 17/35 BLOCKED_ENV; 70/70 negative checks PASS.

## Not verified
- No MySQL runtime, DOM, mbstring, browser tests, PDF integration or live external API tests.
- The 349 canonical factors are not all independently measurable by the HTML-only pipeline.
- Existing historic verification directories were not removed without a dependency and provenance review.
- Immutable approved public prototype V8.13 was not modified.

## Next priorities
1. Additional local security/financial adversarial tests and fail-closed behavior.
2. Evidence consistency tests across all 35 service outputs and report assembly.
3. Automated EN/RU/UA coverage and route checks.
4. Safe cleanup plan with an explicit allowlist and dry-run diff; never delete reference assets blindly.
5. In Work, finish DOM/mbstring and MySQL/browser/PDF integration tests before release.
