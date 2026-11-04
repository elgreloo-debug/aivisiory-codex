#!/usr/bin/env python3
"""Reproducible bounded local audit; preserve historical evidence byte-for-byte."""
from pathlib import Path
import subprocess,os,json,time,argparse
root=Path(__file__).resolve().parents[1];out=root/'verification/audit-2026-11-03'
parser=argparse.ArgumentParser();parser.add_argument('phase',choices=['baseline','followup','final']);phase=parser.parse_args().phase
phases={
 'baseline':[['python3','scripts/run_php_unit_with_environment_report.py'],*[['php','tests/integration/'+x] for x in ['service_acceptance_v515.php','batch_import_v520.php','import_retention_v521.php','project_lifecycle_v523.php','operations_v517.php','operator_query_v518.php','paid_workflow_v516.php']]],
 'followup':[['php','scripts/build_public_routes_v120.php'],['php','tests/offline_audit_v126.php'],['php','tests/offline_audit_v127.php'],['php','tests/project_archive_ui.php'],['php','tests/integration/schema_audit_v513.php'],['python3','tests/integration/project_archive_http.py'],['python3','scripts/public_route_http_audit_v485.py']],
 'final':[['python3','scripts/run_php_unit_with_environment_report.py']]
}
out.mkdir(parents=True,exist_ok=True)
original={p:p.read_bytes() for base in ['verification','audit'] for p in (root/base).rglob('*') if p.is_file() and out not in p.parents and p.suffix!='.pyc'}
results=[]
try:
 commands=phases[phase]
 if phase=='final':
  files=sorted(p for base in ['src','public','scripts','tests'] for p in (root/base).rglob('*.php'))
  errors=[]
  for p in files:
   lint=subprocess.run(['php','-l',str(p)],capture_output=True,text=True)
   if lint.returncode:errors.append({'path':str(p.relative_to(root)),'error':lint.stdout+lint.stderr})
  (out/'php-lint.json').write_text(json.dumps({'files':len(files),'failures':errors},indent=2)+'\n');results.append({'check':'PHP lint','files':len(files),'exit_code':int(bool(errors))})
 for i,cmd in enumerate(commands):
  env=os.environ.copy();env.update(AIVISIORY_AUDIT_DIR='verification/audit-2026-11-03',AIVISIORY_PHP_TEST_REPORT='verification/audit-2026-11-03/php-tests-final.json' if phase=='final' else 'verification/audit-2026-11-03/php-tests.json',AIVISIORY_PUBLIC_ROUTE_AUDIT_OUT='verification/audit-2026-11-03/public-routes.json')
  if cmd[-1]=='scripts/run_php_unit_with_environment_report.py':
   for key in ['AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD']:env.pop(key,None)
  start=time.monotonic()
  try:
   run=subprocess.run(cmd,cwd=root,env=env,capture_output=True,text=True,timeout=240);code=run.returncode;log=run.stdout+run.stderr
  except subprocess.TimeoutExpired:code=124;log='TIMEOUT'
  (out/f'{phase}-{i}.log').write_text(log);results.append({'command':cmd,'exit_code':code,'seconds':round(time.monotonic()-start,3)});print(phase,i,code,flush=True)
finally:
 for p,data in original.items():
  if p.exists() and p.read_bytes()!=data:
   dest=out/'generated-evidence'/p.relative_to(root);dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(p.read_bytes());p.write_bytes(data)
 (out/f'{phase}-gates.json').write_text(json.dumps(results,indent=2)+'\n')
raise SystemExit(any(r['exit_code'] for r in results))
