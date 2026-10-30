# AIVisiory v348 — durable input and claim boundary

Implemented `OfflineJobQueue` with bounded JSON input validation, secret-field rejection, and MySQL transaction-based enqueue (`CREATED -> VALIDATED`) and claim (`VALIDATED -> RUNNING`). Added migration `031_offline_analysis_job_inputs.sql` and trusted worker method `OfflineJobRunner::runQueued()`. No external APIs, billing, or fabricated service results.

**Critical limitations:** The HTTP create route still creates `CREATED` jobs only; it does not accept/validate a service input or enqueue them. There is no scheduler, worker authentication, lease/heartbeat, retry, stale-job recovery, or wallet settlement. A crash after claim leaves a RUNNING job requiring manual reconciliation. The worker entrypoint must only be called from trusted server code after project authorization. Secret-field filtering is defense in depth, not a substitute for privacy classification. Input retention and deletion require policy. MySQL transactions were not exercised against a live MySQL server. Migration 031 must be applied after 029.

Test `tests/test_offline_job_queue_v348.php` covers pure JSON contracts, malformed inputs and secret-field rejection. Run full integration tests in Work before enabling worker jobs.
