# AIVisiory factor certification — v462

Date: 2026-10-28  
Readiness: **not certified; not ready for client launch**

## Results

- Canonical catalog: 349 factors, preserved from `config/factors.json`.
- Full end-to-end certification: **0/349**.
- Factors with at least one synthetic fixture observation or review state: **35**. These are partial local observations only, not certified factors.
- Factors not measured in any local fixture scenario: **314**.
- All four report scenarios returned the complete 349-row schema and explicitly kept `certified=0`.
- The per-factor PASS/BLOCKED matrix is `FACTOR_349_END_TO_END_CERTIFICATION_v462.csv`; raw fixture measurements are in `FACTOR_349_FIXTURE_PROBE_MATRIX.csv` and `factor_fixture_probe_summary.json`.

## Confirmed client-path defect fixed

`StoredFactorCoverage` expected category keys such as `A`, but the actual report uses canonical keys such as `A Technical SEO`. It returned `null` for real reports, so the client coverage section was hidden. The validator now accepts the canonical category labels, checks that all 16 category codes are unique and present, and returns validated details for each of the 349 factors. The client action workspace now offers an expandable, searchable catalog with status filters and shows each factor's source, evidence, recommendation, and limitation using text-only DOM rendering.

## Verification completed

- PHP standalone suite: **385 PASS, 0 FAIL**.
- PHP lint: **700 files, 0 errors**.
- New v462 payload regression: all 349 factor detail rows present; coverage totals match.
- Existing stored coverage, unified actions, report consistency, and CSP regressions: PASS.
- Fixture scenarios: rich HTML, issue HTML, synthetic HTTP capture, and in-memory project-scoped composition. No outside website was fetched and no database was written.

## Blocking conditions

The sandbox cannot start its MySQL 8.0.46 server because socket/group operations are denied; Docker is unavailable. Apache runtime under `www-data` is blocked by group restrictions. No Chromium/Playwright/Selenium browser is installed. Therefore this run did not perform authenticated tenant HTTP, MySQL persistence/read-back, billing/cost enforcement, browser rendering, exports, or persisted rechecks. External provider integrations remain uncalled.

## Completion sequence

1. Run the project disposable MySQL 8 test stack on a host that permits containers/sockets; apply, replay, constrain, and restore all migrations against the isolated test database.
2. Run authenticated HTTP tests for all 349 factor IDs covering tenant/project ACL, save/read, output encoding, and recheck persistence.
3. Add authoritative/authorized data fixtures and independent expected results factor by factor; classify unsupported or non-deterministic factors as blocked with explicit source requirements.
4. Run browser E2E for EN/RU/UA and mobile layouts; verify all 349 detail rows, evidence, limitations, recommendations, filters, exports, and rechecks in the customer view.
5. Exercise cost/budget policy, queue retries, deduplication, idempotency and concurrency with test-only providers.
6. Update certification only from those recorded results. A factor passes only after its complete source→algorithm→evidence→recommendation→persistence→customer display→recheck path succeeds.

The current v462 changes improve the report path but do **not** change the certification count or production-readiness status.
