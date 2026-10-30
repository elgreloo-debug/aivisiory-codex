#!/usr/bin/env python3
"""Read-only release audit. PASS never means runtime/browser/MySQL verification."""
from pathlib import Path
import json, re, sys
root=Path(__file__).resolve().parents[1]
routes=json.loads((root/'config/routes.json').read_text())
services=json.loads((root/'config/services.json').read_text())
factors=json.loads((root/'config/factors.json').read_text())
checks={}; findings=[]
def check(name,ok,details=None):
 checks[name]={'status':'PASS' if ok else 'FAIL','details':details}
 if not ok:findings.append(name)
check('route_ids_unique',len({r.get('id') for r in routes})==len(routes),len(routes))
check('route_paths_unique_per_zone',len({(r.get('zone'),r.get('path')) for r in routes})==len(routes))
check('route_metadata_complete',all(isinstance(r.get('id'),str) and isinstance(r.get('path'),str) and r['path'].startswith('/') and isinstance(r.get('permission'),str) and r.get('zone') in ('public','customer','operations','auth','platform') for r in routes),sorted({r.get('zone') for r in routes}))
check('service_ids_unique',len(services)==35 and len({s.get('id') for s in services})==35)
check('service_titles_three_languages',all(all(isinstance(s.get('title_'+lang),str) and s['title_'+lang].strip() for lang in ('ru','en','uk')) for s in services))
check('factor_registry_349_unique',len(factors)==349 and len({f.get('ID') for f in factors})==349)
baseline_files=[str(p.relative_to(root)) for p in root.rglob('*') if p.is_file() and ('v8_13' in p.name.lower() or 'v8.13' in p.name.lower())]
checks['public_baseline_reference']={'status':'PRESENT_UNVERIFIED' if baseline_files else 'NOT_VERIFIED','details':baseline_files[:5]}
# Report environmental blockers explicitly, never as a PASS.
report={'version':'v424','scope':'static/offline only','checks':checks,'failed_checks':findings,'unverified':['DOM/mbstring dependent service positive cases','MySQL persistence and concurrency','HTTP/browser RBAC and CSRF','PDF export','PayPal and external providers','Responsive visual fidelity to V8.13'],'artifact_policy':'No destructive cleanup of historical tests or migration files without dependency validation'}
out=root/'verification/v424/offline_release_audit.json';out.parent.mkdir(parents=True,exist_ok=True);out.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'passed':sum(x['status']=='PASS' for x in checks.values()),'failed':len(findings),'failures':findings},ensure_ascii=False))
sys.exit(bool(findings))
