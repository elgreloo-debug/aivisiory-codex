# AIVisiory v403 — offline graph evidence and broad regression audit

## Implemented
- `SiteInternalLinkGraph`: computes reproducible shortest directed link paths from an explicitly supplied root. Does not infer a homepage or invent paths for unreachable nodes. Bounded to 100 supplied pages.
- `ProjectGraphFactorIntegration`: includes shortest-path evidence for the target in E01 and validates path length/end point before accepting it.
- Added `tests/test_graph_paths_v403.php` for multiple possible paths, unreachable nodes and absent root.

## Checks
- PHP lint: 650 files, no syntax errors.
- Targeted graph tests: 3 PASS.
- Broad suite: 310 PASS, 19 FAIL, 16 SKIP/partial (345 test scripts). See `verification/v403/full_suite.json` for exact test-level outcomes. Several failures are missing DOM/mbstring, some may be stale fixture assumptions; do not classify all as environmental without investigation. Some tests print SKIP but return nonzero and are classified as failures by the runner.

## Remaining autonomous work
1. Triage 19 failing tests one by one and repair actual regressions, while clearly separating unavailable PHP extensions.
2. Validate every one of 35 service implementations with positive and negative fixtures; no-input contract tests are insufficient.
3. Map all 349 factors by evidence source, measurement rule, confidence and reporting; no evidence must remain NOT_MEASURED.
4. Expand content-gap and cannibalization beyond user-provided keyword overlaps; add safe semantic evidence only when measurable.
5. Finish HTTP ACL, finance, report UI, localization and provider mocks.
6. Execute MySQL, DOM, browser and live external API integrations only when environments and agreed phase permit.
