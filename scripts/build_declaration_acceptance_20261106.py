"""Append two proved bounded factors to r17; retain all historical/full acceptance limits."""
from pathlib import Path
import argparse,csv,hashlib,json
root=Path(__file__).resolve().parents[1]
p=argparse.ArgumentParser(description=__doc__);p.add_argument('--out',default='verification/acceptance-control-2026-11-06-r19');p.add_argument('--receipt',default='verification/declarations-final-2026-11-06/receipt.json');args=p.parse_args()
out=(root/args.out).resolve()
if not out.is_relative_to(root/'verification') or out.exists():raise SystemExit('NEW_VERIFICATION_DIRECTORY_REQUIRED')
base=root/'verification/acceptance-control-2026-11-06-r17/ledger.json';receipt=(root/args.receipt).resolve();assert receipt.is_relative_to(root/'verification');proof=json.loads(receipt.read_text())
assert proof['status']=='PASS' and set(proof['bounded_factor_ids'])=={'A31','A35'}
for path,digest in proof['sha256'].items():
 f=(root/path).resolve();assert f.is_relative_to(root) and hashlib.sha256(f.read_bytes()).hexdigest()==digest,path
ledger=json.loads(base.read_text());assert len(ledger['factors'])==349 and len(ledger['services'])==35
for row in ledger['factors']:
 if row['factor_id'] not in proof['bounded_factor_ids']:continue
 assert row['independent_bounded_calculation']=='NOT_PROVEN'
 row.update(independent_bounded_calculation='BOUNDED_PASS',algorithm_and_counterexamples='BOUNDED_EVIDENCE_ONLY',next_action='Complete broader source coverage and full semantic acceptance; static head declarations only.',additional_algorithm_contract='docs/DECLARATION_FACTORS_2026_11_06_RU.md')
 row['independent_test_paths']=proof['independent_test_paths'];row['evidence_paths']='; '.join(proof['independent_test_paths']);row['bounded_scope']='SUPPLIED_STATIC_HEAD_ONLY';row['increment_receipt']=str(receipt.relative_to(root))
assert not any(x['local_accepted'] or x['full_accepted'] for x in ledger['factors']+ledger['services'])
summary=ledger['summary'];summary.update(bounded_factors=sum(x['independent_bounded_calculation']=='BOUNDED_PASS' for x in ledger['factors']),unproven_factors=sum(x['independent_bounded_calculation']=='NOT_PROVEN' for x in ledger['factors']),note='Union of r17 bounded baseline with two new independent HTML-only proofs. Prior stages are not represented as a new full regression. Full acceptance remains zero.')
assert summary['bounded_factors']==142 and summary['unproven_factors']==207
ledger['increment']={'base':str(base.relative_to(root)),'base_sha256':hashlib.sha256(base.read_bytes()).hexdigest(),'receipt':str(receipt.relative_to(root)),'receipt_sha256':hashlib.sha256(receipt.read_bytes()).hexdigest(),'new_bounded_factors':['A31','A35'],'prior_proof_reuse':'Original snapshots retained. Eight targeted compatibility scenarios passed; unchanged source calculations reused. Review receipt_snapshots when their source scope changes.'}
out.mkdir();(out/'ledger.json').write_text(json.dumps(ledger,ensure_ascii=False,indent=2)+'\n');(out/'summary.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2)+'\n')
for name,rows in [('factors-349.csv',ledger['factors']),('services-35.csv',ledger['services'])]:
 with (out/name).open('w',newline='') as f:
  fields=list(dict.fromkeys(k for row in rows for k in row if k not in ['local_gates','criterion_evidence']))
  writer=csv.DictWriter(f,fieldnames=fields,extrasaction='ignore');writer.writeheader();writer.writerows(rows)
print(json.dumps(summary))
