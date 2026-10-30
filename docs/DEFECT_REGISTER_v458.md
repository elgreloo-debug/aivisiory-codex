# Defect and gap register — v458

| ID | Priority | Finding | Evidence | Next action |
|---|---|---|---|---|
| D-001 | P0 | Current MySQL 8 daemon cannot run in the managed sandbox. | v457 startup blocked by UNIX socket permission and system-group setup; migrations not rerun on MySQL 8. | Use socket-enabled isolated test environment. |
| D-002 | P0 | Current Apache worker cannot run under sandbox group restrictions. | Apache config parses; setgid to `www-data` fails. | Repeat through Apache on a compatible host. |
| D-003 | P0 | Current full auth/tenant/security suite is not rerun. | v453 historical auth/account tests passed; current v457 only guest routes 6/6. | Repeat DB-backed cases on current code with multiple users/projects. |
| D-004 | P0 | No individually certified SEO factors. | v453 matrix: all required evidence/input/algorithm/ACL/billing/output/recheck flags NO; 0/349 E2E. | Verify every factor independently. |
| D-005 | P0 | Service customer acceptance incomplete. | 35/35 local inputs, SQL save/read and recommendations passed historically; 35/35 browser-render and recheck fields BLOCKED. | Complete one browser/recheck acceptance journey per service. |
| D-006 | P0 | Billing settlement and unit economics are incomplete. | Refunds, budgets and paid-job settlement incomplete; 70% margin unverified. | Implement/verify accounting and cost capture on test DB. |
| D-007 | P1 | Planned routes/admin localization remain. | v453 audit lists 27 planned routes and incomplete admin localization. | Implement and test missing owner/admin work. |
| D-008 | P1 | V8.13 visual parity/accessibility are not accepted. | Prototype exists and has recorded SHA; no successful browser visual run. | Run browser comparison and accessibility checks. |
| D-009 | P1 | Load, operational backup/restore and production runbook acceptance absent. | No current load/production recovery evidence. | Run test-host drills. |
| D-010 | P2 | Customer utility and willingness-to-pay not demonstrated. | No client interviews or measurable pilot results in current evidence. | Run limited pilot with predefined metrics. |
| D-011 | Closed by owner direction | Persona-specific Business/Professional/Agency interfaces are cancelled. | Latest explicit instruction: one common interface/function set. v458 removes selector and query mode. | Preserve one shared client UX; retain role ACLs only for authorization. |

Historical finding: 17 positive service scenarios were BLOCKED in v449. v453 service pipeline records 35/35 positive PASS and zero environment-blocked; do not list those 17 as a current blocker.
