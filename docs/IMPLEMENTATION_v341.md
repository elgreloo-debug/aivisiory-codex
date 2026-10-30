# AIVisiory v341 — verified offline job lifecycle

Added `src/Services/OfflineJobLifecycle.php`, a pure non-billable job lifecycle for the existing `OfflineServiceGateway::executeVerifiedBatch` path.

- States: CREATED -> VALIDATED -> RUNNING -> SUCCEEDED, or CREATED/VALIDATED -> REJECTED, RUNNING -> FAILED.
- Immutable terminal-state policy through transition validation; revisioned in-memory event trail.
- Batch validation and job-ID deduplication before execution, isolated successful/rejected results.
- No MySQL persistence, queue worker, retries, authorization, external API, provider billing, or wallet settlement. Do not use the in-memory events as production audit records.

## Verification
- `php tests/test_offline_job_lifecycle_v341.php` PASS.
- Existing selected regression tests passed.
- All PHP files linted, zero syntax errors (see verification/v341/php_lint.txt).
- Real HTTP, MySQL, browser, and external provider integration remains unverified.

## Next P0
Persist state transitions atomically under tenant/project ACL, integrate finance QUOTE/RESERVE/CHARGE/RELEASE, implement idempotency and worker retries, and verify with real MySQL transactions.
