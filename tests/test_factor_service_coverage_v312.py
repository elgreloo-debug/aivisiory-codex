import importlib.util
import json
from pathlib import Path
p=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('coverage',p/'scripts/audit_factor_service_coverage_v312.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
b=json.loads((p/'verification/v307/implementation_backlog.json').read_text())
s=(p/'src/Seo/FactorEvidence.php').read_text()
r=m.build(b,s)
assert r['totals']['canonical_factors']==349
assert r['totals']['canonical_services']==35
assert r['totals']['factors_with_local_html_evidence']==28
assert len(r['factors'])==349 and len(r['services'])==35
assert all(not f['certified'] for f in r['factors'])
assert all(not f['certified'] for f in r['services'])
try:
 m.build(b,s+"\n$add('A10', 'OBSERVED', [], '');")
 raise AssertionError('duplicate accepted')
except ValueError as e: assert 'DUPLICATE' in str(e)
try:
 m.build(b,s+"\n$add('Z99', 'OBSERVED', [], '');")
 raise AssertionError('unknown accepted')
except ValueError as e: assert 'UNKNOWN_EVIDENCE_ID' in str(e)
print('PASS coverage audit v312')
