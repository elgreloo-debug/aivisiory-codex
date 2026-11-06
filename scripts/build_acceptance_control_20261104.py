"""Expose every local gate separately from deferred external acceptance; never promote legacy claims."""
from pathlib import Path
import csv,hashlib,json,argparse,re
from proof_freshness import scoped_revalidation
from acceptance_claims import apply_claims
root=Path(__file__).resolve().parents[1]
parser=argparse.ArgumentParser();parser.add_argument('--out',default='verification/acceptance-control-2026-11-04');parser.add_argument('--date',default='2026-11-04');args=parser.parse_args()
assert re.fullmatch(r'\d{4}-\d{2}-\d{2}',args.date), 'INVALID_SNAPSHOT_DATE'
if not re.fullmatch(r'verification/[a-zA-Z0-9_-]+',args.out):raise SystemExit('INVALID_OUTPUT_PATH')
out=root/args.out
if (out/'ledger.json').exists():raise SystemExit('REFUSE_EXISTING_ACCEPTANCE_SNAPSHOT')
out.mkdir(parents=True,exist_ok=True)
base_path=root/'verification/service-boundaries-2026-11-04/acceptance-ledger.json'
base=json.loads(base_path.read_text());catalog=json.loads((root/'config/factors.json').read_text())
assert len(base['services'])==35 and len(base['factors'])==349
ids=[row['factor_id'] for row in base['factors']];assert len(set(ids))==349 and set(ids)=={row['ID'] for row in catalog}
stages={
 'conversion-boundaries':['conversion_opportunities'],
 'conversion-quality':['conversion_opportunities'],
 'opportunity-periods':['ctr_opportunities','ranking_opportunities'],
 'opportunity-quality':['ctr_opportunities','ranking_opportunities'],
 'analytics-acceptance':['gsc','gsc_queries','ga4'],
 'analytics-imports':['gsc','gsc_queries','ga4'],
 'analytics-browser':['gsc','ga4'],
 'keyword-gap-acceptance':['keyword_research','keyword_recommendations','competitor_analysis','content_gaps'],
 'attribution-mentions':['revenue_attribution','ai_mentions'],
 'series-acceptance':['decline_detection','growth_opportunities','action_plan','post_fix_impact'],
 'monitoring-acceptance':['monitoring'],
 'report-detail-acceptance':['ai_mentions','growth_opportunities','rank_tracking'],
 'accessibility-forms':list(base['services']),
 'commerce-factors':['schema'],
 'disk-cleanup':['schema'],
 'unicode-pdf':list(base['services']),
 'html-factors':['page_seo','schema'],
 'dataset-comparison':['history','gsc','gsc_queries','ga4'],
 'acceptance-refresh':['page_seo','schema'],
 'audit-fixes':list(base['services']),
 'site-graph':['technical_seo','page_seo','schema'],
 'large-datasets':['gsc','ga4','technical_seo','page_seo','schema'],
}
receipts={}
for stage,services in stages.items():
 path=root/(f'verification/{stage}-2026-11-05/receipt.json' if stage in ['disk-cleanup','unicode-pdf','html-factors','dataset-comparison','acceptance-refresh','audit-fixes','site-graph','large-datasets'] else f'verification/{stage}-2026-11-04/receipt.json')
 if not path.exists():continue
 data=json.loads(path.read_text());assert data.get('status')=='PASS',(stage,'failed receipt')
 hashes=next((data[k] for k in ['sha256','source_sha256','evidence_hashes'] if isinstance(data.get(k),dict)),{})
 changed=[];missing=[]
 for file,digest in hashes.items():
  target=root/file
  if not target.is_file():missing.append(file)
  elif hashlib.sha256(target.read_bytes()).hexdigest()!=digest:changed.append(file)
 receipts[stage]={'path':str(path.relative_to(root)),'services':services,'recorded_status':'PASS','hashed_files':len(hashes),'changed_since_run':changed,'missing_since_run':missing,'snapshot_matches':not changed and not missing if hashes else None}
