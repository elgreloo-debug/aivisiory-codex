# v362 — Atomic fixed-price reservation and job binding

`ConfirmedJobReservation::execute` now uses **one MySQL transaction** to lock wallet, operation, job and binding; validate signed fixed-price consent; reserve available cents; insert operation, ledger event and job binding; and commit together. A failure rolls back all changes. Replays use the same job-derived idempotency key and reject mismatched quote snapshots. Existing operation and missing binding are reconciled in the same transaction only while the job and operation remain confirmable.

**Safety:** quote must be loaded from trusted server pricing storage by caller; the signature is not a substitute for server quote persistence. The method is not exposed as a public endpoint. Real MySQL concurrency, deadlocks, schema compatibility, payment provider integration, full customer flow, and 35-service/349-factor completeness remain unverified. No external API calls or automatic charges are enabled by this change.
