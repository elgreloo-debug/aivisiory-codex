# v361 — confirmed reservation boundary

Added `src/Finance/ConfirmedJobReservation.php`, which validates the signed, expiring, scope-bound customer confirmation against a **trusted server-owned quote**, verifies the job's service and status, reserves wallet funds with a deterministic idempotency key, and binds the operation to the job. Does not accept a browser-supplied quote as authoritative. Does not expose a public payment endpoint: authoritative quote persistence and issuance, secure signing-secret configuration, and end-to-end consent UI remain unfinished.

**Known atomicity limitation:** reserve and bind are two separate MySQL transactions. If binding fails, the operation can remain RESERVED; a reconciliation process must resolve it. Never blindly refund or dispatch on this ambiguous outcome. MySQL transaction and concurrency tests were not run. Existing API continues to label offline jobs NOT_BILLABLE.

Tests: `tests/test_confirmed_job_reservation_v361.php` verifies signed quote expiry, scope, amount tampering and method contract. This is NOT a database integration test. No live APIs, MySQL or wallet payments executed.
