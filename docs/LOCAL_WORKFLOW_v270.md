# Local supplied-HTML workflow — v270

## User path

Dashboard → `/aivisiory/analysis-workspace` → create/select a project → preview a URL list or TXT/CSV/XLSX file → explicitly save valid URLs → select a saved URL → paste its HTML → analyze/save → see evidence and prioritized recommendations together → reopen the immutable report by its permalink or history.

The new project form reuses `ProjectCreator`. Its optional `return_to=analysis-workspace` target is an exact allowlist value, never an arbitrary redirect URL. Import reuses the existing bounded `UrlFileParser` and `UrlIntake` validation, normalization, domain restriction and deduplication. Saving URLs does not fetch, analyze or charge for them. The previous stateless local analyzer and live SEO report routes remain available.

This is the existing unbilled development/local-analysis capability with persistence, not a subscription, free trial, commercial price or enabled paid execution. No external provider, remote HTML fetch, full-site crawl or wallet mutation is introduced. The user must supply HTML. The system does not independently verify that the HTML matches the claimed URL or its current remote state. It must never certify live fixes, indexing, ranks, growth or causal uplift from this data.

## Persistence contract

Migration 025 creates `local_page_reports` independently of `seo_page_checks`. Each snapshot records tenant/project/URL/user, the input fingerprint, analyzer version, source `USER_SUPPLIED_HTML`, finding count, JSON evidence/recommendations and a UTC save time. The raw HTML is not stored. Its title/description and derived evidence can remain in the result and are therefore still access-controlled user data.

Each request has a 32-character lowercase hex idempotency key. The unique scope is tenant+project+user+key; the fingerprint is SHA-256(canonical saved URL + NUL + original HTML bytes). Same key/same input returns the prior report without recomputing or making a second row. Same key/different input returns 409. The saved analyzer version is not part of the input fingerprint, so replay can still return the original snapshot after a future algorithm version change.

The transaction locks active tenant/project membership and the saved URL before checking replay, rate and insertion. It rechecks URL ownership and project-domain normalization. Concurrent duplicate PDO connections must produce one insert and one replay. Local execution is bounded to 1 MiB UTF-8 HTML, a 128 KiB JSON report and 60 new snapshots per user/project over ten minutes. Replays remain usable at the limit. Membership revocation is serialized with the write and prevents subsequent reads/replays. Password-reset session version checks from v269 still apply.

No fabricated `LIVE_HTML` rows or financial ledger entries may be written. These reports are linked separately from live report history. They do not update SEO scores, verified growth, fix-verification or other provider-derived metrics.

## Routes and data access

The clean route registry owns three new routes: `/analysis-workspace`, `/api/project-urls`, `/api/local-reports` under `/aivisiory`. Apache configurations are regenerated/updated; the local PHP router reads the same registry. There are 53 app routes and still 35 services.

`GET /api/project-urls?project_id=...&page=...&q=...` returns at most 20 URLs. `GET /api/local-reports?project_id=...&page=...&q=...&state=all|issues|clear&sort=newest|oldest|most_issues|fewest_issues` returns only list metadata, at most 20 rows. `GET` with `report_id` returns one scoped snapshot. `POST /api/local-reports` requires JSON `csrf`, `project_id`, `url_id`, `html`, `request_key` and an authenticated session.

Read queries join active project/tenant memberships. Numeric pagination and Show more request a new server slice with vanilla fetch. The initial project/URL/report lists and selected report are server-rendered in PHP. Project selection is itself bounded to 20 per page; an explicitly selected authorized project outside that slice can additionally appear as the active option. Sort is an allowlist; search values are bound parameters and LIKE metacharacters are escaped. OFFSET pagination is used; keyset migration may be needed at very large scales.

## UI safety

All normal page labels/actions/evidence are localized EN/RU/UA; `uk` is used internally. Server output uses htmlspecialchars, JSON config uses JSON_HEX_* flags, and dynamic report content uses textContent. Submitted HTML is never rendered/executed as HTML. Scripts/styles are external and compatible with the strict existing CSP.

The frontend disables confirmation after input changes, including changes during an in-flight preview. Empty file fields must have a stable preview fingerprint. Pending save retries retain their key after a network failure. Numeric navigation replaces rows; Show more appends only the next slice and deduplicates row IDs. New filter requests cancel stale fetches. Clipboard failure gives a localized message; no clipboard API is assumed to exist.

## Reproduction and limits

`python3 scripts/audit_v270.py` runs standalone PHP regression and lint. `bash scripts/run_audit_v270.sh` uses the exact opted-in disposable database from v268/v269 and runs the new `tests/integration/local_workflow_v270.py` plus prior integration tests.

Optional frontend DOM execution: install **jsdom 30.1.3** in an external test-only directory, configure NODE_PATH to that directory's node_modules, and set `AIV_TEST_JSDOM=YES`. Node/jsdom are test tools and are not application dependencies. The DOM helper executes actual frontend JS and calls the real local HTTP server. It simulates one lost save response after server success and mocks clipboard writes. It does not provide a real browser, layout engine, TLS validation, accessibility certification or real OS clipboard test. Without explicit DOM test configuration its report is SKIP.

The upgrade branch first uses the v269 fixture to produce populated migration 024, then `local_upgrade_v270.py` applies 025 twice, preserves its account/wallet/URL and saves/reopens the first local report. Both require an initially empty `aivisiory_test_upgrade` schema with the documented destructive-test opt-in. Never use these scripts with customer or production databases.

Open: real browser/mobile/assistive-technology flows, production Apache/TLS, large-scale pagination and abusive write load, report retention/deletion, live data integrations, verified pricing, paid orchestration and real payment/email delivery. The local pipeline cannot certify full production readiness.
