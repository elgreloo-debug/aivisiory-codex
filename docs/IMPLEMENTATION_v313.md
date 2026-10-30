# AIVisiory v313 — 349-factor canonical execution contract

## Implemented
- `src/Seo/CanonicalFactorCatalog.php`: validates all 349 canonical factor records and rejects malformed/duplicate IDs.
- Converts the current validated `FactorEvidence` subset into a complete 349-row report without treating missing data as success.
- Preserves available source, raw evidence, limitations, and conservative action recommendations.
- Rejects unknown factor observations and unsupported status values; no claims of ranking improvements, source freshness or certification.
- `tests/test_canonical_factor_catalog_v313.php`: isolated tests of registry integrity, empty measurements, evidence mapping, recommendation states and rejection paths.

## NOT implemented or certified by this change
- This is a registry/evidence/report contract, **not** 349 new measurement algorithms. Factors without reliable input are explicitly `NOT_MEASURED`.
- Recommendations are evidence-collection/review prompts, not 349 factor-specific prescriptions.
- Existing 35 service execution, customer report persistence, admin, billing and database integrations were not changed.
- Full HTML parser and live HTTP, Google, AI, billing, browser and MySQL tests remain outstanding.

## Follow-up acceptance gates
Each factor needs an authoritative source contract, algorithm with positive/negative fixtures, context-aware recommendation, persistence, customer UI, tenant ACL, cost controls and integration tests before certification.
