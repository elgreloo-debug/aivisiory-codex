# Full Project Audit — AIVisiory v458

Current comprehensive customer value, readiness, rating, evidence ledger, risks and ordered backlog are in `CLIENT_VALUE_AND_READINESS_AUDIT_v458.md`.

**Decision: NOT READY FOR CLIENTS or production.** The codebase has substantial SEO service breadth and strong historical test evidence. The unresolved gaps are individual 349-factor acceptance, browser/recheck workflows, financial settlement and economics, target MySQL/Apache/browser acceptance, admin completeness, load/restore drills and customer validation.

## Project snapshot

- 63 registered route records; 27 canonical routes were still marked planned in v453.
- 25 public page records and 18 seeded blog records with EN/RU/UA content keys.
- 35 services. In v453, local algorithm, negative/oversized cases, HTTP/SQL persistence and recommendation output were marked PASS for all 35. Browser rendering and factor recheck were BLOCKED for all 35; overall service status PARTIAL.
- 349 unique factor rows. 0/349 individually certified end to end. The v453 matrix lists 198 as not implemented in the legacy assessment, 114 partially implemented, 36 needing a connection and 1 mock-only; those are inventory assessments, not standalone runtime acceptance.
- 35 migration files; v453 clean/repeat application passed on MariaDB 10.11.14. Migration numbers 033–038 remain absent; do not invent placeholders. Current MySQL 8 validation has not run.
- PHP 8.3.6 with DOM, mbstring and PDO MySQL installed in the current workspace. Current MySQL and Apache daemons cannot run under the container's socket/setgid restrictions.
- V8.13 approved prototype is present in `docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html`; visual parity has not been established.
- Current direction: one shared interface and feature set for all clients. Persona modes were removed on explicit owner instruction.

## Evidence versions

Historical DB-backed v453 evidence (PHP 8.3.6 + MariaDB 10.11.14): migration apply/repeat/status PASS; 21 offline suites; lint 275 files; 35 positive, negative and oversized service cases; wallet race: 8 requests, one credit, seven replays; 22 auth HTTP, 61 account HTTP, 272 service HTTP/SQL and 48 wallet HTTP cases. This is useful historical evidence, not a re-run on target MySQL 8.

Current v457 evidence: offline gate 22/22, lint 275 files, public HTTP smoke 9/9, guest auth/privacy smoke 6/6; browser component unavailable. v458 adds a shared-interface regression test and removes all persona mode logic. Details and launch ratings: `CLIENT_VALUE_AND_READINESS_AUDIT_v458.md` and `verification/v458/`.


## v469 current audit (2026-10-28)

Read `docs/FULL_AUDIT_v469_RU.md`, `verification/v469/LOCAL_PROGRESS_v469_RU.md`, and `verification/v469/full_audit.json` before further edits. Current PHP suite is 386 PASS, 1 PARTIAL (live cURL intentionally skipped), 0 FAIL; offline gate 22/22 and lint 275 files/0 errors. Public HTTP 9/9; anonymous API auth/boundary 5/5 + 8/8; anonymous security smoke 3/3. All 35 curated service fixture pipelines pass, but current MySQL persistence, customer browser rendering and recheck remain unverified; overall service coverage PARTIAL. Factor catalogue integrity is 349 unique rows; individual E2E acceptance remains 0/349, all BLOCKED. Static migration gate: 35 files, 63 statements, 59 tables, 56 FK refs; 033–038 gaps left untouched; database execution NOT TESTED. Oracle MySQL daemon is blocked by sandbox UNIX socket permission, Apache runtime by setgid, browser tools unavailable; historical MariaDB is not MySQL proof. Launch readiness NOT_READY with 7 blockers. Only generated Python bytecode cache was removed; preserve historical evidence/specs/migrations. Single common interface remains required; persona modes stay cancelled. No live provider/payments without separate approval. Follow ordered P0/P1/P2 work in the full report.


## Latest audit v470

Public route defect fixed: configured feature pages now map by URL slug to localized content; localized FAQ content was added. Current static public HTTP audit: 75 PASS, 3 DB-blocked blog routes, 0 FAIL. See `docs/FULL_AUDIT_v470_RU.md` and `verification/v470/`. Production is still NOT READY: MySQL/authenticated security/browser/finance remain unverified and factors are 0/349 certified.

## v471 development update (untested by owner request)

Added bounded page-local markup evidence and canonical factor mappings for 40 factor IDs; connected those observations to factor recommendations and the unified report action plan. No tests or lint were run, per the owner's instruction to defer all testing until development is complete. The v470 service/route matrices carry forward unchanged. Individual E2E acceptance remains 0/349 and launch readiness is unchanged. Details: `docs/IMPLEMENTATION_v471_RU.md`, `verification/v471/`.

v471 also adds a collapsed, same-page factor evidence panel to the existing SEO preview, showing only measured observations and their limitations. It does not expose unmeasured factors as findings and does not change the production decision.
