#!/usr/bin/env python3
"""Produce v506 static handoff contracts and matrices; this is not a test runner."""
import csv
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "verification/v506"
OUT.mkdir(parents=True, exist_ok=True)

contracts = json.loads((ROOT / "config/service_io_contracts_v505.json").read_text(encoding="utf-8"))
for row in contracts:
    row["contract_version"] = "service-io-v506-static"
    row["actual_user_result_example"] = {
        "state": "NOT_AVAILABLE_WITHOUT_ACCEPTED_EXECUTION",
        "reason": "No runtime result is synthesized; use the schema as a shape only.",
        "status": "NOT_RUN",
    }
    row["timeout_contract"] = {
        "state": "NOT_DEFINED_PER_SERVICE",
        "known_behavior": "The authenticated route maps caught unexpected failures to SERVICE_UNAVAILABLE; PHP/web-server timeout behavior is environment-specific and not specified by the service contract.",
        "status": "NOT_RUN",
    }
    row["empty_result_contract"] = {
        "input": {},
        "candidate_status": "NEEDS_DATA_OR_NEEDS_CONNECTION",
        "analysis_performed": False,
        "envelope_reference": "service_result_envelope_schema",
        "status": "NOT_RUN",
    }
    row["service_contract_status"] = "STATIC_CANDIDATE_NOT_RUNTIME_ACCEPTED"

