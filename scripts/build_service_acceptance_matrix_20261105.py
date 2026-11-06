"""Expand the 35-service acceptance plan; planning rows never imply executed acceptance."""
from pathlib import Path
import json,argparse,hashlib
from proof_output_guard import output_directory
ROOT=Path(__file__).resolve().parents[1]
GATES={
 'complete_specification':['Enumerate current supplied-data branches and explicitly unsupported outcomes','Define units, period, scope, provenance, uncertainty and method version'],
 'all_branch_oracles':['Independent admissible input and exact expected output for each branch','Controlled counterexample and repair; distinguish missing, null and zero'],
 'invalid_empty_boundary':['Empty object/list, missing field, null, wrong scalar type and malformed UTF-8','Zero, exact minimum/maximum and one past each declared boundary','Duplicate rows, contradictory evidence and hostile markup'],
 'row_size_time_limits':['Input bytes at/beyond budget; row count at/beyond branch limit','Measured peak memory, bounded output and timeout behavior'],
 'repeat_cancel_retry':['Deterministic comparable replay; immutable saved report','Same request key replay and changed-input conflict','Worker loss, cancel/retry race and uncertain running recovery'],
 'recommendation_chain':['Evidence source/hash/time -> justified recommendation -> UI/CSV/PDF','Controlled repair -> comparable reanalysis; no fabricated benefit'],
 'persistence_and_access':['Save/read/list/replay; other user, project, tenant and revoked access','Concurrent save and lifecycle legal-hold interactions'],
 'browser_all_locales':['EN/RU/UA: real submit, saved result, error, empty, loading, offline','Mobile viewport; Chromium, Firefox and Safari separately'],
 'visual_pdf_and_reading_order':['All locales: long tables, page breaks, Unicode, units and missing values','Inspect rendered pages, overlap, clipping and logical reading order'],
 'accessibility_and_pdfua':['Keyboard, focus, labels, contrast, validation and screen reader','Tagged structure, machine PDF/UA and separate manual semantics review'],
}
def build(root):
 registry=json.loads((root/'config/services.json').read_text());contracts={x['service_id']:x for x in json.loads((root/'config/service_io_contracts_v511.json').read_text())};fixture=json.loads((root/'tests/fixtures/semantic_acceptance_20261103/services.json').read_text());rows=[]
 assert len(registry)==35 and {x['id'] for x in registry}==set(fixture['cases'])
 for service in registry:
  sid=service['id'];schema=contracts[sid]['workspace_data_schema'];branches=schema.get('oneOf',[schema]);branches=[{'id':f'{sid}/branch-{n+1}','properties':b.get('properties',{}),'required':b.get('required',[]),'specification_status':'DRAFT_REQUIRES_RUNTIME_REVIEW'} for n,b in enumerate(branches)]
  if sid=='technical_seo':branches.append({'id':sid+'/site-graph','properties':{'site_graph':{'type':'object','max_pages':5000,'max_edges':50000}},'required':['site_graph'],'specification_status':'BOUNDED_IMPLEMENTED','contract':'docs/SITE_GRAPH_CONTRACT_2026_11_05_RU.md'})
  interfaces=[{'id':sid+'/large-dataset-local','contract':'docs/LARGE_DATASET_CONTRACT_2026_11_06_RU.md','scope':'Separate local CLI/HTTP workflow; no million-row browser upload acceptance'}] if sid in ['gsc','ga4'] else []
  rows.append({'service_id':sid,'branches':branches,'additional_interfaces':interfaces,'independent_baseline_fixture':'tests/fixtures/semantic_acceptance_20261103/services.json#cases.'+sid,'criteria':[{'id':sid+'/'+gate,'gate':gate,'requirements':requirements,'applicable_branches':[b['id'] for b in branches],'applicable_interfaces':[i['id'] for i in interfaces],'status':'OPEN','full_local_gate_accepted':False} for gate,requirements in GATES.items()],'fully_accepted':False})
 return {'schema':'service-acceptance-matrix-20261105','scope':'Full criterion plan; old static branch metadata is a draft, not exhaustive runtime proof. Each OPEN criterion needs branch-specific evidence and independent review.','services':rows,'summary':{'services':35,'criteria':350,'branches':sum(len(r['branches']) for r in rows),'additional_interfaces':sum(len(r['additional_interfaces']) for r in rows),'full_local_criteria_accepted':0},'sha256':{p:hashlib.sha256((root/p).read_bytes()).hexdigest() for p in ['config/services.json','config/service_io_contracts_v511.json','tests/fixtures/semantic_acceptance_20261103/services.json']}}
if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--out',required=True);a=p.parse_args();out=output_directory(ROOT,a.out)
 if any(out.iterdir()):raise SystemExit('REFUSE_EXISTING_MATRIX')
 result=build(ROOT);(out/'matrix.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n');print(json.dumps(result['summary']))
