# AIVisiory v336 — autonomous monitoring transition detection

Added transition analysis to `LocalMonitoringEvaluator`: `NEWLY_TRIGGERED`, `RESOLVED`, `UNCHANGED`, `UNKNOWN`, plus `newly_triggered_count` and `resolved_count`. Strict comparisons preserve threshold equality semantics. Missing previous/current observations yield `UNKNOWN` instead of claiming a new incident or resolution. No notifications are sent, no background scheduler is enabled, and no billing occurs.

Regression: `tests/test_monitoring_transitions_v336.php`, `tests/test_monitoring_evaluation_v332.php`, `tests/test_verified_operational_v335.php`. See `verification/v336/php_lint.json`.

Still not production-ready: most of 349 factor algorithms and end-to-end coverage of 35 services remain incomplete; admin/client/finance require full functional verification; MySQL, browser, DOM/mbstring and external integrations are deferred to Work. This stage does not claim those tasks are finished.
