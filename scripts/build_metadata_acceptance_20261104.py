#!/usr/bin/env python3
"""Consolidate existing receipts; do not rerun tests or infer full acceptance."""
from pathlib import Path
import json,csv,hashlib
root=Path(__file__).resolve().parents[1];out=root/'verification/metadata-acceptance-2026-11-03';previous=root/'verification/crawl-locales-2026-11-03/acceptance-ledger.json'
def read(name):return json.loads((out/name).read_text())
gates=read('gates.json');assert all(row['exit_code']==0 for row in gates)
php=read('php-tests.json')['summary'];assert php['FAIL']==0 and php['BLOCKED_ENV']==0
matrix=read('metadata-matrix.json');persistence=read('metadata-persistence.json');browser=read('browser.json');http=read('http/diagnostic_workflow.json')
assert len(matrix['cases'])==24 and browser['completed'] and all(row['status']=='PASS' for row in browser['checks'])
assert all(row['status']=='PASS' for row in http['cases'])
pdf_count=0
for folder,expected in [('metadata-pdf',87),('services-pdf',105),('pdf',39)]:
 receipt=read(folder+'/structure-checks.json');assert receipt['pdfs']==expected==len(list((out/folder).glob('*.pdf')));pdf_count+=expected
assert len(read('metadata-pdf/metadata-value-checks.json')['results'])==87
ledger=json.loads(previous.read_text());ids={'B01','B02','B03','B04'}
for factor in ledger['factors']:
 if factor['factor_id'] in ids:
  factor['independent_test_paths']=sorted(set(factor['independent_test_paths']+['tests/metadata_acceptance_matrix.php','tests/integration/metadata_persistence.php','tests/browser_metadata_acceptance.py','tests/check_metadata_pdfs.py','tests/metadata_version_contracts.php']))
  factor['html_pdf_bounded_chain']='PASS';factor['localized_html_explanation']='EN_RU_UA_PARSED_DECLARATIONS_ONLY';factor['local_metadata_cases']=24
  factor['additional_algorithm_contract']='Parsed head title/description declarations, exact ASCII-case-insensitive metadata name; Unicode whitespace normalization; heading counts/order outside inert templates. No source authenticity, ranking, intent or uniqueness certification.'
assert sum(row['independent_bounded_calculation']=='PASS' for row in ledger['factors'])==78
for service in ['metadata','content']:
 ledger['services'][service]['parsed_html_case_matrix']='24_CASES_PASS'
 ledger['services'][service]['latest_persistence_evidence']='verification/metadata-acceptance-2026-11-03/metadata-persistence.json'
ledger['summary'].update(new_unique_factor_ids=0,additional_observation_contracts=0,localized_html_metadata_explanations=4,parsed_metadata_cases=24)
ledger['previous_inventory_sha256']=hashlib.sha256(previous.read_bytes()).hexdigest()
ledger['scope']='Cumulative bounded proof; deeper metadata coverage adds no new factor IDs and does not certify complete services/factors.'
ledger['latest_evidence']={'folder':str(out.relative_to(root)),'php':php,'metadata_assertions':matrix['checks'],'metadata_mysql_assertions':persistence['checks'],'browser_checks':len(browser['checks']),'http_checks':len(http['cases']),'structured_pdfs':pdf_count,'metadata_pdf_values_and_bounds':87}
files=['gates.json','php-tests.json','metadata-matrix.json','metadata-persistence.json','browser.json','http/diagnostic_workflow.json','metadata-pdf/metadata-value-checks.json']
ledger['evidence_hashes']={str((out/name).relative_to(root)):hashlib.sha256((out/name).read_bytes()).hexdigest() for name in files}
(out/'acceptance-ledger.json').write_text(json.dumps(ledger,ensure_ascii=False,indent=2)+'\n')
fields=['factor_id','name','fully_accepted','independent_bounded_calculation','source_authenticity','complete_meaning','html_pdf_bounded_chain','remaining']
with (out/'factors-349-current.csv').open('w',newline='') as file:
 writer=csv.DictWriter(file,fieldnames=fields);writer.writeheader()
 for factor in ledger['factors']:writer.writerow({field:factor[field] for field in fields})
services=read('services-semantic.json')['services']
with (out/'services-35-current.csv').open('w',newline='') as file:
 fields=['service_id','fully_accepted','independent_expectations','counterexample','empty','repeat','size_limit','local_metadata_cases','remaining'];writer=csv.DictWriter(file,fieldnames=fields);writer.writeheader()
 for sid,row in services.items():writer.writerow({'service_id':sid,**{k:row[k] for k in fields if k in row},'local_metadata_cases':24 if sid in ['metadata','content'] else '', 'fully_accepted':False})
print(json.dumps({'summary':ledger['summary'],'evidence':ledger['latest_evidence']},ensure_ascii=False))