for stage,info in receipts.items():
 proof=json.loads((root/info['path']).read_text())
 amendment=scoped_revalidation(root,info['path'],proof,info['changed_since_run'],info['missing_since_run'],'verification/dataset-comparison-2026-11-05/receipt.json')
 info['scoped_revalidation']=amendment
 info['effective_snapshot_matches']=info['snapshot_matches'] is True or amendment is not None
local_gates=['complete_specification','all_branch_oracles','invalid_empty_boundary','row_size_time_limits','repeat_cancel_retry','recommendation_chain','persistence_and_access','browser_all_locales','visual_pdf_and_reading_order','accessibility_and_pdfua']
shared_gates={}
for stage in ['report-detail-acceptance','accessibility-forms','commerce-factors','disk-cleanup','unicode-pdf','html-factors','dataset-comparison','acceptance-refresh','audit-fixes','site-graph','large-datasets']:
 path=root/(f'verification/{stage}-2026-11-05/receipt.json' if stage in ['disk-cleanup','unicode-pdf','html-factors','dataset-comparison','acceptance-refresh','audit-fixes','site-graph','large-datasets'] else f'verification/{stage}-2026-11-04/receipt.json')
 if path.exists():
  data=json.loads(path.read_text())
  assert data['status']=='PASS'
  for key,value in data.get('bounded_gates',{}).items():
   shared_gates[key]={'status':value,'current_status':value if receipts.get(stage,{}).get('effective_snapshot_matches') else 'REVIEW_REQUIRED','receipt':str(path.relative_to(root)),'full_acceptance':False}
services=[]
for service,old in base['services'].items():
 linked=[v['path'] for v in receipts.values() if service in v['services']]
 services.append({'service_id':service,'local_accepted':False,'full_accepted':False,'bounded_claims_from_previous_ledger':{k:v for k,v in old.items() if k in ['independent_expectations','counterexample','empty','repeat','secret_rejection','size_limit','html_pdf_locales']},'local_gates':{gate:'NOT_FULLY_ACCEPTED' for gate in local_gates},'external_gate':'DEFERRED_IF_REQUIRED_NOT_A_LOCAL_BLOCKER','bounded_independent_expectations':old.get('independent_expectations','NOT_PROVEN'),'bounded_counterexamples':old.get('counterexample','NOT_PROVEN'),'latest_receipts':'; '.join(linked),'open_local_gates':'; '.join(local_gates),'evidence':[str(base_path.relative_to(root))+'#services.'+service]+linked,'next_action':'Finish and independently review the full local gate matrix; external checks are not the reason local gates remain open.'})
additional_proofs={};stale_proofs=[]
for stage in ['commerce-factors','html-factors','acceptance-refresh','site-graph','large-datasets']:
 info=receipts.get(stage)
 if not info:continue
 proof=json.loads((root/info['path']).read_text());assert proof['status']=='PASS'
 proof_ids=proof.get('bounded_factor_ids',[]);assert len(proof_ids)==len(set(proof_ids)) and set(proof_ids)<=set(ids)
 if not info['effective_snapshot_matches']:
  stale_proofs.append((stage,set(proof_ids)));continue
 for id in proof_ids:
  paths=proof.get('test_paths_by_factor',{}).get(id,proof.get('independent_test_paths',[]));assert paths,(stage,id,'missing oracle')
  additional_proofs[id]=list(dict.fromkeys(additional_proofs.get(id,[])+paths))
for stage,old_ids in stale_proofs:
 assert old_ids<=set(additional_proofs),(stage,'Stale bounded proofs require scoped revalidation, never automatic promotion')
