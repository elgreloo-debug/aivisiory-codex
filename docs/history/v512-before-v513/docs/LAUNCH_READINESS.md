# Launch Readiness — code v501; last full test audit v492 (pre-change)

**Decision: NOT READY FOR CLIENTS / production.**

| Gate | Current status | Evidence / limitation |
|---|---|---|
| PHP unit scripts | PASS 394/394 | verification/v492/php_test_report.json; test-file count, not assertion count |
| Offline regression subset | PASS 26/26 | Selected gates only |
| PHP lint | PASS 734 files | verification/v492/php_lint.json |
| Python / JSON syntax | PASS 96 / 620 files | Static parse only |
| Local public HTTP | 75 PASS / 0 FAIL / 3 BLOCKED | Blog landing routes require MySQL-backed data |
| Migration parser | PASS 39 files / 0 parser errors | Database apply/repeat/restore not run; version gaps 033–038 retained |
| MySQL 8 runtime | BLOCKED | Sandbox rejects UNIX socket creation before TCP startup |
| Apache | BLOCKED | Binary present; /etc/apache2/apache2.conf absent |
| Browser/mobile/accessibility | NOT RUN | Chrome/Chromium unavailable |
| Services | 0/35 certified | Shared fixtures are not per-service E2E acceptance |
| SEO factors | 0/349 certified | 28 local HTML observations do not certify factor algorithms or lifecycle |
| Code changes after v492 | NOT TESTED | v493–v501; latest static traceability and IO schemas are drafts, not runtime agreement |

The v492 results do not validate the v493–v501 code changes. Read the [v501 implementation note](IMPLEMENTATION_v501_RU.md), the [static development gap audit](STATIC_DEVELOPMENT_GAP_AUDIT_v499_RU.md), the [v492 test audit](IMPLEMENTATION_v492_RU.md) and the [current launch backlog](REMAINING_TO_LAUNCH.md) before any client deployment.
