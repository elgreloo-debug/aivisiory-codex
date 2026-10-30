# AIVisiory v297 — local recommendation integration

- Added `Recommendations/LocalActionView.php`: deterministic P0/P1/P2 counts, duplicate action suppression, ordered next action, and evidence-preserving action list.
- Connected `action_view` to `LocalPageBundle::run` for both normal and diagnostic-version paths; no extra database calls or external API.
- Accepts both legacy `finding_code`/`action_code` and extended diagnostic `evidence.rule`/`recommended_fix` contracts.
- Reports `UNSAVED_PREVIEW` explicitly: this is **not** persisted task management and does not establish verified fixes.
- Standalone test: `tests/test_local_action_view_v297.php`. Full browser/MySQL/integration tests remain deferred to Work at user's request.
