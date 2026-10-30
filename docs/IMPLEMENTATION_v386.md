# v386 — Offline financial policy hardening

## Changes
- `JobBillingPolicy::settlementDecision` rejects zero charges, malformed/negative reservations and charge amounts exceeding reservations.
- An existing `CHARGED` state is treated as a safe replay only if the job succeeded and the charged amount equals the verified amount; otherwise manual reconciliation is required.
- Invalid failed-job reservation amounts trigger manual review instead of automatic release.
- Updated historical v352 test fixture to include the already-charged amount; added v386 boundary tests.

## Verification
- `tests/test_job_billing_policy_v352.php`: PASS
- `tests/test_job_billing_policy_v386.php`: PASS
- PHP CLI syntax lint: 618 files, no syntax errors.
- No MySQL integration or external payment/API test was performed. This pure policy alone does not prove transactional safety or end-to-end readiness.

## Still open
- Audit authorization and project isolation for every endpoint.
- Exercise wallet/ledger transaction isolation, rollback, concurrency and replay against MySQL.
- Finish local algorithms for 349 factors and verify all 35 services, scores, recommendations and dashboard.
- Install PHP DOM/mbstring in a suitable runtime and test real HTML-to-report execution.
- Browser E2E, external APIs and real payments remain deferred.
