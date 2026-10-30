#!/usr/bin/env python3
import json
from pathlib import Path
root=Path(__file__).resolve().parents[1]
def load(p):return json.loads((root/p).read_text())
s=load('config/services.json'); t=load('config/service_traceability_v36.json'); c=load('config/feature_landing_coverage_v36.json'); routes=load('config/routes.json')
assert len(s)==35 and len(t)==35
assert len({x['id'] for x in s})==35
assert {x['id'] for x in s}=={x['service_id'] for x in t}
assert len({x['slug'] for x in c})==len(c)
assert {x['service_id'] for x in t}==set().union(*(set(x['services']) for x in c))
assert all(x['result_status']=='PLANNED' and x['verification']=='NOT_IMPLEMENTED' for x in t)
assert all(x['public_url'].startswith('/{lang}/features/') and x['output_schema'] and x['cost_fields'] for x in t)
assert any(r.get('id')=='feature_landing' and r.get('path')=='/{lang}/features/{slug}' for r in routes) or any(r.get('controller')=='FeatureLanding' and r.get('path','').startswith('/{lang}/features/') for r in routes)
assert all(x['languages']==['en','ua','ru'] for x in c)
print('PASS: 35 services mapped uniquely; landing coverage, route, language and cost contract checked')
