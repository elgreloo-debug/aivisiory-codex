#!/usr/bin/env python3
"""Offline-only evidence inventory; never equates source mentions with E2E certification."""
import csv,json,subprocess,collections
from pathlib import Path
root=Path(__file__).resolve().parents[1]
source=root/'verification/v438/FACTOR_349_ACCEPTANCE_MATRIX.csv'
rows=list(csv.DictReader(source.open(encoding='utf-8-sig',newline='')))
assert len(rows)==349 and len({r['factor_id'] for r in rows})==349
checks=('input_verified','evidence_verified','algorithm_verified','tenant_acl_verified','billing_verified','output_verified','end_to_end_certified')
assert all(all(c in r for c in checks) for r in rows)
for r in rows:
    if r['end_to_end_certified']=='YES':
        assert all(r[c]=='YES' for c in checks[:-1]),'E2E claim without complete evidence: '+r['factor_id']
counts={c:dict(collections.Counter(r[c] for r in rows)) for c in checks}
explicit=sum(bool(r['explicit_php_identifier_references'].strip()) for r in rows)
result={'factors':len(rows),'direct_php_identifier_reference_rows':explicit,'verification_counts':counts,'certified_e2e':sum(r['end_to_end_certified']=='YES' for r in rows),'note':'Static inventory only; no live data, tenant SQL, browser or provider execution.'}
out=root/'verification/v439';out.mkdir(parents=True,exist_ok=True)
(out/'factor_acceptance_summary.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf8')
print(json.dumps(result,ensure_ascii=False,indent=2))
