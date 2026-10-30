# Supplied-page set contract v275

Mandatory349/35 source remains binding. Bounded local comparison only, no remote crawl, automatic publishing or paid dispatch.

POST existing `/aivisiory/api/local-reports`: `{csrf, project_id, report_kind:"page_set", request_key:"32lowercasehex", lang:"en|ru|ua", pages:[{url_id:1,html:"..."},{url_id:2,html:"..."}]}`. URL strings/source are not accepted as page inputs; the server binds stored owned URLs.2..20 unique IDs; sum UTF8 HTML<=1MiB, existing raw body cap1.1MB. Case/normalization of the main-text method is versioned; very short or ambiguous text is NOT_MEASURED, not a pass. No raw text is persisted. Minimum40 chars is a comparison guard only.

Source USER_SUPPLIED_PAGE_SET, version page-set-v275, local nonbillable status; no independent accuracy or published fix implied. Two checks per URL: EXACT_CONTENT_DUPLICATE(A30,B20) and HREFLANG_RECIPROCITY(A22,N10). Recommendation services reuse content/technical_seo registry IDs.23 fields through shared DiagnosticReport factory; source/period/unit/reliability on metrics. Use source-specific comparison scope and no causality claims.

Hreflang only valid head annotations with full HTTP(S) targets; incoming and outgoing links considered. Missing self/return, conflicting labels and targets: ISSUE. Outside-set and unvalidated script targets: REVIEW, not a network error. Bundled language and region lists; conservative script subset. HTTP Link/sitemap sources and real rendering/indexing are not measured. Only observed self labels may feed generated return-tag suggestions; no automatic language inference or application.

Immutable027 table page_set_reports, project/user FK, request and scope hashes, indexes,20new/user/project/10min; replay precedes rate count. Ordering of pages normalized. Same key+different HTML/normalized language/URL set conflicts409. Same scope/analysis version comparison, source evidence removal not a resolved issue. Saved network/local single-page snapshots remain separate.

GET same API kind=page_set: report_id, or page/q(reportnumber)/state(all|issues|clear)/sort(newest|oldest|most_issues|fewest_issues). Server LIMIT20 and COUNT. Workspace `?project_id=N&set_report_id=R&lang=ru` shows evidence/actions/history together. Max report JSON512KiB; DOM50000elements/depth128,100annotations/page. Error does not commit a report or charge.

Regression scripts/audit_v275.py; dedicated tests/page_set_v275.php, tests/integration/page_set_workflow_v275.py with explicit disposable DB; AIV_TEST_JSDOM=YES adds optional Node/jsdom checks, NO keeps server checks. Production code requires no Node/Composer. Apply027 before opening updated workspace. Full paid flow, browser certification, public network integrations and remaining factors remain OPEN.
