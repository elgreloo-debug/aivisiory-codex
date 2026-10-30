# v318 — Evidence-based factor recommendations

Added `FactorRecommendationRules` and integrated it into `CanonicalFactorCatalog::report()` for a bounded set of factors where verified numeric observations warrant concrete review actions. Recommendations are not ranking guarantees; unknown, unmeasured and malformed evidence cannot trigger specific remediation. Preserves all 349 registry entries, existing status semantics, and generic fallback for unsupported factors.

## Scope and limitations

This release does **not** implement or certify all 349 algorithms or 35 services. The new rules cover B01, B02, B03, B14, B16, A24, A11 and A26 (A26 requires an `error_response_count` field to be supplied). No MySQL, live API, browser or payment tests were performed. Full release certification remains outstanding.
