# Critical work closeout — v459 (2026-10-28)

## Result

The project has not reached client launch readiness. One critical code defect was corrected: the runtime database vendor policy previously accepted MariaDB despite the owner's requirement for MySQL. The app now accepts Oracle MySQL 8.0/8.4 only and rejects MariaDB and compatible forks. The policy is enforced by the shared PDO connection and migration command.

The user's single-interface decision remains in force: Business/Professional/Agency modes stay removed; all clients use the same workspace and functionality.

## Current verification

- Runtime database policy: 13/13 cases pass.
- PHP test scripts: 383 pass, 0 fail, 0 blocked.
- Offline regression gate: 22/22 pass; PHP lint: 275 files, no errors.
- Public website PHP HTTP smoke: 9/9 pass across EN/RU/UA and selected routes.
- Unauthenticated private-route HTTP checks: 3/3 pass.
- Service supplied-data workflows: 35/35 positive, 35/35 negative, 35/35 oversized; server-side report rendering 35/35.
- Migration static inspection: 35 files, 63 statements, 59 table declarations and 56 foreign-key references; no static findings. Gaps 033–038 were not filled with placeholders.
- Migration plan enumerated all 35 migration files without changing a database.

Evidence files are under `verification/v459/`. Historic MariaDB runs are clearly retained as historical data; they do not count as MySQL acceptance.

## Critical launch blockers still open

1. Oracle MySQL could not run in this sandbox: the managed environment denies Unix socket creation. No DSN is configured. Clean migration, repeat, constraints, recovery and DB-backed acceptance therefore remain unverified.
2. Apache runtime and browser automation are unavailable due process/group restrictions and missing/broken browser tooling. Real browser/mobile/accessibility review and the V8.13 visual comparison remain unverified.
3. The 349-factor matrix has 0/349 complete end-to-end certifications. Factor evidence, calculations, ACL, billing, persistence, client display and recheck require individual acceptance.
4. All 35 services passed deterministic local fixtures and server-side render contracts, but customer browser journeys and repeat-check acceptance remain incomplete.
5. Wallet settlement has partial offline coverage; refunds, budget controls, full reconciliation and measured cost/margin are incomplete. The $10 minimum top-up and 70% margin target are preserved; actual margin is unknown.
6. Production credentials/accounts and real integration test environments are absent. Provider, Google, OAuth and payment acceptance was not performed.
7. Production backup/restore, load/performance, monitoring, operational runbooks and customer pilot evidence remain incomplete.

## Next work, in required order

1. Run this v459 tree in an isolated environment with Oracle MySQL 8.0/8.4, Apache/PHP and a browser. Apply and repeat all migrations; verify constraints and backup/restore.
2. Run authenticated HTTP and browser security/regression checks for auth, sessions, RBAC, CSRF, IDOR, SQLi/XSS, tenant isolation, reports, exports, queues and admin.
3. Complete financial lifecycle and reconciliation against MySQL; define/test refund and budget behavior, measure unit costs and validate margin.
4. Certify each service and each of the 349 factors through evidence, algorithm, recommendation, persistence, display, ACL/billing and repeat-check; update matrices only from proof.
5. Compare against the approved V8.13 prototype; finish EN/RU/UA mobile/accessibility and route acceptance.
6. Complete performance/operations checks and a limited client pilot before production launch.

## Decision

**Not ready for clients or production.** The code-level MySQL vendor mismatch and PHP/offline regressions are resolved, but required MySQL runtime, browser, financial, per-factor, production-operations and customer-outcome evidence is still absent. No claim of full completion is made.
