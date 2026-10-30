# AIVisiory v349 — offline job API and trusted CLI worker

## Implemented
- `public/api/offline-jobs.php`: authenticated CSRF-protected `POST action=enqueue` accepts `project_id`, `job_id`, `input`, invokes `OfflineJobQueue::enqueue` for a pre-created job. Client cannot submit `service` on enqueue or directly advance status. The database repository and queue enforce user/project/job scope.
- `scripts/run_offline_job.php`: CLI-only, explicit numeric user/project and job ID, uses existing queue claim + verified local runner + transactional result storage. No wallet charge, no API calls.
- `tests/test_offline_job_http_worker_v349.php`: static security/route contract and invalid CLI args.

## Important limits
- Not tested with a running MySQL database or HTTP browser. Real transactional concurrency, ACL and migrations remain unverified.
- CLI worker requires a trusted operator and is not a scheduler or resilient daemon. A crash after claim can leave a RUNNING job, requiring a safe recovery mechanism.
- This is **non-billable** offline execution. The paid wallet QUOTE/RESERVE/CHARGE/RELEASE flow must be implemented as a separate audited transactional path; do not charge from this CLI script.
- 35 services and 349 factors are not all measured or live integrated. Keep missing evidence NOT_MEASURED.

## Next P0
1. Safe worker leases, recovery and idempotency; never rerun charged work blindly.
2. Transactional billing orchestration, quote validation and wallet ledger invariants.
3. Complete local factor evidence extraction and per-service actual execution, with per-service end-to-end tests.
4. MySQL migrations and concurrent request integration tests in Work.
