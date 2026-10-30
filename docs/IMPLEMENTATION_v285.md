# v285 — CTR opportunities

Added descriptive Wilson 95% intervals to qualifying imported GSC query CTR opportunities. This does not imply representative sampling, causal impact, a ranking signal or live GSC access. The existing opportunity heuristic and prior output fields remain unchanged.

Verification: `php -l src/Services/LocalDataProcessors.php`; `php tests/test_ctr_interval_v285.php`. Full integration/regression suite not certified. External API and payment connections remain disabled.
