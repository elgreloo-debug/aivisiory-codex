#!/usr/bin/env python3
"""Run independent local gates, preserve original historical evidence, retain exit statuses."""
import os,pathlib,subprocess,json,time
r=pathlib.Path(__file__).resolve().parents[1];out=r/'verification/v514/final';out.mkdir(parents=True,exist_ok=True)
original={p:p.read_bytes() for parent in ['verification','audit'] for p in (r/parent).rglob('*') if p.is_file() and 'verification/v514/' not in str(p) and p.suffix not in ['.pyc']}
env=os.environ.copy();env['AIVISIORY_AUDIT_DIR']='verification/v514/final';env['AIVISIORY_PHP_TEST_REPORT']='verification/v514/php-tests-final.json';results=[]
commands=[['python3','scripts/run_php_unit_with_environment_report.py'],['python3','scripts/offline_gate_v453.py'],['php','scripts/mysql_only_gate_v176.php'],['python3','scripts/integration_gate_v453.py'],['php','tests/integration/factor_persistence_v513.php'],['php','tests/integration/schema_audit_v513.php'],['php','tests/integration/migration_recovery_v513.php']]
try:
 for i,cmd in enumerate(commands):
  e=env.copy()
  if i<2:
   for k in ['AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD']:e.pop(k,None)
  start=time.monotonic();p=subprocess.run(cmd,cwd=r,env=e,capture_output=True,text=True,timeout=900)
  (out/f'gate-{i}.log').write_text(p.stdout+p.stderr);results.append({'command':cmd,'exit_code':p.returncode,'seconds':round(time.monotonic()-start,3)});print('gate',i,p.returncode,flush=True)
finally:
 restored=[]
 for p,old in original.items():
  if p.exists() and p.read_bytes()!=old:
   dest=r/'verification/v514/generated-evidence'/p.relative_to(r);dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(p.read_bytes());p.write_bytes(old);restored.append(str(p.relative_to(r)))
 (out/'restored-history.json').write_text(json.dumps(restored,indent=2));(out/'gates.json').write_text(json.dumps(results,indent=2))
raise SystemExit(any(x['exit_code'] for x in results))
