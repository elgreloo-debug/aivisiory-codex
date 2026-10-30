# v448: business boundaries and Work entry

Focused offline tests: `php tests/test_business_boundary_v448.php`. Checks nested secret rejection, strict dates/periods, finite numeric metrics, strict database cents, settlement gating.

Run all test commands and inspect `verification/v448/business_boundary_results.json`. Do not interpret static or mocked tests as live database isolation, real HTTP authorization, or successful API/payments.

## Integration acceptance order
1. Isolated disposable MySQL database and version detection; migrations and rollback; no production data.
2. Start PHP HTTP server with DOM/mbstring/PDO MySQL; authenticate test users from two tenants and two projects.
3. Exercise IDOR, CSRF, RBAC and cross-project report access over real HTTP.
4. Wallet concurrency: reserve, settle, release, replay and reconciliation under simultaneous transactions.
5. All 35 services with valid inputs; evidence, recommendations, persisted report, export and recheck.
6. All 349 factors mapped to actual input/algorithm/evidence/output, classify blocked vs certified.
7. Browser EN/RU/UA and approved V8.13 screenshot comparison after obtaining canonical prototype.
8. Only with separate approval: live provider API and PayPal sandbox testing.

Never claim production readiness until all required gates pass.