contract_path = ROOT / "config/service_io_contracts_v506.json"
contract_path.write_text(json.dumps(contracts, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

import_contracts = {
    "version": "bounded-import-contracts-v506-static",
    "common": {
        "file_limit_bytes": 1048576,
        "csv_max_data_rows": 1000,
        "origin": "USER_IMPORTED",
        "independent_verification": False,
        "fixture_origin": "DEMO",
        "formula_cells": "not evaluated; CSV is parsed as text in browser",
        "additional_properties": "Provider payloads must be normalized to the documented app input; native provider JSON variants are not claimed supported unless listed.",
    },
    "imports": {
        "gsc": {"columns": ["date", "query", "url", "clicks", "impressions", "position", "device", "country"], "required": ["date", "query", "url", "clicks", "impressions"], "output": {"start": "min(date)", "end": "max(date)", "rows": "normalized rows"}, "rules": ["one row per date/query/url/device/country", "position is required when impressions > 0", "all rows must lie in the shared date period"]},
        "gsc_queries": {"same_as": "gsc"},
        "cannibalization": {"same_as": "gsc", "rules_additional": ["compares only supplied GSC query/date/device/country rows", "not a penalty or proof of ranking harm"]},
        "ga4": {"columns": ["date", "url", "channel", "sessions", "converted_sessions", "conversions", "revenue_cents", "currency"], "required": ["date", "url", "channel", "sessions", "converted_sessions", "conversions", "revenue_cents", "currency"], "output": {"start": "min(date)", "end": "max(date)", "currency": "one unique currency", "rows": "normalized rows"}, "rules": ["one row per date/url/channel", "converted_sessions <= sessions", "mixed currency rejected"]},
        "rank_tracking": {"columns": ["observed_at", "keyword", "location", "url", "position"], "required": ["observed_at", "keyword", "location", "url", "position"], "output": {"observed_at": "single shared timestamp", "keyword": "single shared query", "location": "single shared market/location", "rows": "url+position"}, "rules": ["one observation context per file", "positions are imported point observations", "this is not a complete SERP with features/snippets/competitor evidence"]},
        "competitor_analysis": {"columns": ["start", "end", "url", "keyword"], "required": ["start", "end", "url", "keyword"], "output": {"start": "single shared period start", "end": "single shared period end", "pages": "group URL and exact keyword rows"}, "rules": ["include the project URL as the owned page and at least one supplied competitor page", "exact set difference only; no demand/volume/semantic equivalence inference"]},
        "content_gaps": {"same_as": "competitor_analysis"},
        "backlinks": {"columns": ["source_url", "target_url", "anchor", "nofollow"], "required": ["source_url", "target_url"], "rules": ["all target_url values must equal the selected project URL", "no authority/toxicity inference"]},
        "pagespeed": {"columns": ["observed_at", "kind", "lcp_ms", "inp_ms", "cls", "lighthouse_performance"], "required": ["observed_at", "kind"], "rules": ["one file row; sample arrays must be JSON arrays", "field and lab data remain distinct", "import provenance is not CrUX/provider verification"]},
        "ai_mentions": {"columns": ["provider", "model", "observed_at", "prompt", "answer", "citations"], "required": ["provider", "model", "observed_at", "prompt", "answer"], "rules": ["citations is a JSON URL array", "literal entity match only, imported answer is not independently verified"]},
        "page_set": {"columns": ["url_id", "html"], "max_rows": 20, "rules": ["2-20 saved URLs from current project", "aggregate HTML <= 1 MiB", "sample graph is not a full crawl"]},
        "unavailable_imports": ["provider-native GSC/GA4 JSON variants", "full SERP result/features JSON", "internal-link edge bundles with source timestamps", "report comparison payloads", "cannibalization exports from non-GSC sources"],
    },
    "status": "STATIC_IMPORT_CONTRACT_NOT_ACCEPTED",
}
(ROOT / "config/import_contracts_v506.json").write_text(json.dumps(import_contracts, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

old_path = ROOT / "verification/v505/SERVICE_35_CONTRACT_RECONCILIATION_v505.csv"
with old_path.open(encoding="utf-8-sig", newline="") as h:
    old_rows = list(csv.DictReader(h))
fields = list(old_rows[0]) + ["example_result_state", "timeout_contract_state", "empty_result_shape_state", "service_contract_status"]
matrix_path = OUT / "SERVICE_35_CONTRACT_RECONCILIATION_v506_NOT_RUN.csv"
with matrix_path.open("w", encoding="utf-8-sig", newline="") as h:
    w = csv.DictWriter(h, fieldnames=fields)
    w.writeheader()
    for row in old_rows:
        row.update({
            "example_result_state": "NO_SYNTHETIC_FACTUAL_EXAMPLE; ACCEPTED_EXECUTION_REQUIRED",
            "timeout_contract_state": "UNDEFINED_PER_SERVICE; NOT_RUN",
            "empty_result_shape_state": "CANDIDATE_NEEDS_DATA_OR_NEEDS_CONNECTION; NOT_RUN",
            "service_contract_status": "STATIC_CANDIDATE_NOT_RUNTIME_ACCEPTED",
        })
        w.writerow(row)

cases = [
    ("GSC_CSV_SHARED_PERIOD", "GSC rows derive min/max date and preserve normalized granularity", "date/query/url/metric rows and output period", "NOT_RUN"),
    ("GSC_CSV_POSITION_REQUIRED", "Position is required for rows with positive impressions", "row evidence and localized validation", "NOT_RUN"),
    ("CANNIBALIZATION_GSC_CSV", "Cannibalization accepts the GSC normalized CSV and retains query/date/device/country scope", "import payload, analysis output, NOT_RUN caveats", "NOT_RUN"),
    ("RANK_CSV_CONTEXT", "Rank import requires one timestamp/query/location context and maps URL-position rows", "input file, normalized payload, saved report provenance", "NOT_RUN"),
    ("RANK_CSV_CONTEXT_MIXED", "Mixed timestamp/query/location rows are rejected", "localized CSV_PERIOD error", "NOT_RUN"),
    ("COMPETITOR_PERIOD", "Competitor/content-gap CSV requires one valid shared period", "normalized pages and period", "NOT_RUN"),
    ("COMPETITOR_PERIOD_MIXED", "Different or reversed periods are rejected", "localized CSV_PERIOD error", "NOT_RUN"),
    ("COMPETITOR_OWN_PAGE", "Missing owned page remains a service validation error; CSV does not infer it", "service error response", "NOT_RUN"),
    ("CSV_ROW_LIMIT", "Imports remain bounded by file and row limits", "input sizes and safe error", "NOT_RUN"),
    ("CSV_DUPLICATE_QUERY_PAGE", "Duplicate query/page observations are rejected under the declared signature", "duplicate rows and safe error", "NOT_RUN"),
    ("CSV_PROVENANCE", "Imported content remains USER_IMPORTED and provider fixtures remain DEMO", "saved input provenance fields", "NOT_RUN"),
    ("JSON_NATIVE_PROVIDER_VARIANTS", "Unlisted provider-native JSON is not silently treated as normalized input", "supported shape and rejection/normalization behavior", "NOT_RUN"),
    ("SERP_FULL_RESULT_BLOCKED", "Rank-only data does not claim complete SERP features/snippets", "UI and report limitations", "NOT_RUN"),
]
with (OUT / "IMPORT_NORMALIZER_ACCEPTANCE_v506_NOT_RUN.csv").open("w", encoding="utf-8-sig", newline="") as h:
    w = csv.writer(h)
    w.writerow(["case_id", "expected_behavior", "evidence_required", "status"])
    w.writerows(cases)

platform = [
    ("COST_ESTIMATES", "config/cost_assumptions_v505.json; src/ServiceWorkbench/RecommendationPolicy.php", "SOURCE_TTL_COST_BASIS_UNCERTAINTY_MARKUP", "Static assumptions exist; provider cost and dispatch are not verified or billed", "STATIC_REVIEW_NOT_ACCEPTED"),
    ("PROVIDER_FAIL_CLOSED", "config/provider_fail_closed_v505.json; src/Platform/Provider*", "DISABLED_UNAVAILABLE_UNVERIFIED_STATES", "Policy contract does not prove every runtime screen and route consumes it", "STATIC_REVIEW_NOT_ACCEPTED"),
    ("TABLE_API_ACL", "config/table_api_acl_v505.json; public/api/tables.php; src/Platform/Table*", "PROJECTS_ONLY_TENANT_USER_PROJECT_SCOPE", "Only the projects dataset is in scope; authenticated tenant isolation remains target-runtime work", "STATIC_REVIEW_NOT_ACCEPTED"),
    ("LOCALIZATION_ACCESSIBILITY", "src/ServiceWorkbench/Text.php; public/assets/js/service-workbench.js", "EN_RU_UA_LABELS_ERRORS_FOCUS_STATUS", "CSV period message added; full site/client/admin parity and keyboard acceptance remain open", "STATIC_REVIEW_NOT_ACCEPTED"),
    ("HTML_PIPELINE", "src/Services/LocalPageAnalyzer.php; src/Services/LocalPageBundle.php; src/Seo/PageReportPipeline.php; src/PageSet/PageFeatures.php", "COMMON_URL_LIMITS_AND_EXTRACTION_RULES", "Input guard is shared in some paths but DOM/text extraction and versions diverge", "STATIC_REVIEW_NOT_ACCEPTED"),
    ("SCORE_METHODS", "docs/SCORE_METHODS_v505_RU.md; verification/v505/SCORE_METHOD_INVENTORY_v505.csv", "VERSION_WEIGHTS_THRESHOLDS_MISSING_DATA", "Eight methods are inventoried; consumer-by-consumer UI and longitudinal comparison remain unresolved", "STATIC_REVIEW_NOT_ACCEPTED"),
    ("RECOMMENDATION_PRODUCERS", "verification/v505/RECOMMENDATION_PRODUCER_RECONCILIATION_v505.csv", "ID_EVIDENCE_STATUS_CONFIDENCE_COST_RECHECK", "Producer/bridge shapes differ; older records and all read/write consumers remain unaccepted", "STATIC_REVIEW_NOT_ACCEPTED"),
    ("INSTALL_AND_RECOVERY", "docs/LOCAL_MYSQL8_PHPMyAdmin_SETUP_v505_RU.md", "PHP_MYSQL_PHPMYADMIN_APACHE_BACKUP_RESTORE_WORKER", "Documentation is present; no local installation, migration, backup or restore was performed", "STATIC_REVIEW_NOT_ACCEPTED"),
    ("ACCESSIBLE_CLIENT_RESULTS", "src/ServiceWorkbench/View.php; src/PageSet/PageSetView.php; public/assets/js/page-set.js", "EVIDENCE_LIMITATION_RECHECK_AND_STATUS", "New evidence output exists but browser rendering, focus order, responsive layout and V8.13 parity are unverified", "STATIC_REVIEW_NOT_ACCEPTED"),
    ("SERVICE_EXAMPLES", "config/service_io_contracts_v506.json", "35_AUTHENTIC_EXECUTION_EXAMPLES", "No sample result was invented; examples remain unavailable until accepted execution evidence exists", "BLOCKED_NEEDS_ACCEPTED_SAMPLE"),
]
with (OUT / "PLATFORM_STATIC_RECONCILIATION_v506.csv").open("w", encoding="utf-8-sig", newline="") as h:
    w = csv.writer(h)
    w.writerow(["area", "source_paths", "requirement_scope", "static_finding", "status"])
    w.writerows(platform)

prompt_source = ROOT / "verification/v505/PROMPT_COMPLIANCE_v505_NOT_RUN.csv"
with prompt_source.open(encoding="utf-8-sig", newline="") as h:
    prompt_rows = list(csv.DictReader(h))
prompt_fields = list(prompt_rows[0])
with (OUT / "PROMPT_COMPLIANCE_v506_NOT_RUN.csv").open("w", encoding="utf-8-sig", newline="") as h:
    w = csv.DictWriter(h, fieldnames=prompt_fields)
    w.writeheader()
    for row in prompt_rows:
        row["acceptance_status"] = "NOT_RUN"
        w.writerow(row)

print(f"wrote {len(contracts)} service contracts, {len(old_rows)} matrix rows, {len(cases)} import cases, {len(platform)} platform rows, {len(prompt_rows)} prompt rows")
