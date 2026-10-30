# AIVisiory v389 — atomic reservation amount hardening

## Changes
- Fixed `ConfirmedJobReservation::execute()` to reject malformed `quote_cents` on idempotent replay instead of silently casting fractional/exponent/overflowing database values.
- Validated wallet `available_cents` as a nonnegative integer before insufficient-funds logic; zero is permitted.
- Validated and normalized DB-returned wallet ID and job user/project IDs before binding checks. Scope equality is reasserted.
- Added focused pure parser and source-contract regression test.

## Verification
- PHP lint: all PHP files, zero syntax errors.
- Selected regression tests: see `verification/v389/selected_tests.txt`.
- No MySQL driver/server available; no live transactional or concurrency tests. No DOM/mbstring integration tests.

## Outstanding
- Real MySQL transactions and concurrency/idempotency race tests, HTML analyzer and service UI E2E, 349-factor coverage and 35-service execution completeness, browser, and API tests.
