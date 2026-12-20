#!/usr/bin/env python3
"""Build static source-traceability artifacts. This is an inventory generator, not a test."""
from __future__ import annotations

import csv
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "verification" / "v503"
OUT.mkdir(parents=True, exist_ok=True)

def load_json(path: str):
    return json.loads((ROOT / path).read_text(encoding="utf-8"))

def write_csv(path: Path, rows: list[dict], fields: list[str]) -> None:
    with path.open("w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=fields, extrasaction="ignore")
        writer.writeheader()
        writer.writerows(rows)

factors = load_json("config/factors.json")
old_factor = {r["factor_id"]: r for r in csv.DictReader((ROOT / "verification/v492/FACTOR_349_STATUS_MATRIX_v492.csv").open(encoding="utf-8-sig", newline=""))}
touchpoints = {
    "A": "src/Seo/HtmlSignals.php; src/Seo/HttpFactorEvidence.php; src/Seo/FactorEvidence.php; src/Seo/FactorReportAssembler.php",
    "B": "src/Seo/ContentEvidence.php; src/Seo/TrustedVisibleText.php; src/Seo/FactorEvidence.php; src/ServiceWorkbench/Executor.php",
    "C": "src/ServiceWorkbench/Analyses.php::pagespeed; src/ServiceWorkbench/Analytics.php",
    "D": "src/Seo/TrustProvenanceEvidence.php; src/Seo/MarkupFactorEvidence.php",
    "E": "src/Seo/SiteInternalLinkGraph.php; src/Seo/ProjectGraphFactorIntegration.php; src/Seo/InternalLinkEvidence.php",
    "F": "src/ServiceWorkbench/Analyses.php::backlinks; src/Services/OfflineServiceGateway.php",
    "G": "src/Seo/AnswerStructureEvidence.php; src/Seo/EntityEvidence.php; src/ServiceWorkbench/Analyses.php::ai_mentions",
    "H": "src/Services/LocalAdditionalProcessors.php::conversion_opportunities; src/ServiceWorkbench/Analytics.php::ga4",
    "I": "src/Seo/HtmlSignals.php; src/ServiceWorkbench/Analyses.php::mobile",
    "J": "src/ServiceWorkbench/Executor.php::search_intent; src/Services/LocalPageAnalyzer.php; src/ServiceWorkbench/Analytics.php::keywords",
    "K": "src/ServiceWorkbench/Analytics.php::gsc; src/Services/LocalDataProcessors.php::ctr_opportunities",
    "L": "src/Seo/StructuredDataDiagnostics.php; src/Audit/SchemaAudit.php; src/Seo/MarkupFactorEvidence.php",
    "M": "src/Seo/MarkupFactorEvidence.php; src/Seo/HtmlSignals.php",
    "N": "src/Seo/InternationalSeoEvidence.php; src/Seo/MarkupFactorEvidence.php",
    "O": "src/ServiceWorkbench/Analytics.php::gsc/ga4/attribution; src/ServiceWorkbench/Analytics.php (live access gated)",
    "P": "src/Services/LocalDataProcessors.php; src/Growth/OpportunityEngine.php; src/Growth/ImpactReview.php",
}
factor_rows = []
factor_case_rows = []
for f in factors:
    fid = f["ID"]
    prior = old_factor.get(fid, {})
    prefix = fid[0]
    factor_rows.append({
        "factor_id": fid, "category": f["Category"], "factor": f["Factor"],
        "spec_source": "docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt; config/factors.json",
        "associated_services": prior.get("associated_services_legacy", "NOT_RECONCILED"),
        "prior_code_references_unverified": prior.get("explicit_php_identifier_references", ""),
        "static_code_touchpoints_candidates": touchpoints.get(prefix, "NOT_MAPPED"),
        "source_and_algorithm_review": "NOT_RECONCILED_STATIC_REVIEW",
        "persistence_acl_billing_ui_recheck": "NOT_VERIFIED",
        "current_acceptance": "BLOCKED_NOT_RUN",
        "historical_v492_acceptance": prior.get("current_acceptance_status", "BLOCKED"),
        "known_gap_note_unverified": prior.get("known_gaps_legacy", ""),
        "verification_evidence_id": "NOT_CREATED",
        "source_scope_static": f"Requirement text: {f['Factor']}; category: {f['Category']}; exact source needed depends on factor; category path is a candidate only.",
        "algorithm_contract_static": "NOT_RECONCILED_PER_FACTOR",
        "client_ui_candidate": "public/analysis_workspace.php; src/ServiceWorkbench/View.php; public/assets/js/service-workbench.js; PDF path applicability NOT_RECONCILED",
        "persistence_read_candidate": "src/ServiceWorkbench/Store.php; exact table/schema and report_kind applicability NOT_RECONCILED",
        "recheck_candidate": "src/ServiceWorkbench/Executor.php; exact factor-level comparison applicability NOT_RECONCILED",
        "acl_scope_candidate": "Project-scoped report path candidate; exact tenant/user/project membership enforcement NOT_RECONCILED",
        "cost_status": "NOT_PRICED_OR_COSTED; paid dispatch disabled",
        "next_step": "Trace this exact factor against required source, algorithm, evidence, recommendation, persistence, ACL/cost, client display and recheck; then run acceptance in target environment.",
    })
    for stage in ["source_scope", "algorithm", "evidence", "recommendation", "persistence_read", "client_display", "recheck", "acl_cost"]:
        factor_case_rows.append({
            "case_id": f"FAC-{fid}-{stage.upper()}", "factor_id": fid,
            "stage": stage, "status": "NOT_RUN", "evidence_id": "NOT_CREATED",
            "expected_scope": "Exact factor ID, its required source and limitations; no inferred PASS from a category path.",
            "pass_claim_allowed": "NO",
        })
write_csv(OUT / "FACTOR_349_TRACEABILITY_v503.csv", factor_rows, list(factor_rows[0]))
write_csv(OUT / "FACTOR_ACCEPTANCE_CASES_v503_NOT_RUN.csv", factor_case_rows, list(factor_case_rows[0]))

catalog = load_json("config/services.json")
contracts = {x["id"]: x for x in load_json("config/service_execution_contracts_v42.json")}
old_services = {r["service_id"]: r for r in csv.DictReader((ROOT / "verification/v492/SERVICE_35_DEVELOPMENT_MATRIX_v492.csv").open(encoding="utf-8-sig", newline=""))}
html_services = {"page_seo", "technical_seo", "metadata", "content", "search_intent", "mobile", "schema", "images", "internal_links", "broken_links", "indexability", "robots_sitemap", "fix_verification"}
GSC_ROW = {"type": "object", "required": ["date", "query", "url", "clicks", "impressions"], "properties": {"date": {"type": "string", "format": "date"}, "query": {"type": "string", "maxLength": 500}, "url": {"type": "string", "format": "uri", "maxLength": 2048}, "clicks": {"type": "integer", "minimum": 0}, "impressions": {"type": "integer", "minimum": 0}, "position": {"type": ["number", "null"], "minimum": 1, "maximum": 1000}, "device": {"type": "string", "maxLength": 20, "default": "all"}, "country": {"type": "string", "maxLength": 20, "default": "all"}}}
GA4_ROW = {"type": "object", "required": ["date", "url", "channel", "sessions", "converted_sessions", "conversions", "revenue_cents"], "properties": {"date": {"type": "string", "format": "date"}, "url": {"type": "string", "format": "uri", "maxLength": 2048}, "channel": {"type": "string", "maxLength": 80}, "sessions": {"type": "integer", "minimum": 0}, "converted_sessions": {"type": "integer", "minimum": 0}, "conversions": {"type": "integer", "minimum": 0}, "revenue_cents": {"type": "integer", "minimum": 0}, "currency": {"type": "string", "pattern": "^[A-Z]{3}$"}}}
KEYWORD_PAGE = {"type": "object", "required": ["url", "keywords"], "properties": {"url": {"type": "string", "format": "uri", "maxLength": 2048}, "keywords": {"type": "array", "maxItems": 500, "items": {"type": "string", "maxLength": 500}}}}
HISTORY_POINT = {"type": "object", "required": ["date", "value"], "properties": {"date": {"type": "string", "format": "date"}, "value": {"type": "number", "minimum": 0}}}
AI_FACT = {"type": "object", "required": ["id", "observation"], "properties": {"id": {"type": "string", "maxLength": 64}, "observation": {"type": "string", "maxLength": 2000}}}
AI_SUGGESTION = {"type": "object", "required": ["problem", "suggested_content", "fact_ids"], "properties": {"problem": {"type": "string", "maxLength": 2000}, "suggested_content": {"type": "string", "maxLength": 8000}, "fact_ids": {"type": "array", "minItems": 1, "maxItems": 20, "items": {"type": "string", "maxLength": 64}}}}
field_profiles = {
    "page_seo": {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}}, "required": ["html"], "url_source": "data.url or selected project URL context"},
    "technical_seo": {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}}, "required": ["html"], "url_source": "data.url or selected project URL context"},
    "geo_readiness": {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}}, "required": ["html"], "url_source": "data.url or selected project URL context", "note": "Only selected HTML signals (headings, structure, indexability); no GEO authority, citation or generative-search coverage measurement."},
    "metadata": {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}}, "required": ["html"], "url_source": "data.url or selected project URL context"},
    "content": {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}}, "required": ["html"], "url_source": "data.url or selected project URL context"},
    "keyword_recommendations": {"properties": {"url": {"type": "string", "format": "uri", "maxLength": 2048}, "topic": {"type": "string", "maxLength": 300}}, "required": ["url", "topic"]},
    "gsc_queries": {"properties": {"start": {"type": "string", "format": "date"}, "end": {"type": "string", "format": "date"}, "rows": {"type": "array", "maxItems": 1000, "items": GSC_ROW}}, "required": ["start", "end", "rows"], "note": "Imported analytics rows; no OAuth performed by this local processor. Duplicate date/query/url/device/country rows are rejected."},
    "rank_tracking": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "keyword": {"type": "string", "maxLength": 500}, "location": {"type": "string", "maxLength": 100}, "rows": {"type": "array", "maxItems": 1000, "items": {"type": "object", "required": ["url", "position"], "properties": {"url": {"type": "string", "format": "uri", "maxLength": 2048}, "position": {"type": "integer", "minimum": 1, "maximum": 1000}}}}}, "required": ["observed_at", "keyword", "location", "rows"], "note": "Imported positions only; duplicate position/url pairs rejected; empty list does not establish universal absence."},
    "competitor_analysis": {"properties": {"start": {"type": "string", "format": "date"}, "end": {"type": "string", "format": "date"}, "pages": {"type": "array", "minItems": 2, "maxItems": 25, "items": KEYWORD_PAGE}}, "required": ["start", "end", "pages"], "note": "Must contain the project's own URL and at least one competitor URL; only supplied pages/keywords are compared."},
    "content_gaps": {"properties": {"start": {"type": "string", "format": "date"}, "end": {"type": "string", "format": "date"}, "pages": {"type": "array", "minItems": 2, "maxItems": 25, "items": KEYWORD_PAGE}}, "required": ["start", "end", "pages"], "note": "A gap is absence from supplied keyword lists, not proof of site-wide content or ranking gap."},
    "search_intent": {"oneOf": [{"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}, "query": {"type": "string", "maxLength": 500}}, "required": ["html", "query"], "url_source": "data.url or selected project URL context"}, {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "provider": {"type": "string", "maxLength": 80}, "model": {"type": "string", "maxLength": 100}, "facts": {"type": "array", "maxItems": 100}, "suggestions": {"type": "array", "maxItems": 100}}}], "note": "HTML path is exact-token overlap only; imported model envelope is not independently verified."},
    "ai_page_analysis": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "provider": {"type": "string", "maxLength": 80}, "model": {"type": "string", "maxLength": 100}, "facts": {"type": "array", "maxItems": 100, "items": AI_FACT}, "suggestions": {"type": "array", "maxItems": 100, "items": AI_SUGGESTION}}, "required": ["observed_at", "provider", "model", "suggestions"], "note": "Imported model output only; no model call. Every suggestion must reference supplied fact IDs; content is never applied automatically."},
    "ai_mentions": {"properties": {"entity": {"type": "string", "maxLength": 200}, "responses": {"type": "array", "maxItems": 100, "items": {"type": "object", "required": ["provider", "model", "observed_at", "prompt", "answer"], "properties": {"provider": {"type": "string", "maxLength": 80}, "model": {"type": "string", "maxLength": 100}, "observed_at": {"type": "string", "format": "date-time-utc"}, "prompt": {"type": "string", "maxLength": 2000}, "answer": {"type": "string", "maxLength": 20000}, "citations": {"type": "array", "maxItems": 50, "items": {"type": "string", "format": "uri", "maxLength": 2048}}}}}}, "required": ["entity", "responses"], "note": "Literal entity phrase matching in provided responses only; citations are not fetched or verified."},
    "pagespeed": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "kind": {"enum": ["field_samples", "lab"]}, "lcp_ms": {"type": "array", "maxItems": 1000}, "inp_ms": {"type": "array", "maxItems": 1000}, "cls": {"type": "array", "maxItems": 1000}, "lighthouse_performance": {"type": "number", "minimum": 0, "maximum": 1}}, "required": ["observed_at", "kind"], "note": "Imported measurements only; field sample representativeness is not independently verified."},
    "mobile": {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}, "observed_at": {"type": "string", "format": "date-time-utc"}, "viewport_width": {"type": "number", "minimum": 1, "maximum": 10000}, "content_width": {"type": "number", "minimum": 0, "maximum": 100000}}, "required": [], "note": "Supply HTML for local markup observations or a timestamp and measured rendered widths; server does not execute a browser."},
    "broken_links": {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}, "link_responses": {"type": "array", "maxItems": 200, "items": {"type": "object", "required": ["url", "status", "observed_at"], "properties": {"url": {"type": "string", "format": "uri"}, "status": {"type": "integer", "minimum": 100, "maximum": 599}, "observed_at": {"type": "string", "format": "date-time-utc"}}}}}, "required": ["html"], "url_source": "data.url or selected project URL context", "note": "Provided link responses only; each response must refer to a link in this HTML. No HTTP requests are made."},
    "internal_links": {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}}, "required": ["html"], "url_source": "data.url or selected project URL context", "note": "Selected-page anchors only; site graph requires a separate user-supplied page set."},
    "backlinks": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "target_url": {"type": "string", "format": "uri", "maxLength": 2048}, "rows": {"type": "array", "maxItems": 1000, "items": {"type": "object", "required": ["source_url", "target_url"]}}}, "required": ["observed_at", "target_url", "rows"]},
    "gsc": {"properties": {"start": {"type": "string", "format": "date"}, "end": {"type": "string", "format": "date"}, "rows": {"type": "array", "maxItems": 1000, "items": {"type": "object", "required": ["date", "query", "url", "clicks", "impressions"], "properties": {"date": {"type": "string", "format": "date"}, "query": {"type": "string", "maxLength": 500}, "url": {"type": "string", "format": "uri"}, "clicks": {"type": "integer", "minimum": 0}, "impressions": {"type": "integer", "minimum": 0}, "position": {"type": ["number", "null"], "minimum": 1, "maximum": 1000}, "device": {"type": "string"}, "country": {"type": "string"}}}}}, "required": ["start", "end", "rows"], "note": "Imported data; Google connection is disabled. Duplicate date/query/url/device/country rows rejected."},
    "ga4": {"properties": {"start": {"type": "string", "format": "date"}, "end": {"type": "string", "format": "date"}, "currency": {"type": "string", "pattern": "^[A-Z]{3}$"}, "rows": {"type": "array", "maxItems": 1000, "items": {"type": "object", "required": ["date", "url", "channel", "sessions", "converted_sessions", "conversions", "revenue_cents"], "properties": {"date": {"type": "string", "format": "date"}, "url": {"type": "string", "format": "uri"}, "channel": {"type": "string", "maxLength": 80}, "sessions": {"type": "integer", "minimum": 0}, "converted_sessions": {"type": "integer", "minimum": 0}, "conversions": {"type": "integer", "minimum": 0}, "revenue_cents": {"type": "integer", "minimum": 0}, "currency": {"type": "string", "pattern": "^[A-Z]{3}$"}}}}}, "required": ["start", "end", "currency", "rows"], "note": "Imported data; one currency and unique date/url/channel rows required; Google connection is disabled."},
    "ctr_opportunities": {"properties": {"gsc_metrics": {"type": "array", "maxItems": 1000, "items": {"type": "object", "required": ["query", "clicks", "impressions", "position"]}}}, "required": ["gsc_metrics"]},
    "ranking_opportunities": {"properties": {"gsc_metrics": {"type": "array", "maxItems": 1000, "items": {"type": "object", "required": ["query", "clicks", "impressions", "position"]}}}, "required": ["gsc_metrics"]},
    "conversion_opportunities": {"properties": {"gsc": {"type": "object", "required": ["clicks", "impressions"]}, "ga4": {"type": "object", "required": ["sessions", "conversions"], "properties": {"converted_sessions": {"type": ["integer", "null"]}}}}, "required": ["gsc", "ga4"]},
    "decline_detection": {"properties": {"history": {"type": "array", "minItems": 2, "maxItems": 365, "items": {"type": "object", "required": ["date", "value"]}}}, "required": ["history"]},
    "growth_opportunities": {"properties": {"history": {"type": "array", "minItems": 2, "maxItems": 365}, "keywords": {"type": "array", "maxItems": 500, "items": {"type": "string", "maxLength": 500}}}, "required": ["history", "keywords"]},
    "action_plan": {"properties": {"findings": {"type": "array", "minItems": 1, "maxItems": 500, "items": {"type": "object", "required": ["code", "severity"]}}}, "required": ["findings"]},
    "fix_verification": {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}, "report_id": {"type": "integer", "minimum": 1}}, "required": ["html", "report_id"], "url_source": "data.url or selected project URL context"},
    "post_fix_impact": {"properties": {"baseline": {"type": "object", "required": ["gsc", "ga4"]}, "gsc": {"type": "object"}, "ga4": {"type": "object"}}, "required": ["baseline", "gsc", "ga4"]},
    "history": {"properties": {}, "required": [], "note": "Store supplies a user/project-scoped page of saved reports."},
    "monitoring": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "readings": {"type": "object", "additionalProperties": {"type": "number"}}, "rules": {"type": "array", "maxItems": 100}, "schedule": {"type": "object"}}, "required": ["observed_at", "readings", "rules"], "note": "Schedule configuration is an alternate local branch; worker/SMTP source refresh is not included."},
    "reports": {"properties": {"report_id": {"type": "integer", "minimum": 1}}, "required": ["report_id"]},
}

