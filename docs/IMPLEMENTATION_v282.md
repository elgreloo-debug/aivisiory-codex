# v282 incremental development

Source: v281 full archive. Changed `src/ServiceWorkbench/Analyses.php`: lab Lighthouse performance scores (0..1) now include explicit scale, poor/needs_improvement/good assessment and threshold metadata, preserving existing metric field. Added `tests/pagespeed_lab_v282.php` for six score boundaries and three invalid inputs.

Verified: PHP syntax PASS; new test PASS. Existing `tests/service_workbench_v276.php` BLOCKED due to missing PHP DOM extension (LocalPageAnalyzer). No external APIs, payments or production DB accessed. This change does not complete 35 services / 349 factors or production readiness.
