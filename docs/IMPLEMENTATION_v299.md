# v299 — scoped recommendation workspace

Added `src/Recommendations/ScopedActionWorkspace.php`, a pure domain adapter for managing SEO task states within an explicit tenant/project/page scope.

- Deterministic scope fingerprint for tenant, project, and HTTP(S) URL (fragments ignored).
- Optimistic revision checking prevents overwriting concurrent updates.
- Progress overlay rejects mismatched scopes; stale evidence blocks user transitions.
- User transitions cannot set `VERIFIED_FIXED` or `STILL_PRESENT`; these require a separate trusted recheck workflow.
- No MySQL persistence, authorization, authenticated endpoints, or browser integration is claimed. Callers **must** authorize tenant/project membership and persist revisions atomically.
- `tests/test_scoped_action_workspace_v299.php` covers valid transition, tenant/project/page isolation, revision mismatch, status restrictions, stale evidence and URL validation.

## Verification
PHP syntax and isolated functional test passed. Comprehensive application/DB/browser/API tests deferred to Work as requested.

## Remaining blockers
349-factor parity, 35-service certification, dashboard wiring, ACL-backed MySQL storage, admin and financial integration, external APIs and launch tests.
