# v345 — protected offline jobs HTTP read/create and integration audit

## Implemented
- `public/api/offline-jobs.php`: session identity, CSRF on POST, membership check via `Security::projectAccess`, bounded JSON input, scoped MySQL repository read/create. GET requires `project_id` and `job_id`; POST `action=create`, `service`, `job_id`, `project_id`, `csrf`.
- Explicitly **no client-controlled state transitions**, no dispatch, no external APIs and **no billing**. Existing `WalletReservationRepository` remains a separate transactional boundary; never call it for free offline jobs.
- Rewrites in both root and public `.htaccess` for `/aivisiory/api/offline-jobs`.
- Client workspace: localized status lookup form with same-origin GET and safe `textContent` output. It does not expose a fake run button.
- Contract test and PHP lint.

## Comprehensive server wiring audit (static; no MySQL/browser)
| Area | Existing implementation | Missing / not verified |
|---|---|---|
| Job lifecycle | Pure create/advance/validate; MySQL create/read/advance | HTTP create/read now wired; **no server worker** connecting verified execution to atomic job status/result persistence. No results field in `offline_analysis_jobs` schema. |
| Access control | SessionGuard, identity, project membership, scoped repository | Live tenant cross-access and revoked-membership tests; `offline_analysis_jobs` stores user/project but no explicit tenant_id FK. |
| Money | `WalletWorkflow`, `WalletReservationRepository` reserve/cancel/start/settle | No verified quote→job→wallet binding or atomic orchestration. Avoid billing free jobs. Real DB concurrency and reconciliation untested. |
| Local analysis | `/api/local-analyze`, `OfflineServiceGateway::executeVerified` | This route returns results but does not persist offline job lifecycle records. |
| Saved reports | `/api/local-reports`, ServiceWorkbench Store, CSV/PDF endpoints | Report storage is a separate model; no verified link to offline job records. Browser downloads untested. |
| Batch | `executeVerifiedBatch` | No authenticated HTTP batch endpoint or persisted worker. |
| Monitoring | Local evaluator and timeline | No scheduler or delivery integration. |
| 35 services | Registry and local/fixture processors | Not all services have real evidence-backed implementation. |
| Factors | Canonical registry 349 | Many factors are not measured. |
| Deploy | PHP 8 + PDO MySQL; migrations | `029_offline_analysis_jobs.sql` not applied; routing and schema untested on Apache/MySQL. |

## Release blockers
1. Build server-owned worker and persist result separately with bounded, tenant-scoped schema and idempotency; prevent concurrent double execution.
2. Implement secure paid-job quote/reservation binding, one-transaction ledger reconciliation, recovery and retry policy; preserve NOT_BILLABLE offline boundary.
3. Test migration order and foreign-key scope on real MySQL.
4. Browser/API E2E auth, project isolation, csrf, content size, duplicate job IDs, invalid statuses.
5. Audit all 35 service implementations and all 349 evidence factors; full regression suite including DOM/mbstring.

## Verification
- PHP lint: see `verification/v345/lint.json` (542 files, 0 errors).
- Six selected tests PASS; repository test is static and **not** a MySQL integration test.
- No live APIs, browser, MySQL, XAMPP or wallet transactions were executed.
