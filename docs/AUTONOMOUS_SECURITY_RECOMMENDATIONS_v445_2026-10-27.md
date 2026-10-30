# v445 — offline command execution triage, SEO recommendations and access contracts

## Two v444 command execution signals

1. `tests/seo_worker_preflight_v161.php`: `proc_open([PHP_BINARY, $root.'/scripts/seo_worker.php'], ...)`. Uses a fixed PHP binary and fixed local worker path as argv array, not shell interpolation or HTTP input. PASS: worker refuses to claim jobs when runtime extensions are unavailable.
2. `tests/mysql_integration_smoke_contract_v177.php`: `proc_open($cmd, ...)` where `$cmd` is assembled solely from `escapeshellarg(PHP_BINARY)` and `escapeshellarg($script)` with `$script` a fixed repository file. Environment explicitly disables disposable DB. PASS: fail-closed without configured disposable DB.

These are test-only call sites. Neither is a demonstrated command injection vulnerability. This triage does NOT certify all shell-execution sites, nor prove HTTP inputs cannot reach other code paths.

## Added tests

`tests/test_offline_security_recommendations_v445.php`: 38 assertions for evidence-triggered recommendations, no false remediation for observed status, unmeasured factors remain unmeasured, rejected malformed/untrusted observations, duplicate source collisions, revoked memberships and project scoping source contracts, endpoint CSRF and project-access checks.

## Remaining limitations

- No live HTTP authentication/authorization exercise, no browser testing and no MySQL concurrency/isolation.
- Recommendation tests operate on trusted normalized evidence, not live HTML extraction or persistent recheck.
- No proof of 349 factor end-to-end certification or 35 fully functioning services.
- V8.13 visual parity not certified.
- External APIs and payments remain disconnected.
