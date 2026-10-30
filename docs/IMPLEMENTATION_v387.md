# v387 — Financial binding and replay hardening

## Actual changes
- `JobBillingPolicy::settlementDecision`: a previously CHARGED operation is recognized as a replay only if `charged_cents` is a positive integer strictly equal to the positive verified amount. Strings, floats, booleans, zero and mismatched amounts now require manual reconciliation.
- `JobBillingPolicy::assertBinding`: fail closed on malformed or non-integer user/project IDs and malformed job IDs before deriving an idempotency key. Prevents lossy `(int)` casts of malformed scope data.
- Added functional boundary test `tests/test_job_billing_policy_v387.php`.

## Verification
- `test_job_billing_policy_v387.php`, `test_job_billing_policy_v386.php`, `test_job_billing_policy_v352.php`: PASS.
- All PHP files linted; see `verification/v387/php_lint.txt`.
- ZIP integrity verified.

## Limitations
- Pure PHP policy checks do not prove MySQL transaction atomicity, locking, ledger consistency or real payment correctness.
- Other ACL/financial/SEO/GEO gaps remain. No live API, MySQL or browser tests performed.
