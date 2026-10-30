#!/usr/bin/env python3
"""Offline inventory of canonical factors. Does not certify algorithms."""
import csv,json,re,argparse
from pathlib import Path
root=Path(__file__).resolve().parents[1]
registry=json.loads((root/'config/factors.json').read_text(encoding='utf-8-sig'))
assert len(registry)==349
prior={r['ID']:r for r in csv.DictReader((root/'audit/v278/factor_matrix.csv').open(encoding='utf-8-sig',newline=''))}
source=(root/'src/Seo/FactorEvidence.php').read_text()
# Only explicit factor assignments in this analyzer, not catalog names or comments.
local=set(re.findall(r"\$add\('([A-P]\d{2})'",source))
rows=[]
for factor in registry:
    fid=factor['ID']; p=prior.get(fid,{})
    rows.append({'factor_id':fid,'category':factor['Category'],'factor':factor['Factor'],
       'associated_services':p.get('Service',''),'legacy_implementation_claim':p.get('Implemented',''),
       'direct_html_evidence_mapping':'YES' if fid in local else 'NO',
       'legacy_test_references':p.get('Tested',''),
       'required_evidence':p.get('Data Source',''),
       'known_limitations':p.get('Missing',''),
       'legacy_code_references':p.get('Code Evidence',''),
       'acceptance_criteria':p.get('Launch acceptance',''),
       'factor_end_to_end_certified':'NO',
       'next_action':'Verify inputs, evidence provenance, algorithm, negative tests, output, ACL and billing' })
assert len(rows)==349 and len({r['factor_id'] for r in rows})==349
out=root/'verification/v409';out.mkdir(parents=True,exist_ok=True)
with (out/'factor_acceptance_matrix.csv').open('w',encoding='utf-8-sig',newline='') as f:
    w=csv.DictWriter(f,fieldnames=list(rows[0]));w.writeheader();w.writerows(rows)
summary={'canonical_factors':349,'direct_html_evidence_mappings':len(local),'without_direct_html_mapping':349-len(local),'certified_end_to_end':0,'warning':'This is an evidence inventory, not 349 implemented or tested algorithms. Other analyzers may provide additional evidence.'}
(out/'factor_acceptance_summary.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2)+'\n')
print(json.dumps(summary))
