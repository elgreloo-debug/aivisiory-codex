# v284 — Conversion Opportunities

Added optional GA4 `converted_sessions` (unique sessions with at least one conversion) to distinguish event counts from binary session conversion. Added a descriptive Wilson 95% interval when an integer number of sessions and converted sessions is supplied. Corrected rejection of `conversions > sessions`: GA4 conversion events can legitimately exceed sessions. This is not a causal uplift estimate or a guarantee of statistical representativeness.

Validated with `php -l` and `php tests/test_conversion_metrics_v284.php`. No live API, MySQL, PayPal or browser test performed. All 35 services and 349 factors are NOT certified complete.