factors=[]
for old in base['factors']:
 paths=list(dict.fromkeys(old['independent_test_paths']+additional_proofs.get(old['factor_id'],[])));assert all((root/p).is_file() for p in paths),(old['factor_id'],'missing independent test')
 bounded=old['independent_bounded_calculation']=='PASS' or old['factor_id'] in additional_proofs
 factors.append({'factor_id':old['factor_id'],'name':old['name'],'category':old['category'],'local_accepted':False,'full_accepted':False,'independent_bounded_calculation':'BOUNDED_PASS' if bounded else 'NOT_PROVEN','specification':'NOT_FULLY_ACCEPTED','source_contract':'NOT_FULLY_ACCEPTED','algorithm_and_counterexamples':'BOUNDED_EVIDENCE_ONLY' if bounded else 'NOT_PROVEN','recommendation_ui_pdf_reanalysis':'NOT_FULLY_ACCEPTED','real_source_authenticity':'DEFERRED_OR_NOT_APPLICABLE_PENDING_SOURCE_CONTRACT','independent_test_paths':paths,'evidence_paths':'; '.join(paths),'additional_algorithm_contract':old.get('additional_algorithm_contract'),'next_action':'Complete specification/source contract and end-to-end proof' if bounded else 'Define meaning, admissible supplied source and algorithm; create independent fixtures/counterexamples; implement and prove chain'})
for info in receipts.values():
 proof=json.loads((root/info['path']).read_text())
 apply_claims({r['service_id']:r for r in services},{r['factor_id']:r for r in factors},proof,info['effective_snapshot_matches'])
for row in services:
 row['open_local_gates']='; '.join(k for k,v in row['local_gates'].items() if v!='PASS')
# Derive totals from the actual gate states, never from a fixed claimed counter.
for row in services:
 row['local_accepted']=all(value=='PASS' for value in row['local_gates'].values())
 row['full_accepted']=row['local_accepted'] and row['external_gate'] in ['PASS','NOT_REQUIRED']
for row in factors:
 row['local_accepted']=all(row[key]=='PASS' for key in ['specification','source_contract','algorithm_and_counterexamples','recommendation_ui_pdf_reanalysis'])
 row['full_accepted']=row['local_accepted'] and row['real_source_authenticity'] in ['PASS','NOT_REQUIRED']
summary={'date':args.date,'services':35,'factors':349,'local_accepted_services':sum(r['local_accepted'] for r in services),'local_accepted_factors':sum(r['local_accepted'] for r in factors),'fully_accepted_services':sum(r['full_accepted'] for r in services),'fully_accepted_factors':sum(r['full_accepted'] for r in factors),'bounded_factors':sum(f['independent_bounded_calculation']=='BOUNDED_PASS' for f in factors),'unproven_factors':sum(f['independent_bounded_calculation']=='NOT_PROVEN' for f in factors),'external_calls_authorized':False,'note':'An external gate is deferred, not PASS. Old bounded proofs are not promoted into full local acceptance. Snapshot mismatch requests scoped review, not automatic full retest.'}
assert summary['bounded_factors']+summary['unproven_factors']==349
assert summary['bounded_factors']==sum(f['independent_bounded_calculation']=='PASS' or f['factor_id'] in additional_proofs for f in base['factors'])
ledger={'shared_bounded_gates':shared_gates,'summary':summary,'base_ledger_sha256':hashlib.sha256(base_path.read_bytes()).hexdigest(),'receipt_snapshots':receipts,'services':services,'factors':factors}
(out/'ledger.json').write_text(json.dumps(ledger,ensure_ascii=False,indent=2)+'\n')
for name,rows,fields in [('services-35.csv',services,['service_id','local_accepted','full_accepted','bounded_independent_expectations','bounded_counterexamples','open_local_gates','latest_receipts','external_gate','next_action']),('factors-349.csv',factors,['factor_id','name','category','local_accepted','full_accepted','independent_bounded_calculation','specification','source_contract','algorithm_and_counterexamples','recommendation_ui_pdf_reanalysis','real_source_authenticity','evidence_paths','next_action'])]:
 with (out/name).open('w',newline='') as f:
  writer=csv.DictWriter(f,fieldnames=fields);writer.writeheader();writer.writerows({k:r[k] for k in fields} for r in rows)
(out/'summary.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2)+'\n')
print(json.dumps(summary,ensure_ascii=False))
