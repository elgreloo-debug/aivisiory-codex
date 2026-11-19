"""Validate pilot evidence links against immutable full criteria,without promoting gates."""
import hashlib,json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
def verify():
 overlay=json.loads((ROOT/'config/local_acceptance_overlay_20261116.json').read_text())
 baseline=ROOT/overlay['baseline']
 if not baseline.is_file():\n  raise RuntimeError(f'BLOCKED_MISSING_IMMUTABLE_BASELINE: {overlay["baseline"]}; expected_sha256={overlay["baseline_sha256"]}; do not fabricate evidence')\n actual_hash=hashlib.sha256(baseline.read_bytes()).hexdigest()\n if actual_hash!=overlay['baseline_sha256']:\n  raise RuntimeError(f'BLOCKED_BASELINE_HASH_MISMATCH: {overlay["baseline"]}; expected_sha256={overlay["baseline_sha256"]}; actual_sha256={actual_hash}')
 criteria={row['id']:row for row in json.loads(baseline.read_text())['criteria']}
 selected={key:row for key,row in overlay['overrides'].items() if key.startswith(('service:decline_detection:','factor:P05:'))}
 assert len(selected)==14
 for key,row in selected.items():
  assert key in criteria and criteria[key]['status']=='OPEN'
  assert row['status']=='OPEN'
  assert row['local_evidence_scope'].strip() and row['remaining_full_gate'].strip()
  refs=row['evidence'].split('; ')
  assert refs and len(refs)==len(set(refs))
  for ref in refs:assert (ROOT/ref).is_file(),ref
 assert overlay['pilot_traceability_review']['full_gate_promotions']==0
 return {'status':'PASS','criteria':14,'baseline_hash':'MATCH','full_gate_promotions':0,'scope':'Evidence mapping only,not renewed runtime tests or full acceptance'}
if __name__=='__main__':print(json.dumps(verify()))
