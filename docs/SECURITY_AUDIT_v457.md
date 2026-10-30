# Security Audit — v457

## Verified now

The current PHP HTTP server returned 403/401 for six unauthenticated route/privacy checks: `/seo_action_workspace.php`, `/project_effectiveness.php`, and `/action_progress.php`; no private content markers appeared. Static route alignment retains protected zones. PHP offline security/adversarial suites included in the 22/22 offline gate passed.

## Not verified now

No DB-backed user identity, session rotation, RBAC matrix, CSRF token acceptance/rejection, cross-tenant/project IDOR, SQL injection, stored/reflected XSS, SSRF/DNS rebinding, upload, OAuth state/nonce/token encryption, rate limits, queue authorization, admin permission, concurrent financial operation or full report/export cases were rerun because no MySQL server or Apache/browser test is available.

## Historical evidence

`verification/v453/final_audit.json` records earlier auth/account/wallet/service HTTP/SQL tests on PHP 8.3.6 + MariaDB 10.11.14. They remain useful but are not current MySQL/Apache acceptance.

## Required closure

Run the v453 integration gate against an isolated disposable MySQL database, add explicit test evidence for each security property in the preservation matrix, fix confirmed defects, and repeat the full suite. Never include real secrets in a package. Live OAuth/API tests wait for separate permission.

## v468 loopback update — 2026-10-28

Fixed the local-analysis API error contract: HTTP 401 now returns `UNAUTHENTICATED`, HTTP 403 returns `FORBIDDEN`, and an internal failure returns a generic 503 without leaking exception details. Fresh local HTTP evidence: public pages 9/9, unauthenticated API/auth 5/5, additional API boundaries 8/8, security smoke 3/3. The API test scripts now assert error codes as well as HTTP status. Details are in `verification/v468/LOCAL_PROGRESS_v468_RU.md`.

These remain guest-only checks against PHP's built-in server. They do not certify authenticated RBAC, CSRF acceptance, IDOR isolation, MySQL or Apache behavior; those remain blocked by the local sandbox runtime constraints.


## v469 current audit (2026-10-28)

Read `docs/FULL_AUDIT_v469_RU.md`, `verification/v469/LOCAL_PROGRESS_v469_RU.md`, and `verification/v469/full_audit.json` before further edits. Current PHP suite is 386 PASS, 1 PARTIAL (live cURL intentionally skipped), 0 FAIL; offline gate 22/22 and lint 275 files/0 errors. Public HTTP 9/9; anonymous API auth/boundary 5/5 + 8/8; anonymous security smoke 3/3. All 35 curated service fixture pipelines pass, but current MySQL persistence, customer browser rendering and recheck remain unverified; overall service coverage PARTIAL. Factor catalogue integrity is 349 unique rows; individual E2E acceptance remains 0/349, all BLOCKED. Static migration gate: 35 files, 63 statements, 59 tables, 56 FK refs; 033–038 gaps left untouched; database execution NOT TESTED. Oracle MySQL daemon is blocked by sandbox UNIX socket permission, Apache runtime by setgid, browser tools unavailable; historical MariaDB is not MySQL proof. Launch readiness NOT_READY with 7 blockers. Only generated Python bytecode cache was removed; preserve historical evidence/specs/migrations. Single common interface remains required; persona modes stay cancelled. No live provider/payments without separate approval. Follow ordered P0/P1/P2 work in the full report.
