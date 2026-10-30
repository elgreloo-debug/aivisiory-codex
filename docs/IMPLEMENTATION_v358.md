# v358 — Atomic start for billing-linked offline jobs

## Implemented
- `src/Finance/OfflineJobStart.php` transactionally locks wallet, reserved operation and job in that order, validates tenant, idempotency binding, service, reservation amount and durable input, and advances both operation and job to `RUNNING` before commit.
- `OfflineJobRunner::runQueued()` selects the billing-linked claim path when a billing link exists; otherwise uses the existing non-billable claim path.
- Any failure rolls back both transitions. No external providers are called and no new charge is created during claim.

## Verification
- PHP CLI syntax scan in `verification/v358/lint.json`.
- Contract test `tests/test_offline_job_start_v358.php` plus selected regression tests.
- **Not verified:** actual MySQL transactions, concurrent workers, real payment provider, full end-to-end billing workflow. The check of link existence before the transaction is only a routing hint; the authoritative lookup is repeated within the transaction. The complete financial flow is not production-certified.

## Next priorities
1. MySQL integration tests with competing workers and injected failures; financial ledger invariants.
2. Finish QUOTE/CONFIRM API flow and automatic settlement/reconciliation with durable audit trail.
3. Actual 35-service algorithms and measurable 349-factor coverage, with per-factor evidence and no fabricated values.
4. Customer UI, admin ACL and browser testing.
