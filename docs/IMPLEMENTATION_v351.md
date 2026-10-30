# AIVisiory v351 — bounded offline queue worker

Implemented `OfflineJobBatchWorker` and `scripts/run_offline_queue.php` for bounded (1–50) tenant-scoped processing of already VALIDATED jobs. Existing transactional claim is reused, errors are isolated and surfaced as NEEDS_RECONCILIATION without automatic retry. Never charges wallets, calls external providers, or marks a job successful on exception.

## Security and operational limitations
- This CLI runner must run only in a trusted environment; it is not exposed via HTTP.
- Discovery is not a claim. The queue's transactional claim controls concurrency. MySQL concurrency and migration tests remain unverified here.
- This worker is for explicitly non-billable offline jobs. Paid jobs require a separate integrated wallet reservation/settlement mechanism; do not route them here.
- No daemon, cron registration, job leasing, retry policy, notification delivery or real MySQL verification is claimed.
- 35 services and 349 factors are not fully implemented or verified; no invented evidence is emitted.

## Verification
See `verification/v351/lint.json`. `tests/test_offline_batch_worker_v351.php` tests input boundaries and static safety contract; this is not a database integration test.
