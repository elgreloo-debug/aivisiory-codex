# v342 — Offline job event history integrity

Added `OfflineJobLifecycle::validate()` to verify job identity, non-billable status, sequential event revisions, allowed transitions, terminal statuses, optional error-code validity, and correspondence of current status to event history. Every `advance()` now validates the previous history before changing state. Added negative and positive tests in `tests/test_offline_job_integrity_v342.php`.

## Verification
- PHP syntax lint across all PHP files: no errors (see `verification/v342/php_lint.txt`).
- `test_offline_job_integrity_v342.php`: PASS.
- `test_offline_job_lifecycle_v341.php`: PASS.

## Not covered
No live MySQL, concurrency, browser, wallet settlement, external API or full suite verification. This is a pure in-memory integrity validator, not a cryptographic audit trail; DB-side locking, access control and durable event storage remain necessary.
