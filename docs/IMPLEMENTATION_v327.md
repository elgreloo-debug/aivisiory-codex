# AIVisiory v327 — fixture subject binding

Added `OfflineEvidenceExecutors::runBound()` for the four existing offline fixture-backed services: rank tracking, competitor analysis, PageSpeed and backlinks. A fixture now requires an explicit binding to the requested subject and service before being accepted by the strict entry point. The legacy `run()` remains for backwards compatibility; new offline callers should use `runBound()`.

The binding is not cryptographic authentication and does not establish freshness or truthfulness of fixture metrics. All output remains `MOCK_FIXTURE` / `DEMO_NOT_LIVE`.

Test: `php tests/test_bound_offline_fixtures_v327.php` (16 assertions). Existing 35-service contract/fixture test also passed. Full PHP syntax lint results are in `verification/v327/php_lint.json`. No live API, MySQL, browser or paid-provider tests were run. Only four fixture executors are covered; 35-service E2E remains unverified.
