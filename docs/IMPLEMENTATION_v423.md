# v423: release-gate regression integration

## Implemented
- Added executable `tests/test_release_gates_v423.php` covering 20 actual PHP regression groups: 35-service pipeline, page signals to canonical factors to recommendations, report preview/CSV/contracts, authentication, CSRF, project isolation, finance and wallet integrity.
- Fixed a stale v419 test fixture to supply heading counts when asserting a measured B04 status; added an explicit missing-count negative assertion. This updates the test, not the underlying production factor rule.
- Writes machine-readable `verification/v423/release_gates.json` with each test's exit code, last output lines, and explicit integration limitations.

## Observed results
- 20/20 selected regression groups PASS (see JSON).
- v422 service pipeline remains 18 positive PASS, 17 BLOCKED_ENV, 35/35 invalid-project negative PASS, 35/35 oversized negative PASS.
- HTML positive scenarios cannot execute here because PHP DOM and mbstring extensions are missing. PDO MySQL is also absent.
- Report preview and CSV export tests PASS; PDF export, database persistence, real HTTP/browser authorization, live provider API and concurrent MySQL financial transactions NOT TESTED.
- No live external API calls performed; V8.13 design untouched.

## Release blocker
Install compatible PHP extensions `dom`, `mbstring`, `pdo_mysql` in the actual PHP runtime; rerun the service pipeline and all positive fixtures, then perform database migrations, transaction concurrency, HTTP/browser authorization, and real report/PDF tests in a disposable staging environment before production.
