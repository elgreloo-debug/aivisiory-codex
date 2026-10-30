# v319 — Factor recommendation correctness

## Implemented
- Fix missing-title, missing-description and missing-H1 cases: count=0 now yields an evidence-backed recommendation, rather than an unhelpful generic review.
- Add conservative, conditional recommendations for heading-level jumps (B04), meta noindex (A03), missing canonical declaration (A07), and HTTP URL scheme (A10).
- Preserve the evidence gate: recommendations only fire for NEEDS_REVIEW with the matching typed measurement; OBSERVED and NOT_MEASURED cannot trigger remediation.
- Keep SEO caveats: noindex may be intentional, canonical is optional, and HTTPS availability requires verification.

## Validation
- tests/test_factor_recommendations_v318.php PASS
- tests/test_factor_recommendations_v319.php PASS
- PHP syntax scan (reported separately)

## Outstanding
- The remaining factor algorithms and service integrations are not complete.
- End-to-end MySQL, DOM-enabled runtime, browser, payment and external API tests remain unverified and require the agreed Work environment.
