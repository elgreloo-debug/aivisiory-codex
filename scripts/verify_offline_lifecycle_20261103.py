#!/usr/bin/env python3
"""Local-only lifecycle/privacy/backup regression; preserve every older evidence file."""
from pathlib import Path
import subprocess,json,os,time
root=Path(__file__).resolve().parents[1];out=root/'verification/offline-lifecycle-2026-11-03';out.mkdir(parents=True,exist_ok=True)
original={p:p.read_bytes() for base in ['verification','audit'] for p in (root/base).rglob('*') if p.is_file() and out not in p.parents and p.suffix!='.pyc'}
commands=[['python3','scripts/run_php_unit_with_environment_report.py'],['php','tests/integration/data_lifecycle.php'],['python3','tests/integration/data_lifecycle_http.py'],['php','tests/integration/generated_backup.php'],['php','tests/integration/batch_import_v520.php'],['php','tests/integration/import_retention_v521.php'],['php','tests/integration/project_lifecycle_events.php'],['php','tests/integration/operations_v517.php'],['php','tests/integration/schema_audit_v513.php'],['php','tests/integration/service_acceptance_v515.php'],['php','tests/integration/paid_workflow_v516.php']]
results=[]
try:
 files=sorted(p for base in ['src','public','scripts','tests'] for p in (root/base).rglob('*.php'));errors=[]
 for p in files:
  run=subprocess.run(['php','-l',str(p)],capture_output=True,text=True)
  if run.returncode:errors.append({'path':str(p.relative_to(root)),'output':run.stdout+run.stderr})
 (out/'php-lint.json').write_text(json.dumps({'files':len(files),'errors':errors},indent=2)+'\n');results.append({'check':'PHP lint','exit_code':int(bool(errors)),'files':len(files)})
 for i,cmd in enumerate(commands):
  env=os.environ.copy();env.update(AIVISIORY_PHP_TEST_REPORT='verification/offline-lifecycle-2026-11-03/php-tests.json',AIVISIORY_AUDIT_DIR='verification/offline-lifecycle-2026-11-03')
  if i==0:
   for k in ['AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD']:env.pop(k,None)
  start=time.monotonic()
  try:run=subprocess.run(cmd,cwd=root,env=env,capture_output=True,text=True,timeout=300);code=run.returncode;log=run.stdout+run.stderr
  except subprocess.TimeoutExpired:code=124;log='TIMEOUT'
  (out/f'gate-{i}.log').write_text(log);results.append({'command':cmd,'exit_code':code,'seconds':round(time.monotonic()-start,3)});print(i,code,flush=True)
finally:
 for p,data in original.items():
  if p.exists() and p.read_bytes()!=data:
   q=out/'generated-evidence'/p.relative_to(root);q.parent.mkdir(parents=True,exist_ok=True);q.write_bytes(p.read_bytes());p.write_bytes(data)
 (out/'gates.json').write_text(json.dumps(results,indent=2)+'\n')
raise SystemExit(any(x['exit_code'] for x in results))
