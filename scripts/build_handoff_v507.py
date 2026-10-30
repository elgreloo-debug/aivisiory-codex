#!/usr/bin/env python3
"""Build v507 static contracts/matrices. No application code or test runner is invoked."""
import csv
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "verification/v507"
OUT.mkdir(parents=True, exist_ok=True)

contracts = json.loads((ROOT / "config/service_io_contracts_v506.json").read_text(encoding="utf-8"))
HTML = {"page_seo", "technical_seo", "metadata", "content", "geo_readiness", "schema", "images", "internal_links", "broken_links", "indexability", "robots_sitemap", "fix_verification"}
DETAILS = {
    "gsc": ("src/ServiceWorkbench/Analyses.php::gsc -> src/ServiceWorkbench/Analytics.php::gsc", {"period":"object", "rows":"array", "metrics":"object", "method":"string"}),
    "gsc_queries": ("src/ServiceWorkbench/Analyses.php::gsc_queries -> Analytics::gsc", {"period":"object", "rows":"array", "metrics":"object", "method":"string"}),
    "cannibalization": ("src/ServiceWorkbench/Analyses.php::cannibalization -> Analytics::cannibalization", {"period":"object", "overlaps":"array", "query_page_summaries":"array", "metrics":"object", "method":"string"}),
    "ga4": ("src/ServiceWorkbench/Analyses.php::ga4 -> Analytics::ga4", {"period":"object", "currency":"string", "rows":"array", "metrics":"object", "method":"string"}),
    "rank_tracking": ("src/ServiceWorkbench/Analyses.php::rank_tracking", {"observed_at":"string", "keyword":"string", "location":"string", "observations":"array", "metrics":"object", "method":"string"}),
    "backlinks": ("src/ServiceWorkbench/Analyses.php::backlinks", {"observed_at":"string", "target_url":"string", "links":"array", "metrics":"object", "method":"string"}),
    "pagespeed": ("src/ServiceWorkbench/Analyses.php::pagespeed", {"observed_at":"string", "kind":"string", "metrics":"object", "assessments":"object", "method":"string"}),
    "mobile": ("src/ServiceWorkbench/Analyses.php::mobile or Executor HTML branch", {"observed_at":"string", "metrics":"object", "method":"string"}),
    "competitor_analysis": ("src/ServiceWorkbench/Analyses.php::competitor_analysis -> Analytics::competitor_analysis", {"period":"object", "pages":"object", "gaps":"array", "gap_evidence":"array", "metrics":"object", "method":"string"}),
    "content_gaps": ("src/ServiceWorkbench/Analyses.php::content_gaps -> Analytics::content_gaps", {"period":"object", "pages":"object", "gaps":"array", "gap_evidence":"array", "metrics":"object", "method":"string"}),
    "keyword_research": ("src/ServiceWorkbench/Analyses.php::keyword_research -> Analytics::keywords", {"period":"object", "keywords":"array", "clusters":"array", "metrics":"object", "method":"string"}),
    "keyword_recommendations": ("src/ServiceWorkbench/Analyses.php::keyword_recommendations -> LocalAdditionalProcessors::result", {"topic":"string", "checks":"array", "method":"string", "caveat":"string"}),
    "ai_mentions": ("src/ServiceWorkbench/Analyses.php::ai_mentions", {"observations":"array", "metrics":"object", "method":"string"}),
    "ai_page_analysis": ("src/ServiceWorkbench/Analyses.php::ai_page_analysis", {"observed_at":"string", "provider":"string", "facts":"object", "suggestions":"array", "metrics":"object", "method":"string"}),
    "search_intent": ("Executor HTML branch -> LocalPageAnalyzer exact-token path OR Analyses imported-AI path", {"diagnostics":"object", "query_alignment":"object", "search_intent_scope":"string", "limits":"array"}),
    "decline_detection": ("Analyses -> LocalDataProcessors::run()['result']", {"alerts":"array", "points_checked":"integer", "threshold_percent":"number"}),
    "growth_opportunities": ("Analyses -> LocalDataProcessors::run()['result']", {"trend":"object", "keyword_count":"integer", "opportunity":"string", "method":"string"}),
    "action_plan": ("Analyses -> LocalDataProcessors::run()['result']", {"actions":"array", "count":"integer"}),
    "ctr_opportunities": ("Analyses -> LocalDataProcessors::run()['result']", {"opportunities":"array", "rows_checked":"integer", "method":"string"}),
    "ranking_opportunities": ("Analyses -> LocalDataProcessors::run()['result']", {"opportunities":"array", "rows_checked":"integer", "method":"string"}),
    "post_fix_impact": ("Analyses -> LocalDataProcessors::run()['result']", {"metrics":"object", "attribution":"string"}),
    "conversion_opportunities": ("Analyses -> LocalAdditionalProcessors::run()['result']", {"metrics":"object", "flags":"array", "method":"string", "caveat":"string"}),
    "monitoring": ("Analyses::monitoring readings branch OR Executor::monitoring schedule branch", {"observed_at":"string", "alerts":"array", "not_measured_rules":"array", "metrics":"object", "method":"string", "schedule":"object"}),
    "history": ("Analyses::history with project-owned report context", {"records":"array", "metrics":"object", "method":"string"}),
    "reports": ("Analyses::reports with authorized stored report context", {"report":"object", "metrics":"object", "method":"string"}),
    "seo_copilot": ("Analyses::seo_copilot deterministic local intents OR NEEDS_CONNECTION response", {"intent":"string", "report_id":"integer", "answers":"array", "metrics":"object", "method":"string", "status":"string", "reason":"string"}),
}

