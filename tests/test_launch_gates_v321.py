import importlib.util
from pathlib import Path
import tempfile
import json

root=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('gates',root/'scripts/audit_launch_gates_v321.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
r=m.audit(root)
assert r['pass_registry_integrity'],r['errors']
assert len(r['services'])==35 and len(r['factors'])==349
assert r['release_gate']=='BLOCKED'
assert all(not s['implementation_verified'] for s in r['services'])
with tempfile.TemporaryDirectory() as d:
    p=Path(d);(p/'config').mkdir()
    services=json.loads((root/'config/services.json').read_text())
    factors=json.loads((root/'config/factors.json').read_text())
    services[1]['id']=services[0]['id']
    (p/'config/services.json').write_text(json.dumps(services))
    (p/'config/factors.json').write_text(json.dumps(factors))
    invalid=m.audit(p)
    assert not invalid['pass_registry_integrity']
    assert 'DUPLICATE_SERVICE_ID' in invalid['errors']
print('launch gates v321 PASS')
