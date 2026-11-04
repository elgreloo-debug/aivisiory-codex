#!/usr/bin/env python3
"""Consolidate stage2 evidence without rerunning unchanged checks."""
from pathlib import Path
import json,csv,hashlib
root=Path(__file__).resolve().parents[1];out=root/'verification/service-boundaries-2026-11-04'
def read(name):return json.loads((out/name).read_text())
gates=read('gates.json');assert all(gate['exit_code']==0 for gate in gates)
php=read('php-tests.json')['summary'];assert php['FAIL']==0 and php['BLOCKED_ENV']==0
browser=read('browser.json');assert browser['completed'] and all(row['status']=='PASS' for row in browser['checks'])
back=read('backlinks-matrix.json');numeric=read('numeric-boundaries.json');persist=read('boundaries-persistence.json')
assert len(back['cases'])==27 and len(numeric['cases'])==52 and len(persist['services'])==51
assert read('pdf/structure-checks.json')['pdfs']==27 and len(read('pdf/numeric-pdf-checks.json')['results'])==27
previous=root/'verification/metadata-acceptance-2026-11-03/acceptance-ledger.json';ledger=json.loads(previous.read_text())
for row in ledger['factors']:
 if row['factor_id'] in ['F01','F02','F05']:
  row['independent_test_paths']=sorted(set(row['independent_test_paths']+['tests/backlinks_acceptance_matrix.php','tests/integration/service_boundaries_persistence.php','tests/browser_service_boundaries.py','tests/check_service_boundary_pdfs.py']))
  row['html_pdf_bounded_chain']='PASS';row['additional_algorithm_contract']='Supplied pairs with explicit boolean relation only; missing/null relation and anchor remain unknown; normalized known anchor frequencies exclude unknowns; referring hostnames are not registrable domains. No live link/authority/toxicity verification.'
for sid in ['backlinks','pagespeed','mobile','rank_tracking']:
 ledger['services'][sid]['latest_boundary_evidence']='verification/service-boundaries-2026-11-04'
 ledger['services'][sid]['latest_persistence_evidence']='verification/service-boundaries-2026-11-04/boundaries-persistence.json'
ledger['summary'].update(new_unique_factor_ids=0,additional_observation_contracts=0)
ledger['scope']='Cumulative bounded proof. Stage2 expands four service families and nested features, not full35/349 acceptance.'
ledger['previous_inventory_sha256']=hashlib.sha256(previous.read_bytes()).hexdigest()
ledger['latest_evidence']={'folder':str(out.relative_to(root)),'php':php,'backlink_cases':27,'backlink_assertions':back['checks'],'numeric_cases':52,'numeric_assertions':numeric['checks'],'mysql_cases':51,'mysql_assertions':persist['checks'],'browser_checks':len(browser['checks']),'pdfs':27}
files=[out/'gates.json',out/'php-tests.json',out/'backlinks-matrix.json',out/'numeric-boundaries.json',out/'boundaries-persistence.json',out/'browser.json',out/'pdf/numeric-pdf-checks.json']
files+=[root/p for p in ['src/ServiceWorkbench/Analyses.php','src/ServiceWorkbench/Input.php','src/ServiceWorkbench/Csv.php','src/ServiceWorkbench/MetricText.php','src/ServiceWorkbench/Executor.php','src/Seo/ImportedFactorMeasurements.php','public/assets/js/service-workbench.js','config/service_io_contracts_v511.json','config/factor_display_20261103.json']]
ledger['evidence_hashes']={str(p.relative_to(root)):hashlib.sha256(p.read_bytes()).hexdigest() for p in files}
assert sum(row['independent_bounded_calculation']=='PASS' for row in ledger['factors'])==78
(out/'acceptance-ledger.json').write_text(json.dumps(ledger,ensure_ascii=False,indent=2)+'\n')
with (out/'factors-349-current.csv').open('w',newline='') as f:
 fields=['factor_id','name','fully_accepted','independent_bounded_calculation','source_authenticity','complete_meaning','html_pdf_bounded_chain','remaining'];writer=csv.DictWriter(f,fieldnames=fields);writer.writeheader()
 for row in ledger['factors']:writer.writerow({key:row[key] for key in fields})
print(json.dumps(ledger['latest_evidence'],ensure_ascii=False))
