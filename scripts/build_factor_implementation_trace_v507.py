#!/usr/bin/env python3
"""Map factor IDs to literal producer/rule references without inferring certification."""
import csv
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
IDS = {row["ID"]: row for row in json.loads((ROOT / "config/factors.json").read_text(encoding="utf-8"))}
TRIAGE = ROOT / "verification/v506/FACTOR_EVIDENCE_TRIAGE_349_v506.csv"
SOURCES = {
    "html_factor_observation": "src/Seo/FactorEvidence.php",
    "markup_observation": "src/Seo/MarkupFactorEvidence.php",
    "http_capture_observation": "src/Seo/HttpFactorEvidence.php",
    "page_set_observation": "src/PageSet/PageSetReport.php",
    "cross_page_factor_integration": "src/Seo/CrossPageFactorIntegration.php",
    "project_graph_integration": "src/Seo/ProjectGraphFactorIntegration.php",
    "duplicate_report_integration": "src/Seo/ProjectScopedDuplicateReport.php",
    "recommendation_rule": "src/Seo/FactorRecommendationRules.php",
    "diagnostic_factor_link": "src/Audit/DiagnosticReport.php",
}

content = {name: (ROOT / path).read_text(encoding="utf-8") for name, path in SOURCES.items()}
line_indexes = {}
for name, path in SOURCES.items():
    lines = content[name].splitlines()
    for factor_id in IDS:
        hits = [str(i) for i, line in enumerate(lines, 1) if factor_id in line]
        if hits:
            line_indexes.setdefault(factor_id, {})[name] = f"{path}:{'|'.join(hits[:12])}"

with TRIAGE.open(encoding="utf-8-sig", newline="") as handle:
    triage = {row["factor_id"]: row for row in csv.DictReader(handle)}

fields = ["factor_id", "category", "factor", "source_profile_candidate", "producer_references_with_lines",
          "observation_reference_classes", "recommendation_reference", "diagnostic_factor_link",
          "persist_read_candidate", "client_display_candidate", "acl_cost_scope", "exact_semantic_review",
          "acceptance_status", "evidence_id"]
out = ROOT / "verification/v507/FACTOR_IMPLEMENTATION_TRACE_349_v507_NOT_RUN.csv"
out.parent.mkdir(parents=True, exist_ok=True)
with out.open("w", encoding="utf-8-sig", newline="") as handle:
    writer = csv.DictWriter(handle, fieldnames=fields)
    writer.writeheader()
    for factor_id, spec in IDS.items():
        refs = line_indexes.get(factor_id, {})
        observations = [name for name in ["html_factor_observation", "markup_observation", "http_capture_observation", "page_set_observation", "cross_page_factor_integration", "project_graph_integration", "duplicate_report_integration"] if name in refs]
        writer.writerow({
            "factor_id": factor_id,
            "category": spec["Category"],
            "factor": spec["Factor"],
            "source_profile_candidate": triage.get(factor_id, {}).get("profile_candidate", "NOT_MAPPED"),
            "producer_references_with_lines": " | ".join(f"{name}={path}" for name, path in refs.items()) or "NO_LITERAL_FACTOR_REFERENCE_IN_SCANNED_PRODUCERS",
            "observation_reference_classes": " | ".join(observations) or "NO_FACTOR_SPECIFIC_OBSERVATION_REFERENCE_FOUND",
            "recommendation_reference": refs.get("recommendation_rule", "Generic CanonicalFactorCatalog fallback only; factor-specific rule not found"),
            "diagnostic_factor_link": refs.get("diagnostic_factor_link", "NOT_LOCATED_IN_DiagnosticReport_LITERAL_SCAN"),
            "persist_read_candidate": "PageReportPipeline -> page_check/check job report store; exact factor-level persist/read ownership not established",
            "client_display_candidate": "public/assets/js/seo-preview.js renders canonical_factor_report; dashboard/workbench factor parity not established",
            "acl_cost_scope": "Project-scoped page report path candidate; factor-specific ACL/cost not established; cost NOT_PRICED_OR_COSTED",
            "exact_semantic_review": "NOT_RECONCILED_PER_FACTOR; literal source references do not prove algorithm correctness",
            "acceptance_status": "NOT_RUN",
            "evidence_id": "NOT_CREATED",
        })

print(f"wrote {len(IDS)} factor trace rows to {out.relative_to(ROOT)}")
