# AIVisiory v343 — offline job persistence boundary

Implemented in `src/Services/OfflineJobLifecycle.php`:
- `advanceIfRevision(record, expectedRevision, next, error)` validates the event chain and rejects stale revisions.
- `encodeSnapshot` and `decodeSnapshot` round-trip bounded JSON and validate the full event chain.
- `tests/test_offline_job_snapshot_v343.php` covers success, stale revisions, corrupt history, malformed JSON, size bounds, terminal-state protection.

Verified: new test, v342 integrity test and v341 lifecycle test pass; PHP lint run across all PHP files (see `verification/v343/php_lint.txt`).

**Not implemented by this change:** database persistence, SQL CAS (`UPDATE ... WHERE revision = ?`), transaction isolation, tenant ACL, wallet settlement, HTTP routes, real MySQL tests, provider APIs. Do not use these pure helpers alone to claim concurrency safety or billing correctness.
