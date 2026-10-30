# AIVisiory v392 — project-scoped cross-page factor B20

Implemented `ProjectScopedDuplicateReport::attach()` to add B20 cross-page text comparison to an existing canonical 349-factor page report, update measured/unmeasured counts, coverage, and actionable findings and action plan. Added B20 high-priority display when measured as NEEDS_REVIEW. CoverageSummary now recognizes the explicitly labeled `PROJECT_SCOPED_TEXT_SNAPSHOTS` evidence source.

Scope checks require positive integer tenant/project/user IDs and exact matches on all supplied snapshots; target URL must match the report. Invalid or cross-project snapshots fail closed. **This is only a consistency check of caller-provided metadata**. It is NOT authentication or proof that snapshots were fetched from authorized MySQL records. The caller MUST use a trusted, membership-checked repository to load these snapshots. Do not expose this method directly to arbitrary HTTP inputs.

Tests: `tests/test_project_scoped_duplicate_report_v392.php`, `tests/test_duplicate_content_evidence_v391.php`, `tests/test_page_report_contract_v375.php` passed. Full PHP lint recorded in `verification/v392/php_lint.txt`.

Remaining: trusted MySQL repository integration and membership checks; DOM-backed end-to-end HTML parsing; UI and browser validation; service-specific wiring; all remaining 349-factor/35-service gaps; external API tests deferred.