detail_output_profiles = {
    "gsc": {"properties": {"period": {"type": "object", "required": ["start", "end", "kind"]}, "rows": {"type": "array", "maxItems": 1000, "items": GSC_ROW}, "metrics": {"type": "object", "properties": {"clicks": {"type": "integer"}, "impressions": {"type": "integer"}, "ctr": {"type": ["number", "null"]}, "position": {"type": ["number", "null"]}}}, "method": {"type": "string"}}, "required": ["period", "rows", "metrics", "method"]},
    "gsc_queries": {"properties": {"period": {"type": "object"}, "rows": {"type": "array", "maxItems": 1000, "items": GSC_ROW}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["period", "rows", "metrics", "method"]},
    "ga4": {"properties": {"period": {"type": "object"}, "currency": {"type": "string", "pattern": "^[A-Z]{3}$"}, "rows": {"type": "array", "maxItems": 1000, "items": GA4_ROW}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["period", "currency", "rows", "metrics", "method"]},
    "rank_tracking": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "keyword": {"type": "string"}, "location": {"type": "string"}, "observations": {"type": "array", "maxItems": 1000}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["observed_at", "keyword", "location", "observations", "metrics", "method"]},
    "backlinks": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "target_url": {"type": "string", "format": "uri"}, "links": {"type": "array", "maxItems": 1000}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["observed_at", "target_url", "links", "metrics", "method"]},
    "pagespeed": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "kind": {"enum": ["field_samples", "lab"]}, "metrics": {"type": "object"}, "assessments": {"type": "object"}, "method": {"type": "string"}}, "required": ["observed_at", "kind", "metrics", "assessments", "method"]},
    "mobile": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "metrics": {"type": "object", "required": ["viewport_width", "content_width", "horizontal_overflow"]}, "method": {"type": "string"}}, "required": ["observed_at", "metrics", "method"]},
    "ai_mentions": {"properties": {"observations": {"type": "array", "maxItems": 100}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["observations", "metrics", "method"]},
    "competitor_analysis": {"properties": {"period": {"type": "object"}, "pages": {"type": "object"}, "gaps": {"type": "array"}, "gap_evidence": {"type": "array"}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["period", "pages", "gaps", "gap_evidence", "metrics", "method"]},
    "content_gaps": {"properties": {"period": {"type": "object"}, "pages": {"type": "object"}, "gaps": {"type": "array"}, "gap_evidence": {"type": "array"}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["period", "pages", "gaps", "gap_evidence", "metrics", "method"]},
    "conversion_opportunities": {"properties": {"service": {"const": "conversion_opportunities"}, "result": {"type": "object", "required": ["metrics", "flags", "method", "caveat"]}, "limits": {"type": "array"}}, "required": ["service", "result", "limits"]},
    "ctr_opportunities": {"properties": {"service": {"const": "ctr_opportunities"}, "result": {"type": "object", "required": ["opportunities", "rows_checked", "method"]}}, "required": ["service", "result"]},
    "ranking_opportunities": {"properties": {"service": {"const": "ranking_opportunities"}, "result": {"type": "object", "required": ["opportunities", "rows_checked", "method"]}}, "required": ["service", "result"]},
    "decline_detection": {"properties": {"service": {"const": "decline_detection"}, "result": {"type": "object", "required": ["alerts", "points_checked", "threshold_percent"]}}, "required": ["service", "result"]},
    "growth_opportunities": {"properties": {"service": {"const": "growth_opportunities"}, "result": {"type": "object", "required": ["trend", "keyword_count", "opportunity", "method"]}}, "required": ["service", "result"]},
    "action_plan": {"properties": {"service": {"const": "action_plan"}, "result": {"type": "object", "required": ["actions", "count"]}}, "required": ["service", "result"]},
    "post_fix_impact": {"properties": {"service": {"const": "post_fix_impact"}, "result": {"type": "object", "required": ["metrics", "attribution"]}}, "required": ["service", "result"]},
    "keyword_recommendations": {"properties": {"service": {"const": "keyword_recommendations"}, "result": {"type": "object", "required": ["topic", "checks", "method", "caveat"]}}, "required": ["service", "result"]},
    "history": {"properties": {"records": {"type": "array"}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["records", "metrics", "method"]},
    "reports": {"properties": {"report": {"type": "object"}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["report", "metrics", "method"]},
    "monitoring": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "alerts": {"type": "array"}, "not_measured_rules": {"type": "array"}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["observed_at", "alerts", "not_measured_rules", "metrics", "method"]},
    "ai_page_analysis": {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "provider": {"type": "string"}, "model": {"type": "string"}, "facts": {"type": "object"}, "suggestions": {"type": "array"}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["observed_at", "provider", "model", "facts", "suggestions", "metrics", "method"]},
    "search_intent": {"properties": {"query_alignment": {"type": "object", "required": ["terms", "fields"]}, "search_intent_scope": {"const": "EXACT_TOKEN_OVERLAP_ONLY"}}, "required": ["query_alignment", "search_intent_scope"]},
    "fix_verification": {"properties": {"diagnostics": {"type": "object"}, "comparison": {"type": "object"}, "limits": {"type": "array"}}, "required": ["diagnostics", "comparison", "limits"]},
}

def generic_array(name: str, max_items: int = 500):
    return {"properties": {name: {"type": "array", "maxItems": max_items}}, "required": [name]}

service_rows = []
service_contracts = []
test_scaffold = []
for service in catalog:
    sid = service["id"]
    prior = old_services.get(sid, {})
    contract = contracts.get(sid, {})
    profile = field_profiles.get(sid)
    if profile is None and sid in html_services:
        profile = {"properties": {"html": {"type": "string", "maxLength": 1048576}, "url": {"type": "string", "format": "uri", "maxLength": 2048}}, "required": ["html"], "url_source": "data.url or selected project URL context"}
    if profile is None:
        # Avoid the old misleading default that marked every unprofiled input as {rows:[...]}. 
        # Keep legacy required names visible, and clearly mark all nested types unresolved.
        legacy_required = contract.get("request", {}).get("required", service.get("inputs", []))
        if not isinstance(legacy_required, list):
            legacy_required = service.get("inputs", [])
        data_fields = [name for name in legacy_required if name not in {"project", "oauth", "oauth_property"}]
        profile = {
            "properties": {name: {"type": "object", "x_shape_state": "NOT_RECONCILED", "description": "Required field name from registry/legacy contract; nested type and shape require source reconciliation."} for name in data_fields},
            "required": data_fields,
            "execution_context_fields": [name for name in legacy_required if name in {"project", "oauth", "oauth_property"}],
            "schema_state": "REQUIRED_NAMES_ONLY_NESTED_TYPES_NOT_RECONCILED",
            "note": "No generic rows schema is assumed. Reconcile each field against the current local runtime branch before accepting this contract.",
        }
    if sid in html_services:
        current_class = "PARTIAL_LOCAL_HTML_NOT_ACCEPTED"
        html_path = "src/ServiceWorkbench/Executor.php::html dispatch; src/Services/LocalPageBundle.php"
    elif sid == "geo_readiness":
        current_class = "PARTIAL_LOCAL_GEO_SIGNALS_NO_GEO_CERTIFICATION"
        html_path = "src/ServiceWorkbench/Executor.php::geo_readiness filter; src/ServiceWorkbench/Analyses.php; external GEO signals unavailable"
    elif sid in {"history", "reports"}:
        current_class = "STORED_REPORT_CONTEXT_PATH_NOT_ACCEPTED"
        html_path = "src/ServiceWorkbench/Store.php; src/ServiceWorkbench/Analyses.php"
    elif sid in {"gsc", "gsc_queries", "ga4", "rank_tracking", "competitor_analysis", "content_gaps", "ai_mentions", "pagespeed", "backlinks", "ctr_opportunities", "ranking_opportunities", "conversion_opportunities", "decline_detection", "growth_opportunities", "action_plan", "post_fix_impact", "monitoring", "keyword_recommendations"}:
        current_class = "USER_DATA_OR_MOCK_PATH_NOT_ACCEPTED"
        html_path = "src/ServiceWorkbench/Analyses.php; src/ServiceWorkbench/Analytics.php; src/Services/LocalDataProcessors.php; src/Services/LocalAdditionalProcessors.php"
    else:
        current_class = prior.get("development_classification", "STATIC_PATH_UNCLASSIFIED")
        html_path = prior.get("observed_code_path", "NOT_MAPPED")
    service_rows.append({
        "service_id": sid, "title_ru": service.get("title_ru", ""), "required_registry_inputs": "|".join(service.get("inputs", [])),
        "runtime_input_schema_ref": sid, "runtime_output_schema_ref": contract.get("response", {}).get("schema_id", service.get("output_contract", "UNMAPPED")),
        "current_code_path_static": html_path, "data_source_candidates": "|".join(service.get("sources", [])),
        "development_classification_static": current_class, "required_followup": "source→algorithm→evidence→persist/read→client view→recheck→ACL/cost",
        "customer_view_candidate": "public/analysis_workspace.php; src/ServiceWorkbench/View.php; public/assets/js/service-workbench.js; src/ServiceWorkbench/Pdf.php",
        "persistence_read_candidate": "src/ServiceWorkbench/Store.php; report_kind=service; exact storage behavior NOT runtime verified",
        "recheck_candidate": "src/ServiceWorkbench/Store.php and src/ServiceWorkbench/Executor.php; same-project preselection candidate, not accepted",
        "acl_cost_status": "Project-scoped access candidate; billing_status=NOT_BILLABLE in local workbench; exact access/cost acceptance NOT_RUN",
        "acceptance_status": "BLOCKED_NOT_RUN", "e2e_certified": "NO", "evidence_id": "NOT_CREATED",
    })
    detail_schema = detail_output_profiles.get(sid)
    if detail_schema is None and sid in html_services:
        detail_schema = {
            "properties": {"diagnostics": {"type": "object", "properties": {"checks": {"type": "array"}, "limits": {"type": "array"}}, "required": ["checks"]}, "limits": {"type": "array"}},
            "required": ["diagnostics", "limits"],
            "schema_state": "SHARED_HTML_BUNDLE_SHAPE_CANDIDATE_NOT_RUNTIME_VERIFIED",
        }
    if sid == "search_intent":
        detail_schema = {
            "oneOf": [
                {"properties": {"query_alignment": {"type": "object", "required": ["terms", "fields"]}, "search_intent_scope": {"const": "EXACT_TOKEN_OVERLAP_ONLY"}}, "required": ["query_alignment", "search_intent_scope"]},
                {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "provider": {"type": "string"}, "model": {"type": "string"}, "facts": {"type": "object"}, "suggestions": {"type": "array"}, "metrics": {"type": "object"}, "method": {"type": "string"}}, "required": ["observed_at", "provider", "model", "facts", "suggestions", "metrics", "method"], "note": "Imported model observations; no generation or semantic validation performed."},
            ],
            "schema_state": "TWO_DISTINCT_LOCAL_AND_IMPORTED_BRANCHES",
        }
    if sid == "mobile":
        detail_schema = {
            "oneOf": [
                {"properties": {"diagnostics": {"type": "object"}, "limits": {"type": "array"}}, "required": ["diagnostics", "limits"], "note": "HTML markup signals branch."},
                {"properties": {"observed_at": {"type": "string", "format": "date-time-utc"}, "metrics": {"type": "object", "required": ["viewport_width", "content_width", "horizontal_overflow"]}, "method": {"type": "string"}}, "required": ["observed_at", "metrics", "method"], "note": "User-supplied rendered width observation branch."},
            ],
            "schema_state": "TWO_DISTINCT_HTML_AND_MEASUREMENT_BRANCHES",
        }
    service_contracts.append({
        "service_id": sid, "contract_version": "service-io-v501-draft", "schema_state": "STATIC_CODE_DRAFT_NOT_RUNTIME_VERIFIED",
        "runtime_executor_version": "service-workbench-v281",
        "registry": service, "legacy_execution_contract_v42": contract,
        "workspace_data_schema": profile,
        "input_contract_reconciliation": {
            "registry_required_inputs": service.get("inputs", []),
            "legacy_required_inputs": contract.get("request", {}).get("required", []),
            "profile_fields": sorted((profile.get("properties") or {}).keys()),
            "state": "DRAFT_STATIC_RECONCILIATION_REQUIRED",
        },
        "workspace_output_schema": {"type": "object", "required": ["version", "service", "project_id", "source", "input_provenance", "status", "observed_at", "analyzed_at", "metric_provenance", "metrics", "checks", "recommendations", "detail", "billing_status", "limits"]},
        "service_specific_detail_output_schema": detail_schema or {"schema_state": "NOT_RECONCILED_TO_ALL_RUNTIME_BRANCHES", "required_fields": "Not yet explicitly mapped"},
        "failure_shape": {"validation": {"status": "ERROR", "no_partial_success": True, "message": "Localized generic input/access error; exact internal exception code is not exposed."}, "empty": {"status": "NEEDS_DATA", "metrics": "null or absent where no source observation exists", "rule": "Never infer zero from missing observations."}, "connection": {"status": "NEEDS_CONNECTION", "dispatch": False}, "timeout": {"status": "NOT_APPLICABLE_LIVE_DISPATCH_DISABLED", "retry": "No automatic paid retry."}, "output_limit": {"condition": "report_json > 524288 bytes", "action": "reject before persistence"}},
        "source_provenance": {"local": "USER_SUPPLIED_HTML or USER_SUPPLIED_DATA", "imported": "USER_IMPORTED when uploaded in Service Workbench; not independently verified", "fixture": "DEMO only and must not be interpreted as real measurements", "provider": "blocked until separate owner approval"},
        "bounded_processing": {"request_bytes": 1048576, "saved_report_bytes": 524288, "reports_per_user_per_10_minutes": 60, "idempotency": "request_key + canonical input digest"},
        "output_example": {"service": sid, "status": "PARTIAL", "source": "USER_SUPPLIED_DATA", "input_provenance": {"origin": "USER_SUPPLIED_DATA", "independently_verified": False, "fixture_is_demo": False}, "metrics": {}, "recommendations": [], "billing_status": "NOT_BILLABLE", "limits": ["Example shape only; no customer result asserted."]},
        "known_runtime_gaps": ["Nested request schemas remain partial drafts for services without an explicit workspace profile; validators and runtime output vary by service.", "Failure/timeout shapes are documented statically and are not all emitted by one uniform runtime adapter.", "No test or target-environment acceptance in v501.", "This draft describes the bounded local workbench contract; it does not certify providers or the legacy site-wide flow."],
    })
    for stage in ["input_validation", "algorithm_evidence", "recommendation", "tenant_persistence", "client_read", "recheck", "acl_billing"]:
        test_scaffold.append({"case_id": f"SVC-{sid}-{stage.upper()}", "service_id": sid, "stage": stage, "expected_scope": "service-specific evidence and limitations", "status": "NOT_RUN", "evidence_path": "", "pass_claim_allowed": "NO"})

write_csv(OUT / "SERVICE_35_TRACEABILITY_v503.csv", service_rows, list(service_rows[0]))
(ROOT / "config/service_io_contracts_v503.json").write_text(json.dumps(service_contracts, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
write_csv(OUT / "SERVICE_ACCEPTANCE_CASES_v503_NOT_RUN.csv", test_scaffold, list(test_scaffold[0]))

summary = {
    "version": "v503-static-traceability-draft", "generated_at": "2026-10-29",
    "spec_factor_count": len(factors), "service_count": len(catalog),
    "factor_rows_status": "BLOCKED_NOT_RUN", "service_rows_status": "BLOCKED_NOT_RUN",
    "service_cases_scaffolded_not_executed": len(test_scaffold),
    "factor_cases_scaffolded_not_executed": len(factor_case_rows),
    "external_calls": "NONE", "tests_run": False,
    "source_artifacts": ["docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt", "config/factors.json", "config/services.json", "config/service_execution_contracts_v42.json", "verification/v492/FACTOR_349_STATUS_MATRIX_v492.csv", "verification/v492/SERVICE_35_DEVELOPMENT_MATRIX_v492.csv"],
    "limitations": ["Static candidate code paths are not proof of working behavior.", "Per-factor exact algorithm/UI/persistence/ACL/cost/recheck mapping remains explicitly NOT_RECONCILED.", "Several nested input schemas remain draft contracts and require runtime reconciliation.", "The contract draft is not accepted until tests and target-stack E2E pass.", "No tests, lint, HTTP, browser, MySQL or external API calls are run by this generator."],
}
(OUT / "TRACEABILITY_SUMMARY_v503.json").write_text(json.dumps(summary, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
print(f"Generated static artifacts only: {len(factors)} factor rows, {len(catalog)} service rows, {len(test_scaffold)} acceptance placeholders; none executed.")
