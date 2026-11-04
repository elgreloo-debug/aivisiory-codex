#!/usr/bin/env python3
"""Current bounded PHP/MySQL acceptance; never overwrite historical evidence."""
from pathlib import Path
import subprocess,json,os,time
root=Path(__file__).resolve().parents[1];out=root/'verification/native-stream-factors-2026-11-03';out.mkdir(parents=True,exist_ok=True)
old={p:p.read_bytes() for base in ['verification','audit'] for p in (root/base).rglob('*') if p.is_file() and out not in p.parents and p.suffix!='.pyc'}
commands=[['python3','scripts/run_php_unit_with_environment_report.py'],['php','tests/integration/native_stream_import.php'],['php','tests/integration/ga4_adjustments.php'],['php','tests/integration/project_lifecycle_events.php'],['php','tests/integration/project_lifecycle_v523.php'],['python3','tests/integration/project_archive_http.py'],['php','tests/integration/batch_import_v520.php'],['php','tests/integration/schema_audit_v513.php'],['php','tests/integration/operations_v517.php'],['php','tests/integration/service_acceptance_v515.php']]
results=[]
try:
 files=sorted(p for base in ['src','public','scripts','tests'] for p in (root/base).rglob('*.php'));errors=[]
 for p in files:
  run=subprocess.run(['php','-l',str(p)],capture_output=True,text=True)
  if run.returncode:errors.append({'path':str(p.relative_to(root)),'error':run.stdout+run.stderr})
 (out/'php-lint.json').write_text(json.dumps({'files':len(files),'errors':errors},indent=2)+'\n');results.append({'check':'PHP lint','files':len(files),'exit_code':int(bool(errors))})
 for i,cmd in enumerate(commands):
  env=os.environ.copy();env.update(AIVISIORY_PHP_TEST_REPORT='verification/native-stream-factors-2026-11-03/php-tests.json',AIVISIORY_AUDIT_DIR='verification/native-stream-factors-2026-11-03',AIVISIORY_FACTOR_ORACLE_OUT='verification/native-stream-factors-2026-11-03')
  if i==0:
   for k in ['AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD']:env.pop(k,None)
  start=time.monotonic()
  try:run=subprocess.run(cmd,cwd=root,env=env,capture_output=True,text=True,timeout=300);code=run.returncode;log=run.stdout+run.stderr
  except subprocess.TimeoutExpired:code=124;log='TIMEOUT'
  (out/f'gate-{i}.log').write_text(log);results.append({'command':cmd,'exit_code':code,'seconds':round(time.monotonic()-start,3)});print(i,code,flush=True)
finally:
 for p,data in old.items():
  if p.exists() and p.read_bytes()!=data:
   q=out/'generated-evidence'/p.relative_to(root);q.parent.mkdir(parents=True,exist_ok=True);q.write_bytes(p.read_bytes());p.write_bytes(data)
 (out/'gates.json').write_text(json.dumps(results,indent=2)+'\n')
raise SystemExit(any(x['exit_code'] for x in results))
