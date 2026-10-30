#!/usr/bin/env python3
"""Fail-closed Work handoff: runs safe local checks; never calls network, MySQL or APIs."""
import subprocess, shutil, json, hashlib, re, sys
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'verification/v430'; OUT.mkdir(parents=True,exist_ok=True)
def cmd(argv,timeout=180):
 try:
  p=subprocess.run(argv,cwd=ROOT,text=True,capture_output=True,timeout=timeout)
  return {'status':'PASS' if p.returncode==0 else 'FAIL','exit_code':p.returncode,'stdout_tail':p.stdout[-1200:],'stderr_tail':p.stderr[-800:]}
 except (OSError,subprocess.TimeoutExpired) as e: return {'status':'BLOCKED','reason':str(e)}
php=shutil.which('php'); checks={}
checks['php_runtime']=cmd([php,'-v']) if php else {'status':'BLOCKED','reason':'PHP not installed'}
if php:
 mods=cmd([php,'-m']); available={line.strip().lower() for line in mods.get('stdout_tail','').splitlines()}
 missing=sorted({'dom','mbstring','pdo_mysql'}-available)
 checks['extensions']={'status':'PASS' if not missing else 'BLOCKED','missing':missing}
 for key,path in [('regressions','tests/test_release_gates_v423.php'),('service_pipeline','tests/test_service_pipeline_v422.php'),('factor_matrix','tests/test_factor_matrix_integrity_v410.php'),('seo_international','tests/test_international_factor_integrity_v425.php'),('migration_plan','scripts/migrate.php')]:
  argv=[php,path]+(['--plan'] if key=='migration_plan' else [])
  if not (ROOT/path).exists(): checks[key]={'status':'BLOCKED','reason':'test file not present'}
  else: checks[key]=cmd(argv)
 errors=[]; count=0
 for path in sorted(ROOT.rglob('*.php')):
  count+=1; result=cmd([php,'-l',str(path)],timeout=15)
  if result['status']!='PASS':errors.append({'file':str(path.relative_to(ROOT)),'result':result})
 checks['php_lint']={'status':'PASS' if not errors else 'FAIL','count':count,'errors':errors[:15]}
else:
 for key in ('extensions','regressions','service_pipeline','factor_matrix','seo_international','migration_plan','php_lint'):checks[key]={'status':'BLOCKED','reason':'PHP not installed'}
migrations=sorted((ROOT/'sql').glob('[0-9][0-9][0-9]_*.sql'))
checks['migration_manifest']={'status':'PASS' if len(migrations)==34 and len({x.name[:3] for x in migrations})==34 else 'FAIL','files':len(migrations),'sha256':{x.name:hashlib.sha256(x.read_bytes()).hexdigest() for x in migrations}}
# Historical verification folders are retained as evidence, not safe to delete blindly.
old=sorted(p.name for p in (ROOT/'verification').iterdir() if p.is_dir() and re.fullmatch(r'v\d+',p.name))
checks['historical_artifacts']={'status':'REVIEW','count':len(old),'policy':'Do not remove without reference/dependency review'}
for key,reason in {'mysql_integration':'Requires disposable MySQL and PDO MySQL','wallet_concurrency':'Requires SQL transactions and parallel workers','http_browser':'Requires HTTP server and browser','pdf_export':'Requires live app and PDF parser','factor_coverage':'349 catalog entries do not mean 349 verified measurements','v813_baseline':'Approved original HTML must be compared to trusted baseline','api_integration':'Explicitly deferred until local acceptance'}.items():checks[key]={'status':'DEFERRED' if key=='api_integration' else 'NOT_RUN','reason':reason}
# Strictly distinguish completed checks from unexecuted integration gates.
blocking=[k for k,v in checks.items() if v['status']!='PASS' and v['status']!='REVIEW']
report={'version':'v430','production_ready':False,'scope':'offline only; no external APIs, MySQL or HTTP calls','checks':checks,'blocking_gates':blocking}
(OUT/'acceptance.json').write_text(json.dumps(report,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
print(json.dumps({'statuses':{k:v['status'] for k,v in checks.items()},'php_files':checks['php_lint'].get('count'),'missing_extensions':checks['extensions'].get('missing'),'blocking_gates':blocking,'production_ready':False},indent=2,ensure_ascii=False))
sys.exit(1 if any(v['status']=='FAIL' for v in checks.values()) else 0)
