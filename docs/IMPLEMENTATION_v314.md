# AIVisiory v314 — HTTP capture factor evidence

## Delivered
- New `src/Seo/HttpFactorEvidence.php` with bounded and validated HTTP capture contract, seven canonical factor observations: A01, A04, A08, A09, A26, C04, C22.
- Explicitly instrumented `ttfb_ms` required for C04. `duration_ms` is not treated as TTFB.
- `CanonicalFactorCatalog::mergeObservations` merges independently sourced factor observations and rejects collisions instead of silently overwriting.
- New pure-PHP tests for capture validation, missing measurements and source collisions.

## Limits
- This adapter consumes trusted supplied HTTP captures. It does not perform network requests or prove live availability, indexing, rankings, or site-wide status.
- Seven factor observations are not seven fully certified algorithms; further integrations, data source provenance, domain-specific recommendations and acceptance tests are required.
- The new adapter is not yet wired into the persisted analysis route; integration is outstanding.
- The 349 factors, 35 services, customer workspace, admin panel, finance and browser/MySQL/API tests are not complete.
