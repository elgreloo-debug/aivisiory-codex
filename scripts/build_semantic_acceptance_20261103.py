#!/usr/bin/env python3
"""Inventory executed bounded evidence; never infer implementation from a catalog row."""
from pathlib import Path
import json,csv,hashlib
root=Path(__file__).resolve().parents[1];out=root/'verification/semantic-acceptance-2026-11-03'
def read(name):return json.loads((out/name).read_text())
old=read('factor-oracles.json')['factors'];added=set(read('imported-factors.json')['additional_factor_observation_ids']);covered=set(old)|added
services=read('services-semantic.json')['services'];persist=read('services-persistence.json')['services'];gates=read('gates.json');assert all(x['exit_code']==0 for x in gates)
assert len(covered)==75 and len(added-set(old))==17
specs={
 'H25':('ga4','Explicit converted_sessions / sessions; unknown if any row lacks converted_sessions or sessions=0'),
 'H27':('ga4','SUM signed revenue_cents / SUM sessions in supplied currency minor units; zero denominator unknown'),
 'H31':('ga4','SUM signed supplied revenue_cents; empty import unknown'),
 'O13':('ga4','Signed supplied revenue by declared currency and period; no accounting reconciliation'),
 'O11':('ga4','URL groups with exact fractional event sum; landing-page assessment requires declared landingPage or landingPagePlusQueryString dimension'),
 'F01':('backlinks','Count validated unique source-target pairs and supplied nofollow flags; no authority/quality score'),
 'F02':('backlinks','Count distinct lowercase source hostnames; subdomains remain separate, not registrable-domain aggregation'),
 'F05':('backlinks','Case/whitespace-normalized anchor frequency including explicit empty anchors; no relevance/naturalness verdict'),
 'J15':('keyword_recommendations','Per-keyword supplied volume;0 observed, missing null; no invented period/locale/provider'),
 'J18':('keyword_recommendations','Per-keyword supplied0..100 difficulty; missing null; provider methodology remains unverified'),
 'G20':('ai_mentions','Literal Unicode-boundary entity matches / supplied answer count; no population visibility inference'),
 'G21':('ai_mentions','Count unique supplied citation URLs per answer and responses containing citations; not brand-specific and not independently fetched'),
 'B26':('cannibalization','Review candidate when same query/date/device/country has multiple URLs; not proof of ranking harm'),
 'E12':('cannibalization','Same-context imported query overlap; cross-date changes alone excluded'),
 'P07':('cannibalization','Imported overlap candidates, not a canonical-target or merge instruction'),
 'P01':('ctr_opportunities','Fixed supplied-data heuristic:impressions>=100,position<=10,CTR<.03; no forecast'),
 'P02':('ranking_opportunities','Fixed supplied-data heuristic:impressions>=50 and position in[4,20]; no forecast'),
 'I01':('mobile','content_width>viewport_width for one supplied rendered measurement; not full mobile rendering/usability'),
}
factors=[]
for row in json.loads((root/'config/factors.json').read_text()):
 fid=row['ID'];proof=[]
 if fid in old:proof.append('tests/factor_oracles_20261103.php')
 if fid in added:proof.append('tests/imported_factor_measurements.php')
 factors.append({'factor_id':fid,'name':row['Factor'],'category':row['Category'],'fully_accepted':False,'independent_bounded_calculation':'PASS' if fid in covered else 'NOT_PROVEN','source_authenticity':'NOT_ACCEPTED','complete_meaning':'NOT_ACCEPTED','independent_test_paths':proof,'additional_algorithm_contract':specs[fid][1] if fid in specs else None,'html_pdf_bounded_chain':'PASS' if fid in added else 'NOT_PROVEN_BY_THIS_INCREMENT','production_e2e':'NOT_ACCEPTED','remaining':'Full factor-specific source/meaning/algorithm/counterexample and evidence→recommendation→UI→PDF→reanalysis acceptance'})
for sid in services:
 assert sid in persist
 services[sid]['persistence_evidence']='services-persistence.json#'+sid
 services[sid]['complete_service_acceptance']='NOT_ACCEPTED'
 services[sid]['remaining_external']='Real permitted sources when required; deferred under user instruction'
summary={'fully_accepted_services':0,'services_with_independent_bounded_contracts':len(services),'fully_accepted_factors':0,'factors_with_independent_bounded_calculations':len(covered),'factors_without_independent_calculation_proof':349-len(covered),'new_unique_factor_ids':len(added-set(old)),'additional_observation_contracts':len(added),'unknown_source_safety_test_ids':349,'production':'NO-GO'}
manifest={'scope':'Local supplied-data acceptance progress; unknown-source tests are not factor implementations or full acceptance','summary':summary,'services':services,'factors':factors,'source_specifications':specs,'evidence_hashes':{name:hashlib.sha256((out/name).read_bytes()).hexdigest() for name in ['services-semantic.json','services-persistence.json','factor-oracles.json','imported-factors.json','gates.json']}}
(out/'acceptance-ledger.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n')
with (out/'factors-349-current.csv').open('w',newline='') as f:
 writer=csv.DictWriter(f,fieldnames=['factor_id','name','fully_accepted','independent_bounded_calculation','source_authenticity','complete_meaning','html_pdf_bounded_chain','production_e2e','remaining']);writer.writeheader()
 for row in factors:writer.writerow({k:row[k] for k in writer.fieldnames})
with (out/'services-35-current.csv').open('w',newline='') as f:
 writer=csv.DictWriter(f,fieldnames=['service_id','fully_accepted','independent_expectations','counterexample','empty','repeat','size_limit','persistence','complete_service_acceptance','remaining']);writer.writeheader()
 for sid,row in services.items():writer.writerow({'service_id':sid,**{k:row[k] for k in writer.fieldnames if k in row},'persistence':'PASS'})
print(json.dumps(summary,ensure_ascii=False))
