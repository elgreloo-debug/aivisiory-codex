# v302 — Reject stale report task writes

## Change
The existing authenticated `/action-progress` POST endpoint now rejects updates submitted from a stored page check that is no longer the latest for the same tenant/project/URL. Previously an old browser tab could overwrite task state using an obsolete finding fingerprint. The GET endpoint still permits viewing historical reports.

- `src/Seo/ActionReportFreshness.php`: tenant-scoped latest-check lookup and pure freshness guard.
- `public/action_progress.php`: HTTP 409 `STALE_REPORT` for outdated POST requests, retaining existing CSRF, membership and URL checks.
- `tests/test_action_report_freshness_v302.php`: isolated guard cases.

## Validation
PHP lint PASS for modified endpoint and new class; isolated PHP test PASS; ZIP integrity checked. MySQL transaction concurrency, HTTP/browser and full regression tests remain pending for Work. A simultaneous new check after the freshness read is not atomically prevented; final DB integration should evaluate transactional locking where needed.