def html_detail(service):
    fields = {"diagnostics":"object", "limits":"array"}
    if service == "search_intent": fields.update({"query_alignment":"object", "search_intent_scope":"string"})
    if service == "fix_verification": fields["comparison"]="object"
    if service == "broken_links": fields.update({"broken_links":"array", "unmeasured_links":"integer"})
    return fields

for row in contracts:
    sid = row["service_id"]
    for ref_field in ("runtime_input_schema_ref", "runtime_output_schema_ref"):
        ref = row.get(ref_field)
        if isinstance(ref, str):
            row[ref_field] = ref.replace("service_io_contracts_v505.json", "service_io_contracts_v507.json")
            row[ref_field] = row[ref_field].replace("service_io_contracts_v506.json", "service_io_contracts_v507.json")
    row["contract_version"] = "service-io-v507-static"
    row["actual_user_result_example"] = {"state":"NOT_AVAILABLE_WITHOUT_ACCEPTED_EXECUTION", "status":"NOT_RUN", "reason":"The shape is code-derived; no result data is invented."}
    row["timeout_contract"] = {"state":"NO_SERVICE_TIMEOUT_DEFINED", "status":"NOT_RUN", "note":"Runtime request timeout is controlled by deployment; no per-service PHP execution timeout is declared."}
    row["service_contract_status"] = "STATIC_CODE_DERIVED_TOP_LEVEL_KEYS_NESTED_REVIEW_INCOMPLETE"
    fields = html_detail(sid) if sid in HTML else DETAILS.get(sid, ("UNMAPPED", {}))[1]
    path = "src/ServiceWorkbench/Executor.php::HTML dispatch -> src/Services/LocalPageBundle.php -> src/Audit/DiagnosticReport.php"
    if sid in DETAILS: path, fields = DETAILS[sid]
    schema = {"type":"object", "properties":{k:{"type":v} for k,v in fields.items()}, "required":list(fields), "additionalProperties":True,
              "schema_state":"CODE_DERIVED_TOP_LEVEL_DETAIL_KEYS; NESTED_MEMBER_RULES_REQUIRE_DEEP_REVIEW_AND_ACCEPTANCE"}
    if sid == "ga4":
        inp = row.get("workspace_data_schema", {})
        row_schema = inp.get("properties", {}).get("rows", {}).get("items", {})
        if "properties" in row_schema:
            row_schema["properties"]["converted_sessions"] = {"type":["integer","null"],"minimum":0,"description":"Optional; null means GA4 converted sessions were not provided."}
            if "revenue_cents" in row_schema["properties"]:
                row_schema["properties"]["revenue_cents"]["description"] = "Legacy field name; integer minor currency units, scaled according to the ISO currency fraction digits."
            row_schema["required"] = [k for k in row_schema.get("required", []) if k != "converted_sessions"]
        row["workspace_data_schema"] = inp
        row["native_json_import"] = "config/import_contracts_v507.json#/google_ga4"
    elif sid in {"gsc", "gsc_queries", "cannibalization"}:
        row["native_json_import"] = "config/import_contracts_v507.json#/google_gsc"
    if sid == "search_intent":
        schema["branch_shapes"] = [
            {"branch":"supplied HTML exact token overlap", "required":["diagnostics","query_alignment","search_intent_scope","limits"]},
            {"branch":"imported AI observations", "required":["observed_at","provider","facts","suggestions","metrics","method"]},
        ]
    if sid == "monitoring":
        schema["branch_shapes"] = [
            {"branch":"readings", "required":["observed_at","alerts","not_measured_rules","metrics","method"]},
            {"branch":"schedule", "required":["schedule"]},
        ]
    row["producer_path_static"] = path
    row["service_specific_detail_output_schema"] = schema
    row["empty_result_contract"] = {
        "state":"CODE_DERIVED_CANDIDATE", "input":{},
        "status":"NEEDS_CONNECTION" if sid in {"gsc","gsc_queries","ga4","rank_tracking","pagespeed","backlinks","ai_mentions","ai_page_analysis","search_intent"} else "NEEDS_DATA",
        "analysis_performed":False,"status_acceptance":"NOT_RUN",
    }

