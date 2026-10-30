#!/usr/bin/env python3
"""Offline release gate runner. Does not connect to DB, browser, providers or PayPal."""
from pathlib import Path
import subprocess, shutil, json, hashlib, re, sys
R=Path(__file__).resolve().parents[1]
O=R/'verification/v428';O.mkdir(parents=True,exist_ok=True)
def run(args, timeout=150):
 try:
  p=subprocess.run(args,cwd=R,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True,timeout=timeout)
  return {'status':'PASS' if p.returncode==0 else 'FAIL','exit_code':p.returncode,'tail':(p.stdout+'\n'+p.stderr)[-3000:]}
 except (OSError,subprocess.TimeoutExpired) as e:return {'status':'BLOCKED','reason':str(e)}
php=shutil.which('php')
checks={}
checks['php_runtime']=run([php,'-v']) if php else {'status':'BLOCKED','reason':'php missing'}
mods=run([php,'-m']) if php else {'status':'BLOCKED','reason':'php missing'}
module_names=set(x.strip().lower() for x in mods.get('tail','').splitlines())
required=['dom','mbstring','pdo_mysql']
missing=[x for x in required if x not in module_names]
checks['php_extensions']={'status':'BLOCKED' if missing else 'PASS','missing':missing}
if php:
 checks['release_regressions']=run([php,'tests/test_release_gates_v423.php'])
 checks['service_pipeline']=run([php,'tests/test_service_pipeline_v422.php'])
 checks['factor_matrix']=run([php,'tests/test_factor_matrix_integrity_v410.php'])
 checks['migration_plan']=run([php,'scripts/migrate.php','--plan'])
 php_files=sorted(R.rglob('*.php'))
 errors=[]
 for f in php_files:
  r=run([php,'-l',str(f)],timeout=10)
  if r['status']!='PASS':errors.append({'path':str(f.relative_to(R)),'result':r})
 checks['php_lint']={'status':'FAIL' if errors else 'PASS','files':len(php_files),'errors':errors[:20]}
else:
 for n in ['release_regressions','service_pipeline','factor_matrix','migration_plan','php_lint']:checks[n]={'status':'BLOCKED','reason':'php missing'}
files=sorted((R/'sql').glob('[0-9][0-9][0-9]_*.sql'))
versions=[f.name[:3] for f in files]
checks['migration_inventory']={'status':'PASS' if len(files)==34 and len(set(versions))==len(versions) else 'FAIL','count':len(files),'missing_number_slots':[f'{i:03}' for i in range(int(versions[0]),int(versions[-1])+1) if f'{i:03}' not in versions] if files else [],'sha256':{f.name:hashlib.sha256(f.read_bytes()).hexdigest() for f in files}}
# Integration gates must NEVER be marked passed by static tests.
checks['mysql_persistence']={'status':'NOT_RUN','reason':'requires disposable MySQL and PDO MySQL'}
checks['wallet_concurrency']={'status':'NOT_RUN','reason':'requires real SQL transactions and parallel workers'}
checks['http_browser']={'status':'NOT_RUN','reason':'requires HTTP server and browser'}
checks['pdf_export']={'status':'NOT_RUN','reason':'requires running application and PDF validation'}
checks['external_apis']={'status':'DEFERRED','reason':'user policy: connect only after local completion'}
report={'version':'v428','scope':'offline-only; no external APIs or database writes','checks':checks,'production_ready':False,'blocking_gates':[k for k,v in checks.items() if v['status'] in ('BLOCKED','FAIL','NOT_RUN','DEFERRED')]}
(O/'stage_gates.json').write_text(json.dumps(report,indent=2,ensure_ascii=False)+'\n')
print(json.dumps({'statuses':{k:v['status'] for k,v in checks.items()},'lint_files':checks['php_lint'].get('files'),'missing_modules':missing,'production_ready':False},ensure_ascii=False,indent=2))
sys.exit(1 if any(v['status']=='FAIL' for v in checks.values()) else 0)
