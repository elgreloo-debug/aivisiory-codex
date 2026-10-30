# Remaining work before client launch — v470 ordered plan

1. Provision isolated target environment: Oracle MySQL, phpMyAdmin, Apache/PHP and a supported browser. Keep it separate from production data.
2. Execute migrations on clean MySQL, test repeat behavior, constraints, rollback and restore. Investigate gaps 033–038 without placeholder files.
3. Complete multi-user authenticated DB/HTTP security acceptance across sessions, RBAC, CSRF, IDOR, SQLi/XSS/SSRF, tenant/project isolation, uploads, queues, exports and admin routes; fix confirmed issues.
4. Individually certify all 349 factors against every mandatory criterion; keep explicit PASS/FAIL/BLOCKED statuses and attach evidence.
5. Complete all 35 service journeys in MySQL and browser, including saved results, client-visible evidence/recommendations, correction and recheck.
6. Run the complete financial lifecycle and concurrency/idempotency/reconciliation checks; measure actual cost and validate the 70% margin target while preserving the $10 minimum top-up.
7. Browser-test the single shared interface for EN/RU/UA, mobile and accessibility; compare visually with approved V8.13.
8. Resolve the 27 planned routes and finish required admin/localization/support workflows.
9. Perform load/resource, queue, cache/deduplication, timeout/retry and cost-protection tests; rehearse backup/restore, monitoring and incident response.
10. Complete independent security/config/secrets review and legal/support operations readiness.
11. Run a limited customer pilot, measure value and economics, then confirm pricing and launch messaging.
12. Consider external integrations only after separate owner authorization; test approved sandbox paths before production credentials.
13. Release only after all P0 gates pass, P1 operations are signed off, and pilot evidence supports client value.

**Current status:** NOT READY. v470 detailed report: `docs/FULL_AUDIT_v470_RU.md`; evidence bundle: `verification/v470/`.

### v471 note

Development has extended page-local factor observations, but per the owner's request no tests were run. Treat all v471 changes as unverified; execute the full deferred verification plan before launch.
