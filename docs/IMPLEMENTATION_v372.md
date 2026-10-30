# v372 — Unified evidence-backed actions

- Connects canonical factor report to `PageReportPresenter::build` on the existing one-page `actionable_summary` report.
- Only `NEEDS_REVIEW` factors with an explicit `EVIDENCE_BASED_REVIEW` recommendation and typed trigger become actionable findings; `NOT_MEASURED` and generic review placeholders do not.
- Adds actionable cases for G15 unanswered question candidates, B16 empty link anchors, G14 empty headings; existing evidence-based factor recommendations also feed the report.
- Avoids duplicate A03 noindex and A24 invalid JSON findings when legacy HTML findings exist.
- Does not infer search rankings, AI citations or content correctness. Real DOM/browser and MySQL integration tests remain outstanding.
- Test: `php tests/test_unified_factor_actions_v372.php`.