(ROOT / "config/service_io_contracts_v507.json").write_text(json.dumps(contracts, ensure_ascii=False, indent=2)+"\n", encoding="utf-8")

imports = {
  "version":"provider-and-import-normalizers-v507-static",
  "all_external_calls":"DISABLED; file parsing only",
  "provenance":{"origin":"USER_IMPORTED","independently_verified":False,"fixture_source":"DEMO; do not relabel fixture metrics as customer observations"},
  "limits":{"file_bytes":1048576,"max_rows":1000,"max_citations":50},
  "google_gsc":{
    "wrapper":{"provider":"google_gsc","period":{"start":"YYYY-MM-DD","end":"YYYY-MM-DD"},"request_context":{"dimensions":["date","query","page","device?","country?"]},"response":{"rows":[{"keys":["date","query","page"],"clicks":0,"impressions":0,"position":None}]}},
    "required_dimensions":["date","query","page"],"optional_dimensions":["device","country"],"mapping":{"date":"keys[dimensionIndex]","query":"keys[dimensionIndex]","url":"keys[dimensionIndex]","clicks":"rows[].clicks","impressions":"rows[].impressions","position":"rows[].position; required when impressions>0"},
    "constraints":["date within supplied period","clicks <= impressions","position is null when impressions are zero; otherwise it must be finite from 1 through 1000","only date/query/page/device/country dimensions are accepted","duplicate or unknown dimensions are rejected","CTR is recomputed from clicks/impressions"],
    "fixture_note":"provider fixtures without date/query/page request context are not accepted as measured rows"
  },
  "google_ga4":{
    "wrapper":{"provider":"google_ga4","period":{"start":"YYYY-MM-DD","end":"YYYY-MM-DD"},"response":{"dimensionHeaders":[{"name":"date"},{"name":"pageLocation"},{"name":"sessionDefaultChannelGroup"}],"metricHeaders":[{"name":"sessions"},{"name":"conversions"},{"name":"totalRevenue"}],"rows":[{"dimensionValues":[{"value":"YYYYMMDD"},{"value":"https://example.invalid/"},{"value":"Organic Search"}],"metricValues":[{"value":"0"},{"value":"0"},{"value":"0.00"}]}],"metadata":{"currencyCode":"USD"}}},
    "required_dimensions":["date","pageLocation","sessionDefaultChannelGroup"],"required_metrics":["sessions","totalRevenue","conversions or keyEvents"],"optional_metrics":["sessionsWithKeyEvents"],
    "mapping":{"date":"dimensionValues.date (YYYYMMDD or YYYY-MM-DD)","url":"dimensionValues.pageLocation","channel":"dimensionValues.sessionDefaultChannelGroup","sessions":"metricValues.sessions integer","conversions":"conversions or keyEvents integer count","revenue_cents":"legacy field name; totalRevenue is converted to integer ISO currency minor units using Intl currency fraction digits","converted_sessions":"sessionsWithKeyEvents if present; otherwise null"},
    "constraints":["period is supplied by user wrapper because it is not implied by response rows","currencyCode required; mixed currencies rejected","currency exponent is taken from Intl.NumberFormat; non-zero precision beyond that exponent is rejected","only date/pageLocation/sessionDefaultChannelGroup dimensions and sessions/totalRevenue/conversions/keyEvents/sessionsWithKeyEvents metrics are accepted","duplicate or unknown headers are rejected instead of silently dropping their granularity","conversion events are not converted-session counts","if sessionsWithKeyEvents is absent, converted_sessions and conversion_rate stay null","row date must be within supplied period"]
  },
  "remaining_unmapped": ["full SERP result/features/snippet payloads", "provider-native GSC rows without requested dimensions context", "GA4 reports that omit pageLocation or totalRevenue", "imported link graph and report-comparison envelopes"],
  "status":"STATIC_NORMALIZER_CONTRACT_NOT_ACCEPTED"
}
(ROOT / "config/import_contracts_v507.json").write_text(json.dumps(imports, ensure_ascii=False, indent=2)+"\n", encoding="utf-8")

