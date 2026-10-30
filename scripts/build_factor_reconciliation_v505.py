#!/usr/bin/env python3
"""Join per-factor source literals to the full requirement matrix without asserting certification."""
import csv
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
src=ROOT/'verification/v503/FACTOR_349_TRACEABILITY_v503.csv'
idx=ROOT/'verification/v504/FACTOR_CODE_LITERAL_INDEX_v504.csv'
out=ROOT/'verification/v505/FACTOR_349_RECONCILIATION_v505.csv'
with src.open(encoding='utf-8-sig',newline='') as f: factors=list(csv.DictReader(f))
with idx.open(encoding='utf-8-sig',newline='') as f: index={r['factor_id']:r for r in csv.DictReader(f)}
scope={
 'A':('Technical SEO','HTML plus user-supplied HTTP/crawl evidence where required'),
 'B':('On-page content','Supplied HTML and visible-text extraction; content quality/intent may need user or external evidence'),
 'C':('Performance and Core Web Vitals','Imported field samples or lab observations; static HTML alone is insufficient'),
 'D':('Trust, quality and provenance','Markup can expose declarations; truth and reputation require independent/human sources'),
 'E':('Internal links and architecture','Explicit user-supplied project page set or link graph; not a complete crawl'),
 'F':('Off-page evidence','User-imported backlink observations or separately approved provider data'),
 'G':('AI visibility and answer readiness','Markup/readiness signals versus separately imported model observations'),
 'H':('Conversion outcomes','User-supplied analytics and experiment evidence; no causal uplift inferred'),
 'I':('UX and rendered behavior','Static markup is partial; rendered/browser evidence required for behavior'),
 'J':('Intent and competitors','Exact local token matching or explicitly supplied competitor evidence'),
 'K':('SERP and CTR','GSC/SERP imports with period, locale and device provenance'),
 'L':('Structured data','Supplied JSON-LD/HTML; validity and eligibility scope must be stated'),
 'M':('E-commerce and B2B','Markup plus user-supplied catalog/business values; no business truth assumed'),
 'N':('Local and international','Markup plus page-set consistency and supplied verified business details'),
 'O':('Analytics and attribution','User-supplied GA4/GSC exports; attribution is descriptive unless experiment supports causality'),
 'P':('Growth opportunities','Derived from supplied business/search observations; hypotheses, not promised uplift'),
}
fields=list(factors[0])+['literal_source_files_v505','literal_source_count_v505','factor_source_reference_status_v505','minimum_source_scope_v505','static_reconciliation_state_v505']
out.parent.mkdir(parents=True,exist_ok=True)
with out.open('w',encoding='utf-8-sig',newline='') as f:
 w=csv.DictWriter(f,fieldnames=fields);w.writeheader()
 for row in factors:
  meta=index.get(row['factor_id'],{});group=row['factor_id'][:1];description,minimum=scope.get(group,('Unmapped','Source contract not mapped'))
  row.update({'literal_source_files_v505':meta.get('literal_source_files',''),'literal_source_count_v505':meta.get('literal_source_file_count','0'),'factor_source_reference_status_v505':'ID_LITERAL_REFERENCE_ONLY' if int(meta.get('literal_source_file_count','0')) else 'NO_ID_LITERAL_SOURCE_REFERENCE','minimum_source_scope_v505':description+' — '+minimum,'static_reconciliation_state_v505':'NOT_SEMANTICALLY_RECONCILED; evidence, recommendation, persistence/read, client display, recheck, ACL and cost still require factor-specific review'})
  w.writerow(row)
print(f'wrote {len(factors)} full factor rows to {out.relative_to(ROOT)}')
