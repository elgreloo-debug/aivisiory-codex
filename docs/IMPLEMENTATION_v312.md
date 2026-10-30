# AIVisiory v312 — coverage verification gate

## Implemented
- Added a deterministic read-only audit of the canonical v307 registry against the actual PHP `FactorEvidence` declarations.
- Validates 349 unique factor IDs, 35 service IDs, duplicate/unknown PHP evidence IDs, and factor-to-service references.
- Exports `verification/v312/factor_service_coverage.json` with 349 factor rows and 35 service rows, including the actual HTML-evidence crosswalk and remaining certification gates.
- Includes negative tests for duplicate and unknown IDs. No external API, MySQL, payment provider, or network access is used.

## Verified locally
- 349 factors, 35 services; 18 factors have **HTML-only evidence** in the current FactorEvidence module. This is not a measure of all existing project algorithms.
- Zero factors and services **certified** by this audit: certification requires verified algorithm, source, authorization, UI, financial and end-to-end tests.
- 331 factors are not currently represented in this particular evidence module. This does not imply they have no implementation elsewhere.

## Still required
- Complete missing factor algorithms and provenance; verify each against the canonical prompt and negative fixtures.
- Map factor evidence to report UI, saved history, actionable recommendations and every relevant service.
- Complete and test customer/admin permissions, wallet quote/reserve/charge/release and concurrency in a running MySQL environment.
- Full browser and API tests in Work after development, with real credentials only when approved.

**Not launch-ready.** This audit does not mark any factor/service complete and does not replace the v307 backlog.
