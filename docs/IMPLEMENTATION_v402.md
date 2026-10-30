# AIVisiory v402 — systematic 35/349 audit and offline readiness

## Changes
- Added `tests/test_systematic_35_349_v402.php`: enumerates all 35 registered service dispatches with no user evidence and rejects fabricated success or billable results. History intentionally requires a trusted project-history context.
- Verifies all 349 canonical factors stay NOT_MEASURED/UNVERIFIED without observations; this is a safety invariant, **not** an implementation or completeness test.
- Fixed legacy `scripts/audit_factor_service_coverage_v312.py` false positive: A24 uses mutually exclusive JSON-LD diagnostic and fallback branches; duplicate declarations for other IDs still fail.
- Updated stale regression expectation from 18 to 28 source-declared HTML factor IDs. This static figure does not imply those factors are validated, certified, or working with real data.

## Verified in this environment
- 35/35 no-input dispatches behave conservatively (one history path requires trusted project-history input).
- 349/349 canonical factors return NOT_MEASURED when no evidence exists.
- 28/349 factor IDs referenced in FactorEvidence.php; 321 without HTML-specific evidence in that file. Other evidence paths are not included in this count.
- PHP lint 649/649. Full project test suite and live integrations not completed in this iteration.

## Blockers
- Attempted `apt-get update` + installation of php-xml, php-mbstring, php-sqlite3 with extended 100-second command limits; operation timed out. PHP CLI still lacks DOM, mbstring and SQLite drivers. This runtime's timeout and network/package availability cannot be overridden indefinitely.
- No real MySQL transaction, HTTP/browser or external provider test was performed. No API keys used.

## Next offline priorities
1. For each of 35 services, maintain input/output fixture and negative tests; classify local implementation, fixture-only, requires provider and missing algorithms separately.
2. For each 349 factors, connect source-specific measurement, confidence/evidence, status, recommendation and report rendering; do not mark unmeasured as successful.
3. Implement actual content and cross-page signals with bounded test fixtures, then report UI and ACL/financial regression tests.
4. Test DOM/mbstring/SQLite-dependent paths when the PHP extensions become available; defer live provider tests until the agreed integration phase.
