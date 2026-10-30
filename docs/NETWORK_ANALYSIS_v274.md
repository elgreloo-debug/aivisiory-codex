# Network analysis v274: operator execution and customer read path

Status: bounded operator pipeline implemented; customer paid dispatch OPEN. Preserve mandatory349 factors/35 services and full source prompt. No free commercial start, subscription or full-site crawl introduced.

## Run

Apply026 to the configured MySQL/MariaDB database. Use existing private database configuration. Only a trusted filesystem operator may invoke `scripts/network_analysis_v274.php`; it requires `AIVISIORY_OPERATOR_NETWORK_ANALYSIS=YES`, `--confirm-network`, `--tenant=N --user=N --project=N --url-id=N --request-key=<32 lowercase hex> --lang=en|ru|uk|ua`. Project/URL membership is checked before claim and again before publishing. No user-entered target URL or source is accepted. Unknown/failed/pending key retries never redispatch. The CLI is not a paid client operation and does not mutate wallets. Do not expose it as a public endpoint.

`NetworkReportStore::run` accepts an optional server-side HttpTransport only for explicit PHP integration/tests. Test-only routing lives under tests/support, never loaded by production app routes. No environment or HTTP flag bypasses private-IP/DNS policy in production.

## Sources and storage

Separate026 table network_analysis_runs with CAPTURING/COMPLETE/FAILED. NETWORK_HTTP + network-diagnostics-v274 production source; CONTROLLED_HTTP_TEST + controlled-diagnostics-v274 injected transport source. Source-specific comparisons; no relabeling local user captures or historical LIVE_HTML. Stored bundle network-bundle-v274. No raw bodies, no content auto-application, no global/causal scores.

Claim transaction commits before HTTP; existing per-user/tenant/URL rate limits apply. Key hash binds stored URL/ID, normalized language, source and version. Access revoked during capture results in FAILED/FORBIDDEN with no report body. Crash can leave CAPTURING; no automatic retry or lease recovery is implemented yet. Failed results carry sanitized codes; broad DB availability failures may require manual investigation.

## Read

Authenticated GET `/aivisiory/api/local-reports?project_id=N&report_kind=network` supports page,q,state(all|issues|clear),sort(newest|oldest|most_issues|fewest_issues); page size20, separate COUNT and limited query. Add report_id for one completed report. No network POST supported. Source is always explicit.

Workspace: `/aivisiory/analysis-workspace?project_id=N&network_report_id=R&lang=ru`. Separate history, server search/filter/sort, numeric pages+Show more; results and23-field recommendations together. Local HTML POST remains unchanged. Internal CLI/admin access is not granted to customers by reading reports.

## Limits

Same-origin redirects only; requested URL distinct from final document base. Invalid/empty/nonUTF8/non text/html or incomplete responses have no HTML findings; available HTTP/robots/sitemap evidence remains explicit. Meta/header conflict is unmeasured without HTML. Robots/sitemap MIME/location constraints and no recursion; original capture timestamps retained per observation. Capture failures never become demonstrations. Public DNS/TLS production transport, full browser, commercial billing and remaining factors/services are not certified.
