# Launch blockers — v470 (current as of 2026-10-28)

## P0 — before client use

1. **Target MySQL environment:** run Oracle MySQL in a disposable integration environment with phpMyAdmin, Apache and PHP. Apply migrations from an empty DB, repeat them as designed, validate constraints and restore/rollback. Investigate migration-number gaps 033–038 from history; do not add filler migrations. Current sandbox cannot start the MySQL daemon due to UNIX socket restrictions.
2. **Authenticated security:** run DB-backed HTTP tests with multiple users, roles, tenants and projects covering sessions, RBAC, CSRF, IDOR, SQL injection, XSS, SSRF, uploads, exports, queues and admin paths. Verify tenant/project isolation and fix/retest defects.
3. **349 SEO factors:** individually validate inputs and source quality, applicability, computation, evidence, score, uncertainty, persistence, customer display, recommendation, recheck, ACL and cost. Current individual E2E acceptance is 0/349.
4. **35 services:** complete each client-visible flow through actual MySQL save/read, browser rendering, recommendation, correction and recheck. Current fixture pass is partial evidence only.
5. **Finance:** exercise quote, budget, reserve, run, settle, release, refund, idempotency, duplicate events, parallel requests, rounding, reconciliation and actual unit-cost accounting. Keep minimum top-up $10 and prove whether 70% margin is achievable.

## P1 — before public release

6. Browser test public site, customer area and admin in EN/RU/UA; cover mobile, accessibility, navigation, forms, errors and empty states; compare against approved V8.13 prototype.
7. Resolve 27 routes currently classified PLANNED in `verification/v470/ROUTE_IMPLEMENTATION_MATRIX_v470.csv`; complete needed admin, localization and operational flows or document justified exclusions.
8. Test caching/deduplication, queues/retries/timeouts, resource caps, load and cost protection. Validate monitoring, support, backup/restore and incident recovery.
9. Complete independent security/configuration/secrets review and resolve all critical/high findings.

## P2 — commercial validation and scale

10. Run a limited customer pilot; measure time to first useful result, recommendation adoption/recheck, repeat usage, analysis cost and willingness to pay.
11. Confirm positioning, pricing and operating policies against pilot evidence before opening paid access broadly.

Live Groq, Claude, DataForSEO, Google OAuth/GSC/GA4, PayPal and production deployment remain deferred pending separate owner authorization. Current evidence and complete work order: `docs/FULL_AUDIT_v470_RU.md` and `verification/v470/`.

## v471 code-only change (not verified)

The local analyzer now emits additional markup-level evidence and recommendation contracts, but this does not close a launch blocker until the owner-authorized final test phase runs. The latest verified baseline is v470; factor certification stays 0/349.
