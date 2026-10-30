# v308 — typed factor evidence in canonical page report

Added `src/Seo/FactorEvidence.php` and wired its deterministic HTML-only observations into `PageReportPipeline::analyze()` as `factor_evidence`. Covers **evidence for 8 canonical IDs**: B01, B02, B03, B04, B10, B14, B16, B17. This does NOT certify these factors complete, nor implement the other 341 factors. All observations carry a provenance and limitations; absent signals are NOT_MEASURED, never fabricated. Source mismatch is rejected. No additional API, MySQL or billing dependency.

New unit test `tests/test_factor_evidence_v308.php` covers observed, needs-review, missing evidence and mock-source rejection. PHP syntax verified. Full DOM-backed integration cannot be exercised in this environment because DOM/mbstring are unavailable. The `factor_evidence` response contract needs UI rendering, localization and persistent-report migration review before production.

Next: add verified, bounded factor evidence for additional local HTML signals; show factor evidence on the existing one-page report; reconcile actual implementation against 349-factor/35-service backlog; finish authenticated client/admin/billing contracts and defer live provider tests to Work.
