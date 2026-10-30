from pathlib import Path
import json
root=Path(__file__).resolve().parents[1]
routes=json.loads((root/'config/routes.json').read_text())
contracts=json.loads((root/'config/service_execution_contracts_v42.json').read_text())
landings=json.loads((root/'config/feature_landing_coverage_v36.json').read_text())
paths=[r['path'] for r in routes]
assert len(paths)==len(set(paths)), 'Duplicate route path'
ids=[r['id'] for r in routes]
assert len(ids)==len(set(ids)), 'Duplicate route id'
for p in {c['public_url'] for c in contracts}|{l['url'] for l in landings}:
 matches=[r for r in routes if r['path']==p]
 assert len(matches)==1, f'Missing/ambiguous route {p}'
 r=matches[0]
 assert (r['zone'],r['permission'],r['controller'],r['seo'])==('public','anonymous','FeatureLanding',True),p
for r in routes:
 if r['zone'] in ('operations','customer'):
  assert r['permission']!='anonymous',r['id']
print(f'PASS: {len(routes)} unique routes; all service contracts and feature landings registered; protected routes retained')
