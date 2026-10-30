# AIVisiory v323 — factor evidence provenance and schema hardening

## Changes
- CanonicalFactorCatalog::mergeObservations now rejects observations whose `source` disagrees with the enclosing analyzer source. Previously a forged or accidental provenance mismatch could be merged.
- CanonicalFactorCatalog::report now requires an explicitly supplied array `evidence` for measured observations rather than silently replacing absent evidence with an empty array.
- Updated the v314 merge test fixture to use the documented analyzer source contract.
- Added `tests/test_factor_evidence_contract_v323.php` to cover valid evidence and malformed provenance/evidence.

## Limitations
- This is a narrow correctness/security hardening change, not completion of 349 factor algorithms or 35 services.
- Full browser, database, live provider and payment testing remains pending in Work.
