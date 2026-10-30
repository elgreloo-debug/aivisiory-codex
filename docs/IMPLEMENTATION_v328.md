# AIVisiory v328 — strict offline gateway entry point

Added `OfflineServiceGateway::executeBound()` for the four fixture-backed processors: rank_tracking, competitor_analysis, pagespeed and backlinks. This gateway validates registered service inputs, delegates to the strict fixture subject/service binding introduced in v327, and returns the output contract with `execution_kind=BOUND_FIXTURE_PROCESSOR`. It refuses unbound fixtures and does not silently downgrade to `execute()`.

Tests: `tests/test_gateway_bound_v328.php` (13 checks), `tests/test_bound_offline_fixtures_v327.php` (16 assertions), `tests/all_35_offline_gateway_v231.php` (247 assertions; 4 fixture processors, 31 fixture replays, no live API or billing). PHP lint results: `verification/v328/php_lint.json`.

**Limits:** The legacy `execute()` method is retained for compatibility and still accepts unbound fixtures. No claim that all production callers use the new strict gateway. Four processors replay synthetic evidence, not real measurements; 31 other services are fixture-only in this test. MySQL, browser, payments and live integrations remain untested. Project is not production-ready.
