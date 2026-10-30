from pathlib import Path
import json
root=Path(__file__).resolve().parents[1]
s=json.loads((root/'config/services.json').read_text()); c=json.loads((root/'config/service_execution_contracts_v42.json').read_text()); routes=json.loads((root/'config/routes.json').read_text()); pages=json.loads((root/'content/public/pages.json').read_text())
assert len(s)==len(c)==35
assert len({x['id'] for x in c})==35
route_paths={r['path'] for r in routes}
for x in c:
 assert x['public_url'].startswith('/{lang}/features/'), x['id']
 assert x['request']['required'] and x['response']['required']
 assert x['security']['require_project_access'] and x['security']['do_not_fabricate_metrics']
 assert x['response']['common_required'] and x['execution']['providers']
 assert x['implementation']=='PLANNED'
for page, langs in pages.items():
 assert all(l in langs for l in ('ru','ua','en')), page
missing=sorted({x['public_url'] for x in c if x['public_url'] not in route_paths})
(root/'docs/UNREGISTERED_LANDING_ROUTES_v42.json').write_text(json.dumps(missing,ensure_ascii=False,indent=2)+chr(10))
assert not missing, f'Unregistered feature routes: {missing}'
print('PASS: 35 unique service contracts, tenant rules, three-language page keys, zero missing landing routes')
