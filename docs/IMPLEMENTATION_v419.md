# AIVisiory v419 — evidence validation and wallet adversarial checks

## Implemented
- Factor B04 now validates the exact shape and heading levels (1–6) of each declared heading skip. Malformed input is NOT_MEASURED rather than OBSERVED or NEEDS_REVIEW. An empty, valid array remains OBSERVED as page-local heading evidence.
- Added `tests/test_heading_and_wallet_boundaries_v419.php`: positive and negative fixtures for heading jumps and additional wallet settlement audit adversarial cases.
- Preserved the canonical 349-factor catalog, all 35 service IDs, and V8.13 design.

## Evidence and limitations
- Tests run against synthetic offline fixtures. No live crawls, MySQL transactions, external APIs, browser automation or PayPal settlement.
- A 349-row factor registry is not 349 implemented and proven measurements. Missing evidence remains NOT_MEASURED.
- Security and wallet checks are targeted regression tests, not a complete penetration test or database concurrency certification.
- PHP DOM and mbstring remain unavailable in this runtime, preventing a full HTML service suite.

## Remaining release gates
1. Complete supported factor algorithms with reproducible evidence and test fixtures; distinguish externally dependent factors.
2. Execute all 35 service positive and negative scenarios with DOM and mbstring enabled.
3. Run database migrations and transaction/concurrency/idempotency tests against actual MySQL.
4. Test project authorization, admin access, CSRF and session behavior through HTTP/browser.
5. Validate EN/RU/UA UX, responsive design, reporting and financial ledger reconciliation.
6. Connect and test external providers and PayPal only after the local application is ready.
