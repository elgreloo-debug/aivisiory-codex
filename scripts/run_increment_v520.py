#!/usr/bin/env python3
"""Preserve historical evidence while running the current local increment."""
import os,pathlib,subprocess,json,time
r=pathlib.Path(__file__).resolve().parents[1];out=r/'verification/v520';out.mkdir(exist_ok=True)
original={p:p.read_bytes() for parent in ['verification','audit'] for p in (r/parent).rglob('*') if p.is_file() and 'verification/v520/' not in str(p) and p.suffix!='.pyc'}
env=os.environ.copy();env['AIVISIORY_AUDIT_DIR']='verification/v520';env['AIVISIORY_PHP_TEST_REPORT']='verification/v520/php-tests.json';results=json.loads((out/'gates.json').read_text()) if (out/'gates.json').exists() else [];selection={int(x) for x in os.getenv('AIVISIORY_GATE_FILTER','').split(',') if x.strip()}
attempt=out/'attempt-history'/str(time.time_ns());attempt.mkdir(parents=True,exist_ok=True)
commands=[['python3','scripts/run_php_unit_with_environment_report.py'],['php','tests/integration/mock_operator_v517.php'],['python3','tests/integration/mock_http_v520.py'],['php','tests/integration/service_acceptance_v515.php'],['php','tests/integration/queue_soak_v517.php'],['python3','scripts/offline_gate_v453.py'],['python3','scripts/integration_gate_v453.py'],['php','tests/integration/operations_v517.php'],['php','tests/integration/paid_workflow_v516.php'],['php','tests/integration/operator_query_v518.php'],['php','tests/integration/batch_import_v520.php']]
try:
 for i,cmd in enumerate(commands):
  if selection and i not in selection:continue
  if len(cmd)>1 and not (r/cmd[1]).exists():continue
  e=env.copy()
  if i in [0,5]:
   for k in ['AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD']:e.pop(k,None)
  start=time.monotonic();p=subprocess.run(cmd,cwd=r,env=e,capture_output=True,text=True,timeout=900)
  log=out/f'gate-{i}.log'
  if log.exists():(attempt/log.name).write_bytes(log.read_bytes())
  (out/f'gate-{i}.log').write_text(p.stdout+p.stderr);results=[x for x in results if x['command']!=cmd];results.append({'command':cmd,'exit_code':p.returncode,'seconds':round(time.monotonic()-start,3)});print('gate',i,p.returncode,flush=True)
finally:
 for p,old in original.items():
  if p.exists() and p.read_bytes()!=old:
   dest=out/'generated-evidence'/p.relative_to(r);dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(p.read_bytes());p.write_bytes(old)
 (out/'gates.json').write_text(json.dumps(results,indent=2))
raise SystemExit(any(x['exit_code'] for x in results))