with (ROOT / "verification/v506/SERVICE_35_CONTRACT_RECONCILIATION_v506_NOT_RUN.csv").open(encoding="utf-8-sig", newline="") as h:
    prior = list(csv.DictReader(h))
fields = list(prior[0]) + ["producer_path_static", "detail_fields_code_derived", "nested_output_state", "actual_example_state"]
with (OUT / "SERVICE_35_OUTPUT_RECONCILIATION_v507_NOT_RUN.csv").open("w", encoding="utf-8-sig", newline="") as h:
    w=csv.DictWriter(h,fieldnames=fields);w.writeheader()
    for row, contract in zip(prior, contracts):
        row.update({"producer_path_static":contract.get("producer_path_static","UNMAPPED"),
                    "detail_fields_code_derived":" | ".join(contract.get("service_specific_detail_output_schema",{}).get("properties",{})),
                    "nested_output_state":"TOP_LEVEL_KEYS_CODE_DERIVED; NESTED_NOT_ACCEPTED",
                    "actual_example_state":"NO_EXECUTED_EXAMPLE; NOT_RUN"})
        w.writerow(row)

imp_cases = [
 ("GSC_NATIVE_WRAPPER_POSITIVE","Map date/query/page dimensions and preserve requested period","normalized GSC payload, USER_IMPORTED provenance","NOT_RUN"),
 ("GSC_MISSING_DIMENSIONS","Reject response without explicit requested dimension order","localized provider-context error","NOT_RUN"),
 ("GSC_POSITION_MISSING","Reject positive impressions without a position value","row and error evidence","NOT_RUN"),
 ("GSC_ZERO_IMPRESSIONS","Keep position null when impressions are zero","normalized row and provenance","NOT_RUN"),
 ("GSC_UNKNOWN_DIMENSION","Reject an unmodeled dimension rather than silently collapsing rows","localized provider-context error","NOT_RUN"),
 ("GSC_DUPLICATE_DIMENSION","Reject duplicate dimension names","localized provider-context error","NOT_RUN"),
 ("GSC_OUTSIDE_PERIOD","Reject row outside declared wrapper period","localized provider-context error","NOT_RUN"),
 ("GA4_NATIVE_WRAPPER_POSITIVE","Map date/pageLocation/channel/session/events/revenue and currency","normalized GA4 payload and units","NOT_RUN"),
 ("GA4_CONVERTED_SESSIONS_ABSENT","Keep converted_sessions and conversion_rate NOT_MEASURED/null","metric provenance","NOT_RUN"),
 ("GA4_REVENUE_PRECISION","Reject totalRevenue with unsupported precision rather than silently round","safe localized error","NOT_RUN"),
 ("GA4_ZERO_DECIMAL_CURRENCY","Normalize zero-decimal currency to integer minor units without multiplying by 100","currency-aware amount and provenance","NOT_RUN"),
 ("GA4_THREE_DECIMAL_CURRENCY","Normalize three-decimal currency to integer minor units without rounding","currency-aware amount and provenance","NOT_RUN"),
 ("GA4_CURRENCY_PRECISION_NONZERO_EXCESS","Reject non-zero fractional digits beyond currency precision","localized provider-context error","NOT_RUN"),
 ("GA4_CURRENCY_MISSING","Reject missing currencyCode","safe localized error","NOT_RUN"),
 ("GA4_CURRENCY_ROOT_FALLBACK","Reject wrapper with root-level currency but missing response.metadata.currencyCode","localized provider-context error","NOT_RUN"),
 ("GA4_DIMENSION_MISSING","Reject rows without required pageLocation/channel/date","safe localized error","NOT_RUN"),
 ("GA4_UNKNOWN_DIMENSION_OR_METRIC","Reject unmodeled headers rather than silently losing granularity","localized provider-context error","NOT_RUN"),
 ("GA4_DUPLICATE_HEADER","Reject duplicate dimension or metric header names","localized provider-context error","NOT_RUN"),
 ("GA4_OUTSIDE_PERIOD","Reject rows outside declared period","safe localized error","NOT_RUN"),
 ("PROVIDER_FIXTURE_DEMO","Keep fixture status separate from user-imported evidence","persisted origin/status metadata","NOT_RUN"),
 ("SERVICE_GA4_CSV_OPTIONAL_CONVERTED_SESSIONS","Allow omission without inventing zero conversion sessions","saved report fields and metric provenance","NOT_RUN"),
 ("SOURCE_JSON_SIZE","Enforce file and row bounds before mapping","oversized payload and safe error","NOT_RUN"),
 ("SERP_FULL_RESULTS_BLOCKED","Do not label rank-only URL rows as complete SERP analysis","UI and result limitations","NOT_RUN"),
]
with (OUT / "PROVIDER_JSON_IMPORT_ACCEPTANCE_v507_NOT_RUN.csv").open("w",encoding="utf-8-sig",newline="") as h:
    w=csv.writer(h);w.writerow(["case_id","expected_behavior","evidence_required","status"]);w.writerows(imp_cases)

