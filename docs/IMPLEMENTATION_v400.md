# AIVisiory v400 — implementation and offline audit (2026-10-27)

## Implemented
- ProjectGraphFactorIntegration: add explicit-root depth, root reachability, sampled connected-component count to canonical E01. If sample shows zero incoming links, unreachability or depth > 3, upgrade previously OBSERVED E01 to NEEDS_REVIEW with a concrete navigation recommendation. Recalculate canonical counts, coverage and action plan; do not claim sitewide orphan status.
- CrossPageFactorIntegration: attach declared-intent distribution to B26 and lexical prefix-cluster count/method to B27 when detailed evidence is present. Preserve backward compatibility for older minimal service result fixtures.
- PageReportPresenter: factor-specific verification instructions for E01, B26 and B27.
- tests/test_integrated_crosspage_v400.php: combined report fixture for deep internal page, declared intent differences and content-gap lexical cluster evidence.

## Tests performed
- 646 PHP files linted, zero syntax errors (verification/v400/php_lint.txt).
- Selected regression tests: 7 PASS (verification/v400/selected_tests.txt).
- All test_*.php files: 119 total; 114 PASS, 2 FAIL, 3 SKIP (verification/v400/full_test_audit.json). FAIL: analytics evidence v293 needs PHP mbstring, internal linking v294 requires DOM. SKIP: answer structure v371 and trust provenance v370 need DOM; project keyword report v396 requires PDO SQLite.
- PHP modules currently provide PDO but no DOM, mbstring, pdo_mysql or pdo_sqlite. Therefore no live MySQL/DOM/browser/API verification.

## Deficiencies, prioritized (can be worked on without Work)
P0: validate all HTTP routes and ACL, CSRF, tenant/project scoping; SQL migrations and queries via static checks/mocks; eliminate raw or inconsistent URL identity handling; financial quote/reserve/charge/release idempotency, concurrency modeling, fail-closed state transitions.
P0: actual real implementations and complete I/O contracts for all 35 service entries, not merely catalog/fixture bindings; evidence-based mapping for 349 factors with explicit NOT_MEASURED and no unsupported ranking/AI claims.
P1: connect enriched B26/B27/E01 to authorized HTTP flow and persist only trusted, tenant-bound evidence; improve query-level GSC cannibalization with same-query/date/device/country evidence; add intent inference only when justified by reliable input, otherwise mark unknown.
P1: improve Content Gap from lexical prefixes to validated topic/intent candidate grouping and distinguish observed competitor coverage from keyword-list differences.
P1: graph analysis on sampled pages: cycles, link equity heuristics clearly labeled, anchor distribution, redirects/canonical/noindex only with independently verified observations; deterministic URL normalization policy.
P1: localization EN/RU/UA, mobile responsive workflows, 35 service UI flows, export consistency, error states and low balance alerts.
P1: broad security/regression test suite and deterministic fixtures for all service handlers, migration schema contracts, local HTTP simulation, mock API failures and billing edge cases.
P2: documentation, installation instructions, cleanup old copies in release ZIP, secret scan, performance/load simulation, production observability and deployment checklists.

## Blocked without environment / Work (not necessarily Work-only)
- Real MySQL/phpMyAdmin schema migrations, transactions, race conditions, PDO driver integration and isolation verification.
- DOM-dependent HTML parsing tests in this current PHP CLI (install DOM and mbstring locally to unblock without Work).
- Full browser workflows against running Apache/PHP/MySQL, cookies, real CSRF and UI responsiveness.
- Live Groq, Claude, DataForSEO, Google OAuth/GSC/GA4, PayPal, SMTP integrations, credentials and billing webhooks. Explicitly deferred by project policy until code is complete.

## Release gate
NOT READY FOR PRODUCTION. 35 services and 349 factors are not fully verified. No live SQL, browser or external API acceptance tests performed. Existing fixed-price billing registry is not populated, and production billing must remain disabled until verified.
