# v355 — guarded fixed-price settlement for completed offline jobs

- `OfflineJobSettlement::settle()` introduces a transactional MySQL-only settlement path for **fixed-price** jobs, requiring a persisted successful job/result, snapshot consistency, tenant/project/job identity, a linked operation and matching fixed-price quote. Wallet, operation, job and result are locked in that order; ledger and balance updates commit atomically. Repeat settlement returns the existing charge only if it matches the fixed quote.
- The amount is the **previously confirmed fixed customer quote**, not an invented measurement of tokens, provider usage or execution cost. Quotes lacking `billing_model=FIXED_PRICE` are deliberately rejected. No live API cost estimation is claimed.
- The existing generic `WalletReservationRepository::settle()` remains blocked for linked jobs; manual `reconcile()` is now also blocked for linked jobs to prevent an alternate arbitrary-charge path.
- This method is **not wired to a worker or public endpoint**; financial charging must not be enabled until MySQL concurrency/integration tests, wallet schema validation, end-to-end quote/confirm/reserve/start/settle orchestration and failure recovery are completed. The `RUNNING` wallet operation transition is not yet orchestrated with the job runner.
- Static/pure PHP tests and syntax validation are not equivalent to running MySQL transactions.
- 35 services and 349 SEO/GEO factors remain an unfinished development workstream. This version does not falsely mark them complete.
