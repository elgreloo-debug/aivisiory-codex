# v425 — International SEO evidence hardening and regression audit

## Changes
- `src/Seo/FactorEvidence.php`: canonical A07 now rejects malformed/unsafe absolute URL declarations as unmeasured; a missing canonical remains reviewable; declared diagnostics are respected.
- `A22`: validate hreflang entry structure, language syntax, and absolute HTTP(S) URL before marking evidence as observed; invalid declarations are NOT_MEASURED rather than fabricated success.
- `tests/test_factor_evidence_boundary_v418.php`: corrected stale test fixture (`lang` field is the actual analyzer contract, not `hreflang`).
- `tests/test_international_factor_integrity_v425.php`: new positive and negative test cases.

## Verified
- New international factor test PASS; related regression tests PASS.
- Release gate: 20/20 selected groups passed.
- 672 PHP files linted without syntax errors.
- Full archive ZIP integrity checked.

## Known limitations / next priorities
- The new A07/A22 guard only certifies absolute HTTP(S) declaration shapes; relative canonical/hreflang declarations require context-aware normalization before being accepted, and may currently be conservatively classified NOT_MEASURED.
- HTML DOM/mbstring-dependent positive service paths remain unverified in this environment.
- MySQL transactions, concurrent billing, HTTP/browser flows, PDF integration, and external APIs were not tested.
- 349 catalog factors do not imply 349 implemented measurements. This is not production readiness certification.
- Approved V8.13 visual design was not modified.
