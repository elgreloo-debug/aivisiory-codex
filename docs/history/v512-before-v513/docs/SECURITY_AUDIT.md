# Security Audit — current code v500; last tested baseline v492

This file summarizes the last tested v492 baseline. Changes v493–v500 (PayPal status route, provider/API blocks, Google client screens, local search-intent processing, input UI and evidence display/export) have not received security testing; this is not a complete security certification. See `STATIC_DEVELOPMENT_GAP_AUDIT_v499_RU.md` and `IMPLEMENTATION_v500_RU.md`.

## Confirmed checks

- Current PHP and selected offline security/ACL/wallet suites pass; see verification/v492/php_test_report.json and verification/v492/offline_gate.json.
- Public HTTP audit found 0 failed routes; 3 blog routes are blocked by unavailable database-backed data.
- Local unauthenticated table API boundary and SQLite scope tests are included in the selected regression suite.

## Not accepted yet

- Fresh authenticated MySQL 8/Apache HTTP testing for session renewal, RBAC, CSRF, IDOR, SQL injection, XSS, tenant/project isolation, exports, queues and admin writes.
- Production TLS/secrets/logging/monitoring, backup/restore, load and incident response.

Historical v457 checks are preserved in SECURITY_AUDIT_v457.md. See the v492 audit and launch blockers.
