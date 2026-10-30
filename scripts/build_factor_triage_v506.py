#!/usr/bin/env python3
"""Build a conservative, category-aware triage map for all required SEO factors.

This creates review work items, not an implementation or certification claim.
"""
import csv
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
FACTORS = ROOT / "config/factors.json"
TRACE = ROOT / "verification/v505/FACTOR_349_RECONCILIATION_v505.csv"
OUT = ROOT / "verification/v506/FACTOR_EVIDENCE_TRIAGE_349_v506.csv"

PROFILES = {
    "A": ("SUPPLIED_HTML_AND_HTTP_CAPTURE", "HTML snapshot; response status/headers; robots/sitemap capture where relevant", "Required response/crawl evidence is absent, stale, synthetic or outside the selected project URL."),
    "B": ("SUPPLIED_HTML_AND_PAGE_CONTENT", "HTML snapshot, extracted page fields and declared target query where relevant", "Page content or target-query evidence is absent; exact token match is not semantic relevance."),
    "C": ("IMPORTED_FIELD_OR_LAB_PERFORMANCE", "Timestamped Core Web Vitals/PageSpeed sample with population and field/lab type", "No representative field/lab measurement, unit, sample period or source provenance is supplied."),
    "D": ("HUMAN_REVIEW_AND_FIRST_PARTY_EVIDENCE", "Verified first-party business facts plus documented editorial/human review", "The claim needs human judgment, independent corroboration, current business facts or policy review."),
    "E": ("USER_SUPPLIED_PAGE_SET_OR_CRAWL_IMPORT", "Explicit URL sample and link/content observations with crawl scope and timestamp", "No comparable page set/crawl import exists; selected samples do not establish full-site coverage."),
    "F": ("USER_IMPORTED_BACKLINK_DATA", "Timestamped backlink rows with target, source URL and provider/export provenance", "No backlink source, freshness, deduplication scope or independent verification is available."),
    "G": ("USER_IMPORTED_AI_OBSERVATIONS", "Prompt, provider/model, observed timestamp, answer/citation provenance and entity scope", "No AI response sample exists; literal mention cannot establish semantic visibility or ranking."),
    "H": ("ANALYTICS_AND_EXPERIMENT_EVIDENCE", "Consent-aware analytics, event definitions, denominator, attribution window and experiment context", "No valid behavior/conversion data or comparable experiment is supplied; association is not causation."),
    "I": ("HTML_PLUS_RENDERED_ACCESSIBILITY_REVIEW", "Markup plus browser/rendered interaction and assistive-technology review where required", "HTML-only inspection cannot establish rendered usability, keyboard behavior or assistive-technology outcome."),
    "J": ("GSC_SERP_AND_COMPETITOR_IMPORT", "Dated query/page/rank observations, target market and named competitor sample", "No comparable GSC/SERP/competitor source or explicit sample scope is available."),
    "K": ("GSC_SERP_IMPRESSION_DATA", "Dated query/page impressions, clicks, position and device/country dimensions", "No source period, query/page granularity or comparable search observation exists."),
    "L": ("SUPPLIED_HTML_STRUCTURED_DATA", "HTML JSON-LD/microdata/RDFa block, parser result and applicable schema rules", "No parseable structured data or applicable validation evidence exists."),
    "M": ("FIRST_PARTY_COMMERCE_OR_PRODUCT_FEED", "Product/catalog, availability, price/currency and commerce outcome feed with period", "No current product/commerce feed or market/currency context is supplied."),
    "N": ("LOCAL_AND_INTERNATIONAL_CONTEXT", "Declared markets/languages/locations plus relevant supplied HTML and source observations", "Market, language, location or jurisdiction context is missing or only inferred."),
    "O": ("USER_IMPORTED_GSC_GA4_ATTRIBUTION", "Comparable GSC/GA4 data, consent/source notes, attribution model, period and currency", "Analytics sources, periods, identity scope, currency or attribution method are incomparable."),
    "P": ("GSC_GA4_AND_BUSINESS_BASELINE", "Search/analytics outcomes, unit economics and agreed baseline with period", "Outcomes or cost/revenue inputs are missing; no uplift, ROI or causal outcome can be asserted."),
}

OVERRIDES = [
    (("backlink", "referring domain", "anchor text"), "F"),
    (("core web vitals", "lcp", "inp", "cls", "largest contentful", "interaction to next", "cumulative layout"), "C"),
    (("conversion", "checkout", "cart abandonment", "form completion", "lead generation", "call to action", "experiment", "a/b test"), "H"),
    (("ai overview", "generative engine", "llm", "chatgpt", "ai mention", "citation in ai"), "G"),
    (("structured data", "schema.org", "json-ld", "rich result", "rich snippet"), "L"),
    (("local pack", "google business profile", "near me", "map pack", "local citation"), "N"),
    (("revenue", "margin", "order value", "transaction", "attribution", "customer lifetime"), "O"),
    (("internal link", "orphan page", "link depth", "crawl depth", "content gap", "cannibalization"), "E"),
    (("serp", "search result page", "click-through rate", "impression share", "ranking position", "competitor"), "J"),
]

def choose_profile(row):
    text = (row["Factor"] + " " + row["Category"]).casefold()
    for words, letter in OVERRIDES:
        if any(word in text for word in words):
            return letter, "factor-name keyword override; requires reviewer confirmation"
    letter = row["ID"][:1]
    if letter not in PROFILES:
        return "D", "unknown category prefix; conservative human review"
    return letter, "category default; requires per-factor reviewer confirmation"

with FACTORS.open(encoding="utf-8-sig") as handle:
    factors = json.load(handle)
with TRACE.open(encoding="utf-8-sig", newline="") as handle:
    trace = {row["factor_id"]: row for row in csv.DictReader(handle)}

fields = ["factor_id", "category", "factor", "profile_candidate", "classification_basis",
          "minimum_evidence_candidate", "not_measured_when_candidate", "code_path_candidates",
          "persist_ui_recheck_candidates", "source_files", "triage_state", "acceptance_state"]
OUT.parent.mkdir(parents=True, exist_ok=True)
with OUT.open("w", encoding="utf-8-sig", newline="") as handle:
    writer = csv.DictWriter(handle, fieldnames=fields)
    writer.writeheader()
    for factor in factors:
        row = trace.get(factor["ID"], {})
        code = row.get("static_code_touchpoints_candidates", "")
        source_files = row.get("literal_source_files_v505", "")
        letter, basis = choose_profile(factor)
        profile, minimum, missing = PROFILES[letter]
        writer.writerow({
            "factor_id": factor["ID"], "category": factor["Category"], "factor": factor["Factor"],
            "profile_candidate": profile, "classification_basis": basis,
            "minimum_evidence_candidate": minimum, "not_measured_when_candidate": missing,
            "code_path_candidates": code or "NO FACTOR-SPECIFIC PATH LOCATED IN v505 INDEX",
            "persist_ui_recheck_candidates": "See v505 traceability row; exact factor-level path remains unconfirmed",
            "source_files": source_files or "NOT LOCATED BY LITERAL-ID SEARCH",
            "triage_state": "STATIC_TRIAGE_ONLY_NOT_SEMANTICALLY_RECONCILED",
            "acceptance_state": "NOT_RUN",
        })

print(f"wrote {len(factors)} factor triage rows to {OUT.relative_to(ROOT)}")
