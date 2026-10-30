#!/usr/bin/env python3
"""Read-only project inventory; never equates source presence with functional acceptance."""
from pathlib import Path
import json,hashlib,re,subprocess,shutil
R=Path(__file__).resolve().parents[1]
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def json_file(p):
 try:return json.loads(p.read_text(encoding='utf-8'))
 except (ValueError,OSError):return None
routes=json_file(R/'config/routes.json'); factors=json_file(R/'config/factors.json')
service_files=list((R/'src/ServiceWorkbench').glob('*.php'))
migrations=sorted((R/'sql').glob('[0-9][0-9][0-9]_*.sql'))
versions=sorted((R/'verification').glob('v[0-9]*'))
php=list(R.rglob('*.php'))
files=list(R.rglob('*'))
referenced=set()
for p in files:
 if p.is_file() and p.suffix in {'.php','.py','.md','.json','.sh','.cmd'} and p.stat().st_size<2000000 and 'verification/' not in str(p.relative_to(R)).replace('\\','/'):
  try: referenced.update(re.findall(r'verification/(v\d+)',p.read_text(encoding='utf-8',errors='replace')))
  except OSError:pass
out={'version':'v433','scope':'static read-only inventory','production_ready':False,
 'routes':{'type':type(routes).__name__,'count':len(routes) if isinstance(routes,(list,dict)) else None},
 'factors':{'count':len(factors) if isinstance(factors,list) else None,'registry_sha256':digest(R/'config/factors.json')},
 'migrations':{'count':len(migrations),'names':[p.name for p in migrations],'sha256':{p.name:digest(p) for p in migrations}},
 'php_files':len(php),'service_workbench_php_files':len(service_files),
 'historical_verification':{'count':len(versions),'referenced_version_folders':sorted(referenced),'policy':'Preserve all history in source archive; only consider a separate clean release after dependency and artifact review'},
 'required_external_gates':['PHP DOM/mbstring/PDO MySQL','35/35 positive service scenarios','MySQL migrations and rollback','wallet concurrent transaction tests','HTTP/RBAC/CSRF multi-tenant tests','browser EN/RU/UA and responsive','PDF export','external provider sandbox tests (after approval)']}
outdir=R/'verification/v433';outdir.mkdir(parents=True,exist_ok=True)
(outdir/'inventory.json').write_text(json.dumps(out,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'routes':out['routes'],'factors':out['factors']['count'],'migrations':len(migrations),'php':len(php),'historical_verification':len(versions)},ensure_ascii=False))
