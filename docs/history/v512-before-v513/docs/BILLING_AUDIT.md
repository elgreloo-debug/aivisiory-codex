# Billing and Economics Audit — current v492

## Existing architecture

The project retains a USD pay-as-you-go wallet, quotes/demo prices, reservation and settlement components, wallet ledger/top-up endpoints and an admin price-draft subsystem. Minimum top-up target is $10. No mandatory subscription, affiliate, white-label or agency-license model is introduced.

## Verified evidence

Current v492 PHP suite is 394/394 and the selected offline gate is 26/26 PASS; all 734 PHP files lint clean. Wallet unit/offline contracts pass, but v492 could not start MySQL 8, so persisted settlement, current transaction locking, refunds and production reconciliation are not accepted. Historical v453/v467 evidence is retained but is not current MySQL acceptance.

## Open financial acceptance

- Complete `QUOTE → RESERVE → RUN → CHARGE → RELEASE` on MySQL with success/error/timeout/retry cases.
- Reconcile idempotency keys and duplicate webhook/event behavior.
- Complete refunds, configurable budgets, insufficient balance, release of unused reserve and paid-job settlement.
- Verify rounding and concurrent reserve/charge races.
- Record measured provider/compute cost per operation and calculate gross margin. Target 70% remains **unverified**.
- Preserve current DEMO rates until actual cost evidence supports changes.
- No live PayPal adapter/test executed; v453 says order/capture/webhook adapter is absent.

No revenue, margin or paid-payment readiness claim is made.

## Historical v467 local audit update — 2026-10-28

The read-only `WalletIntegrityAudit::inspect()` snapshot now also checks the wallet's current `available_cents` against the overflow-checked sum of every `wallet_ledger.available_delta_cents` event. A balance/ledger discrepancy is reported as `WALLET_AVAILABLE_TOTAL_MISMATCH`; malformed or overflowing ledger amounts fail closed. Existing top-up-to-capture checks and reserved-balance checks remain in place.

Evidence: `tests/test_wallet_available_ledger_reconciliation_v467.php` creates a disposable PDO SQLite fixture and confirms a coherent top-up/reserve/settle chain passes, while wallet drift and a tampered settlement event are detected. Full standalone suite: `verification/v467/all_root_php_tests_v467.json` (386 PASS, 1 PARTIAL, 0 SKIP, 0 FAIL). Service regression remains 35/35 for the existing local fixture cases. This does not test MySQL transaction/locking behavior or real customer payments.

Historical v467 environment note: MySQL 8.0.46 initialized a disposable datadir but could not start because the runtime denied AF_UNIX socket creation. In v492 the same class of sandbox restriction was confirmed again. No current SQL migrations were applied. MySQL migration execution, DB-backed settlement, refunds and end-to-end financial reconciliation remain blocked; the 70% margin target remains unverified.
