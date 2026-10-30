# v375 — Unified report integrity gate

Added `PageReportContract::assertConsistent` to the production `PageReportPipeline` after factor coverage and actionable summary are generated. The gate validates the 349-factor registry, status counts, measured/unmeasured coverage, priority totals, unique findings, action-plan alignment and rejects actionable `factor_*` recommendations for factors not marked `NEEDS_REVIEW`.

`tests/test_page_report_contract_v375.php` verifies the valid all-unmeasured report and rejects manipulated coverage, orphan actions and an unmeasured-factor action. Existing regression tests are run in `verification/v375/tests.txt`.

Limits: this is a deterministic report-contract test, not a full HTML→DOM→UI browser test. DOM and mbstring PHP extensions, real MySQL, browser and external APIs remain unverified in this environment. It does not certify all 35 services or all 349 factor algorithms.