html_rows = [
 ("LocalPageAnalyzer", "src/Services/LocalPageAnalyzer.php", "DOMDocument + DOMXPath; removes script/style/noscript/template/svg and hidden/aria-hidden/inline-hidden nodes for body text; title/meta/H1/JSON-LD", "local-html-signals-v2", "USER_SUPPLIED_HTML", "Different selected-service focus sets; inline-hidden heuristic only"),
 ("LocalPageBundle", "src/Services/LocalPageBundle.php", "Calls LocalPageAnalyzer page_seo; optionally DiagnosticReport for diagnostic_version; adapts recommendations and provenance", "inherits analyzer and DiagnosticReport versions", "USER_SUPPLIED_HTML", "Two analyzers feed one bundle; diagnostic checks can differ from analyzer findings"),
 ("PageReportPipeline", "src/Seo/PageReportPipeline.php", "PageAnalyzer + HtmlSignals + FactorEvidence + HTTP capture binder; returns canonical_factor_report", "page-report-v157 plus component versions", "FETCHED_HTML / HTTP_CAPTURE", "Separate extraction paths; public page_check invokes safe fetch and job flow"),
 ("PageFeatures/PageSet", "src/PageSet/PageFeatures.php; src/PageSet/PageSetReport.php", "Main-text and link extraction over explicitly supplied 2-20 page sample", "page-set-v276", "USER_SUPPLIED_PAGE_SET", "Sample only; not shared DOM pipeline and not full crawl"),
]
with (OUT / "HTML_PIPELINE_RECONCILIATION_v507.csv").open("w",encoding="utf-8-sig",newline="") as h:
    w=csv.writer(h);w.writerow(["pipeline","source_paths","static_extraction_contract","version","source","drift_or_limit","unified_status"])
    for r in html_rows:w.writerow([*r,"NOT_UNIFIED_NOT_RUN"])

