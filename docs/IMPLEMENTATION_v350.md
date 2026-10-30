# v350 — Read-only recovery audit

Added `OfflineJobRecoveryAudit` with bounded tenant-scoped MySQL read-only scanning and pure status triage. A stale RUNNING job is **not** automatically retried or refunded: an interrupted process may have completed an external side effect, so manual reconciliation is required. VALIDATED jobs may be claimed only by the existing trusted worker with transactional locking. The audit does not modify the wallet, create billing operations, or expose credentials. All timestamps passed to the pure classifier must be UTC; MySQL session timezone must be configured as UTC before scanning.

## Verification

See `verification/v350/lint.json`. Run `php tests/test_offline_recovery_v350.php`. Existing queue, runner and lifecycle tests were also executed. No live MySQL, HTTP, browser or provider tests were performed. The recovery audit is not a scheduler or automatic repair mechanism.

## Remaining P0

- Integrate paid job orchestration with the wallet using atomic, idempotent, authorization-checked boundaries. Do not enable paid execution until real MySQL concurrency tests pass.
- Implement controlled worker polling, leases/heartbeats, reconciliation and manual recovery.
- Validate 35 service execution paths and add genuine evidence-backed measurement for the missing 349 SEO/GEO factors.
- Run real MySQL, PHP HTTP, browser, OAuth and payment sandbox tests in Work.
