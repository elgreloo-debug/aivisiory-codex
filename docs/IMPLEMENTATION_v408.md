# v408 — 35-service evidence fixtures and pre-Work audit

## Actual change
- Extended the repeatable service batch harness to include supplied-HTML positive fixtures for the 12 previously uncovered services. No service remains without a defined positive fixture.
- Explicitly classify `PHP_DOM_EXTENSION_REQUIRED` and missing `mb_strtolower` as `BLOCKED_ENV`, rather than calling them application failures or marking the services covered.
- Run oversize-payload rejection checks for all 35 services, not only the original 23.
- Retain exact per-service output in `verification/v408/service_batch.json`.
- Preserve v8.13 public design; no external API calls or live DB writes.

## Verified in this environment
- 35 services enumerated; 18 positive fixture PASS; 17 positive fixture BLOCKED_ENV (12 DOM, 5 mbstring); zero uncovered, zero positive FAIL. Blocked is **not** passed.
- Invalid project ID rejected in all 35; oversized input rejected in all 35.
- Empty-input contracts checked for all 35; 349 factors remain NOT_MEASURED without evidence.
- Security and wallet regression checks executed; see `verification/v408/security_finance_tests.txt`. Several wallet checks are **static or fixture-only** and do not validate MySQL transactions.
- PHP lint 654/654; see `verification/v408/php_lint.txt`.

## Remaining defects / limitations
- DOM/mbstring-dependent positive fixtures must be run in a PHP runtime with those extensions. `fix_verification` additionally requires a real baseline report, so its HTML fixture will require a valid baseline before it can PASS after DOM is installed.
- 18 passing positive fixtures validate a bounded supplied-data contract, not complete production readiness or external API accuracy.
- No live MySQL, PDO driver, browser UI, PayPal or provider integration verified.
- Factor catalog is 349 entries; coverage is not 349 implemented measuring algorithms. Build a factor-by-factor evidence and test matrix with real positive/negative observations before declaring complete.
- Continue checking ACL/CSRF/SSRF and quote/reserve/charge/release with actual DB transaction/concurrency tests in a capable environment.
