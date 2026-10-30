# v298 — Local recommendation progress overlay

Adds `LocalActionProgress`, a deterministic in-memory overlay for the `LocalActionView` task list. Stable task IDs are derived from finding and action codes, while SHA-256 fingerprints include evidence and priority to invalidate outdated saved progress. The overlay computes status counts, pending count and next action, and rejects fabricated VERIFIED_FIXED transitions without independent rechecking.

This is **not** database persistence. The existing MySQL-backed `ActionProgressRepository` applies to a different action-plan schema; connecting this new overlay to it without a scoped adapter would be incorrect. Tenant/project/URL ACL and transactional persistence remain required integration tasks. No API calls were made.

Local check: `php tests/test_local_action_progress_v298.php`. Full integration/browser checks deferred to Work.
