"""Add only the bounded A14 inventory proof to the previous immutable ledger."""
from pathlib import Path
import json,hashlib,csv
root=Path(__file__).resolve().parents[1];base=root/'verification/acceptance-control-2026-11-06-r19/ledger.json';receipt=root/'verification/url-inventory-2026-11-06/receipt.json';out=root/'verification/acceptance-control-2026-11-06-r20'
if out.exists():raise SystemExit('REFUSE_EXISTING_SNAPSHOT')
proof=json.loads(receipt.read_text());assert proof['status']=='PASS' and proof['bounded_factor_ids']==['A14']
for path,digest in proof['sha256'].items():
 p=(root/path).resolve();assert p.is_relative_to(root) and hashlib.sha256(p.read_bytes()).hexdigest()==digest,path
ledger=json.loads(base.read_text());assert len(ledger['factors'])==349 and len(ledger['services'])==35
row=next(x for x in ledger['factors'] if x['factor_id']=='A14');assert row['independent_bounded_calculation']=='NOT_PROVEN'
row.update(independent_bounded_calculation='BOUNDED_PASS',algorithm_and_counterexamples='BOUNDED_EVIDENCE_ONLY',bounded_scope='SUPPLIED_NORMALIZED_REQUEST_REFERENCE_REPETITION_ONLY',independent_test_paths=proof['independent_test_paths'],evidence_paths='; '.join(proof['independent_test_paths']),increment_receipt=str(receipt.relative_to(root)),additional_algorithm_contract='docs/URL_INVENTORY_2026_11_06_RU.md',next_action='Verify broader A14 source semantics; repeated inventory references do not establish duplicate indexed pages or duplicate content.')
assert not any(x['local_accepted'] or x['full_accepted'] for x in ledger['factors']+ledger['services'])
s=ledger['summary'];s.update(bounded_factors=sum(x['independent_bounded_calculation']=='BOUNDED_PASS' for x in ledger['factors']),unproven_factors=sum(x['independent_bounded_calculation']=='NOT_PROVEN' for x in ledger['factors']),note='Prior bounded baseline plus A14 supplied reference repetition. Not a new full regression or full factor acceptance.');assert s['bounded_factors']==143 and s['unproven_factors']==206
ledger['increment']={'base':str(base.relative_to(root)),'base_sha256':hashlib.sha256(base.read_bytes()).hexdigest(),'receipt':str(receipt.relative_to(root)),'receipt_sha256':hashlib.sha256(receipt.read_bytes()).hexdigest(),'new_bounded_factors':['A14'],'prior_proofs':'Original snapshots retained; current targeted graph/declaration regression passed. Review source freshness separately from historical bounded evidence.'}
out.mkdir()
for name,obj in [('ledger.json',ledger),('summary.json',s)]:(out/name).write_text(json.dumps(obj,ensure_ascii=False,indent=2)+'\n')
for name,rows in [('factors-349.csv',ledger['factors']),('services-35.csv',ledger['services'])]:
 with (out/name).open('w',newline='') as f:
  fields=list(dict.fromkeys(k for r in rows for k in r if k not in ['local_gates','criterion_evidence']));writer=csv.DictWriter(f,fieldnames=fields,extrasaction='ignore');writer.writeheader();writer.writerows(rows)
print(json.dumps(s))
