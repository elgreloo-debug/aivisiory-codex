# v346 — Atomic offline job result persistence and service/factor readiness audit

## Implemented
- `OfflineJobResultStore::complete` commits a verified result and `RUNNING → SUCCEEDED` transition in **one** MySQL transaction, with row locking, expected revision and tenant/user/project scope.
- `OfflineJobResultStore::read` only returns results for completed, scoped jobs.
- Migration `sql/030_offline_analysis_job_results.sql` creates a unique result per job and a foreign key to the job row.
- Authenticated GET `/api/offline-jobs?project_id=...&job_id=...&include_result=1` can read an already stored result after project ACL verification.
- Result JSON is limited to 1 MiB and checked before persistence. No wallet charge is performed.

## Verified readiness (NOT production certification)
- 35 registered services: **22** LOCAL_PROCESSOR, **3** LOCAL_EVIDENCE_PROCESSOR, **4** BOUND_FIXTURE_ONLY, **6** NEEDS_CONNECTION_OR_IMPLEMENTATION.
- Canonical factor catalog contains **349** entries. Registry membership is **not** equivalent to measured factor coverage. All remain uncertified without real evidence and external validation.

## Critical outstanding issues
1. A trusted server-side worker must execute jobs, persist verified outputs and move failures to FAILED; no client-supplied result can be accepted.
2. Worker scheduling, idempotent recovery, retries and timeouts must be implemented.
3. Quote/reserve/charge/release must be linked with durable jobs in safe MySQL transactions; currently **no money is charged** by this offline flow.
4. Actual MySQL migrations, row locking, transaction rollback and concurrent requests are untested.
5. 35 service execution contracts require evidence-based end-to-end checks; four are fixture-bound and six lack a complete implementation/provider.
6. 349 SEO/GEO factors require per-factor measurement methods, source validation and recommendations. Do not label missing evidence as passed.
7. Browser integration, API availability, dashboard presentation, admin ACL, and full test suite remain unverified.

## Testing scope
PHP lint across all files, selected PHP contract tests and ZIP integrity. No live MySQL, browser, or external API testing.
