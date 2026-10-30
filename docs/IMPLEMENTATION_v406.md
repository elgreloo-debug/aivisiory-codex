# AIVisiory v406 — batch service evidence audit

## Scope
- Added `tests/test_service_batch_evidence_v406.php`: registry-driven check of all 35 services, negative invalid-project checks, and 14 curated supplied-data positive fixtures.
- Results persisted to `verification/v406/service_batch.json` with each service's status, observed metric or explicit limitation. Fixture data is synthetic; no live provider/API invoked.
- Corrected the test harness period input to use `start` and `end` as required by `Input::period` (not a nested `period`). This was a test-fixture defect, not a confirmed application defect.

## Results
- Negative `INVALID_PROJECT` validation: 35/35 PASS. This checks only this guard, not full ACL.
- Positive supplied-data fixtures: 9 PASS, 5 BLOCKED_ENV due to absent mbstring, 0 confirmed FAIL, 21 NOT_COVERED by this new fixture suite.
- Existing 35/349 no-evidence test passes. 349 factors without evidence are `NOT_MEASURED`; this is not implementation completeness.
- Existing internal linking graph regression passes.

## Gaps and next steps
- Build positive/negative domain-specific fixtures for remaining 21 services, especially HTML/DOM services, saved-report/context services, and opportunity processors.
- Install `mbstring`, DOM and PDO drivers in an environment that permits package installation and rerun blocked tests; do not infer success from skips.
- Add deeper ACL, finance and HTTP integration testing; keep live APIs disabled until agreed integration phase.
- Full 35-service functionality, 349 factor measurements, browser and MySQL end-to-end readiness are NOT certified.