score_rows = [
 ("PageScore", "src/Seo/PageScore.php", "8 bounded HTML criteria with weights; never a 349-factor or outcome score", "PageReportPipeline; seo-preview.php/js", "HTML-only readiness subset", "Factor-level weights not inferred; consumer UI exposes scope note", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("CanonicalFactorCatalog", "src/Seo/CanonicalFactorCatalog.php", "No aggregate numeric score; OBSERVED/NEEDS_REVIEW/NOT_MEASURED counts", "PageReportPipeline/seo-preview.js", "factor registry counts", "Per-factor statuses are observations and certified is always false", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("CTR/Ranking opportunities", "src/Services/LocalDataProcessors.php", "thresholded heuristic with priority_score; Wilson descriptive interval only for CTR", "Executor recommendations/metrics", "USER_SUPPLIED_GSC_METRICS", "Not a score of page quality or forecast", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("Growth trend", "src/Services/LocalDataProcessors.php", "first/last absolute and percent change", "Service workbench history/detail", "USER_SUPPLIED_HISTORY", "No causal attribution; no uplift score", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("Keyword clusters", "src/ServiceWorkbench/Analytics.php::keywords", "connected components over lexical Jaccard >= 0.5", "keyword_research detail", "USER_IMPORTED_KEYWORDS", "Lexical cluster, not semantic intent classification", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("Recommendation priority", "src/Recommendations/RecommendationEngine.php; src/ServiceWorkbench/RecommendationPolicy.php", "deterministic priority ordering/normalization", "Workbench, local actions, PDF", "producer-specific evidence", "Priorities are not user outcome scores; bridge compatibility open", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("Conversion interval", "src/Services/LocalAdditionalProcessors.php", "Wilson interval only for explicit converted_sessions; event conversions have no binomial interval", "conversion_opportunities report", "GSC/GA4 supplied data", "Period/source comparability and attribution remain separate", "STATIC_REVIEW_NOT_ACCEPTED"),
]
with (OUT / "SCORE_CONSUMER_RECONCILIATION_v507.csv").open("w",encoding="utf-8-sig",newline="") as h:
    w=csv.writer(h);w.writerow(["method","producer_path","formula_or_behavior","consumer_paths","input_scope","limitation","status"]);w.writerows(score_rows)

rec_rows = [
 ("DiagnosticReport", "src/Audit/DiagnosticReport.php", "factor/rule-bound stable recommendation_id", "local_page_reports; PageSet; PDF candidate", "canonical standard shape plus v505 metadata", "HTML/workbench/common views and legacy bridge read parity", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("RecommendationEngine", "src/Recommendations/RecommendationEngine.php", "caller/generated id with evidence list", "Recommendation repositories/action views", "normalized business_impact and lifecycle", "Storage/read/recheck state transitions and UI consumers", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("RecommendationPolicy", "src/ServiceWorkbench/RecommendationPolicy.php", "signals -> localized service recommendations", "service_runs; workbench view/PDF", "common aliases and unknown cost/dependency", "All producer-specific nested evidence and legacy versions", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("FactorRecommendationRules", "src/Seo/FactorRecommendationRules.php", "factor code -> narrow rule or generic catalog fallback", "canonical factor report/seo-preview", "HTML/HTTP/Markup/page-set evidence", "Many factors still use generic fallback; not 349 authored rules", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("LocalActionProgress", "src/Recommendations/LocalActionProgress.php", "fingerprint-derived action task id", "action progress store/view", "source finding and status overlay", "Not the same persisted recommendation schema", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("Growth/ActionPlan", "src/Growth/OpportunityEngine.php; src/Growth/ActionPlan.php", "stable action-plan task hash", "growth actions store/view", "GSC facts and suggestion statuses", "Period/provenance and common recommendation object differ", "STATIC_REVIEW_NOT_ACCEPTED"),
 ("PageSet recommendations", "src/PageSet/PageSetReport.php -> DiagnosticReport", "diagnostic stable IDs; sample observations", "page_set_reports; PageSetView/PDF", "USER_SUPPLIED_PAGE_SET", "Same-sample change is not independent verification", "STATIC_REVIEW_NOT_ACCEPTED"),
]
with (OUT / "RECOMMENDATION_CONSUMER_RECONCILIATION_v507.csv").open("w",encoding="utf-8-sig",newline="") as h:
    w=csv.writer(h);w.writerow(["producer","producer_path","id_or_lifecycle","persistence_candidate","consumer_contract","remaining_gap","status"]);w.writerows(rec_rows)

platform_rows = [
 ("Cost model", "config/cost_assumptions_v505.json; config/pricing.json; src/ServiceWorkbench/Executor.php", "DEMO/NOT_BILLABLE in current workbench; cost not measured", "No API dispatch or real charge", "Customer estimates cannot represent actual provider cost yet", "STATIC_NOT_ACCEPTED"),
 ("Fail-closed providers", "config/provider_fail_closed_v505.json; src/Platform/Provider*; src/AI/", "Existing controls vary by provider route", "No live calls", "Every disabled/error state still needs route/UI consumer tracing", "STATIC_NOT_ACCEPTED"),
 ("Table ACL", "config/table_api_acl_v505.json; public/api/tables.php", "projects-only allowlist; tenant/user membership code candidate", "No database request", "Authenticated tenant isolation and other datasets not accepted", "STATIC_NOT_ACCEPTED"),
 ("Imports and provenance", "public/assets/js/service-workbench.js; src/ServiceWorkbench/Executor.php", "USER_IMPORTED marker is client-provided and not an independent source assertion", "service_runs source persisted", "DEMO fixture provenance must be separated by trusted fixture path", "STATIC_NOT_ACCEPTED"),
 ("Localization/accessibility", "src/ServiceWorkbench/Text.php; public/assets/js/service-workbench.js", "CSV period/provider-context messages added EN/RU/UA", "Static labels only", "Browser focus/live status/mobile and admin parity unverified", "STATIC_NOT_ACCEPTED"),
 ("Setup/recovery", "docs/LOCAL_MYSQL8_PHPMyAdmin_SETUP_v505_RU.md", "Install/recovery instructions", "No local XAMPP/MySQL run", "Backup/restore/migration order remain unconfirmed on user's MySQL/phpMyAdmin", "STATIC_NOT_ACCEPTED"),
]
with (OUT / "PLATFORM_RECONCILIATION_v507.csv").open("w",encoding="utf-8-sig",newline="") as h:
    w=csv.writer(h);w.writerow(["area","source_paths","static_state","runtime_state","limitation","status"]);w.writerows(platform_rows)

print(f"wrote {len(contracts)} service contracts, {len(imp_cases)} import cases, {len(html_rows)} HTML pipelines, {len(score_rows)} score consumers")
