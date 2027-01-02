"""Inspect only explicitly indexed proofs; hash drift never upgrades acceptance."""
from pathlib import Path,PurePosixPath
import json,hashlib
ROOT=Path(__file__).resolve().parents[1]
def safe_path(name):
    p=PurePosixPath(name)
    if p.is_absolute() or '..' in p.parts:raise ValueError('UNSAFE_PROOF_PATH')
    f=ROOT/name
    if not f.resolve().is_relative_to(ROOT) or f.is_symlink():raise ValueError('UNSAFE_PROOF_PATH')
    return f

def inspect():
    config=json.loads((ROOT/'config/pilot_evidence_index_20261116.json').read_text());out=[]
    ids=set()
    for c in config['criteria']:
        if c['id'] in ids or not c.get('remaining'):raise ValueError('INCOMPLETE_CRITERION')
        ids.add(c['id']);row=dict(c)
        if not c['receipt']:row.update(state='BLOCKED_MANUAL_OR_RELEASE',runtime_drift=[],other_drift=[]);out.append(row);continue
        active_receipt=c.get('current_refresh',c['receipt']);p=safe_path(active_receipt)
        if not p.is_file():raise ValueError('MISSING_INDEXED_RECEIPT')
        proof=json.loads(p.read_text())
        status=proof.get('status','')
        if status!='PASS' and not str(status).startswith(('PASS_BOUNDED_','PASS_SCOPED_')):raise ValueError('PROOF_NOT_PASS')
        row['evaluated_receipt']=active_receipt
        hashes=proof.get('sha256',{})
        if not hashes:raise ValueError('PROOF_HASHES_REQUIRED')
        drift=[]
        for name,expected in hashes.items():
            if not isinstance(expected,str) or len(expected)!=64 or any(ch not in '0123456789abcdef' for ch in expected):raise ValueError('INVALID_PROOF_DIGEST')
            f=safe_path(name)
            if not f.is_file() or hashlib.sha256(f.read_bytes()).hexdigest()!=expected:drift.append(name)
        runtime=[f for f in drift if f.startswith(('src/','public/','infra/'))]
        artifacts=[f for f in drift if f.startswith(('verification/','tests/fixtures/'))]
        row.update(state='REVIEW_RUNTIME_DRIFT' if runtime else 'REVIEW_EVIDENCE_DRIFT' if artifacts else 'BOUNDED_PROOF_CURRENT_RUNTIME',artifact_drift=artifacts,runtime_drift=runtime,other_drift=[f for f in drift if f not in runtime],receipt_sha256=hashlib.sha256(p.read_bytes()).hexdigest(),hashed_files=len(hashes))
        out.append(row)
    return {'scope':config['scope'],'criteria':out,'full_acceptance_source':'scripts/acceptance_kpi.py','release':'NO_GO','note':'This bounded evidence index does not calculate service/factor acceptance; use scripts/acceptance_kpi.py for current counts.'}
if __name__=='__main__':print(json.dumps(inspect(),ensure_ascii=False,indent=2))
