#!/usr/bin/env python3
"""Extend the prior immutable inventory only with executed crawl evidence."""
from pathlib import Path
import json,csv,hashlib
root=Path(__file__).resolve().parents[1];out=root/'verification/crawl-locales-2026-11-03';previous=root/'verification/semantic-acceptance-2026-11-03/acceptance-ledger.json'
ledger=json.loads(previous.read_text());gates=json.loads((out/'gates.json').read_text());assert all(gate['exit_code']==0 for gate in gates)
crawl=json.loads((out/'crawl-factor-contracts.json').read_text());assert set(crawl['factor_ids'])=={'A05','A06','A32'}
contracts={'A05':'Supplied Googlebot REP rule evaluation, content hash and HTTP status;429 remains unavailable, never a missing-rules allowance. No actual crawler/index proof.','A06':'One supplied XML, namespace/entries/dates validation with external entities disabled and5000-entry cap. No remote recursion/publication proof.','A32':'One provided urlset: exact target membership, duplicate/foreign/invalid entry and date counts; sitemap indexes do not establish child membership.'}
localized=json.loads((root/'config/factor_display_20261103.json').read_text())['limitations'];assert len(localized)==35
for row in ledger['factors']:
 fid=row['factor_id']
 if fid in contracts:
  assert row['independent_bounded_calculation']=='NOT_PROVEN'
  row.update(independent_bounded_calculation='PASS',independent_test_paths=['tests/crawl_factor_contracts.php','tests/integration/crawl_factor_persistence.php'],additional_algorithm_contract=contracts[fid],html_pdf_bounded_chain='PASS')
 row['localized_imported_explanation']='EN_RU_UA_BOUNDED_SOURCE_ONLY' if fid in localized else 'NOT_COVERED_BY_THIS_INCREMENT'
assert sum(row['independent_bounded_calculation']=='PASS' for row in ledger['factors'])==78
ledger['summary'].update(factors_with_independent_bounded_calculations=78,factors_without_independent_calculation_proof=271,new_unique_factor_ids=3,additional_observation_contracts=3,localized_imported_explanations=35)
ledger['scope']='Cumulative bounded supplied-data proof; all full source/meaning/E2E acceptance gates remain open. Translation only for reviewed imported source contexts.'
ledger['previous_inventory_sha256']=hashlib.sha256(previous.read_bytes()).hexdigest()
ledger['latest_evidence']={'folder':str(out.relative_to(root)),'php':json.loads((out/'php-tests.json').read_text())['summary'],'crawl_assertions':crawl['checks'],'mysql_assertions':json.loads((out/'crawl-persistence.json').read_text())['checks'],'browser_assertions':len(json.loads((out/'browser.json').read_text())['checks'])}
ledger['evidence_hashes']={str(p.relative_to(root)):hashlib.sha256(p.read_bytes()).hexdigest() for p in [out/'gates.json',out/'crawl-factor-contracts.json',out/'crawl-persistence.json',out/'browser.json',root/'src/Crawl/RobotsPolicy.php',root/'src/Seo/CrawlFactorEvidence.php',root/'src/Seo/FactorPresentation.php',root/'config/factor_display_20261103.json']}
(out/'acceptance-ledger.json').write_text(json.dumps(ledger,ensure_ascii=False,indent=2)+'\n')
fields=['factor_id','name','fully_accepted','independent_bounded_calculation','source_authenticity','complete_meaning','html_pdf_bounded_chain','localized_imported_explanation','remaining']
with (out/'factors-349-current.csv').open('w',newline='') as handle:
 writer=csv.DictWriter(handle,fieldnames=fields);writer.writeheader()
 for row in ledger['factors']:writer.writerow({field:row[field] for field in fields})
print(json.dumps({'summary':ledger['summary'],'latest_evidence':ledger['latest_evidence']},ensure_ascii=False))
