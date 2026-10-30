# v352 — fail-closed job-to-wallet binding

Added `JobBillingPolicy`, `OfflineJobBillingLink::attach`, and migration `032_offline_job_billing_links.sql`.

- Only a previously reserved wallet operation can be bound to a CREATED/VALIDATED job. Its service, USD quote and tenant-derived idempotency key must match.
- The link is transactionally inserted with row locks, scoped to wallet owner and project; one job per operation and one operation per job enforced by unique indexes.
- Replays with the same link are idempotent; conflicting links are rejected.
- Settlement policy requires explicit verified result evidence and blocks overcharging, charging a running/uncertain job, or replaying a charged operation.
- **Not connected to public API, worker, or wallet charge flow.** No automatic financial operations enabled. Full integration requires transactional coupling of job status, result proof, wallet settlement, and reconciliation, plus real MySQL concurrency tests.
- No external API, MySQL server, browser or payment processor tests performed in this stage.
- The 35 services and 349 factors are not completed by this stage.
