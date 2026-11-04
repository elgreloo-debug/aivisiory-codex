#!/usr/bin/env python3
"""One justified shared-contract regression; only retain the new targeted PDF samples."""
from pathlib import Path
import os,subprocess,json,time
root=Path(__file__).resolve().parents[1];out=root/'verification/service-boundaries-2026-11-04';out.mkdir(parents=True,exist_ok=True)
original={p:p.read_bytes() for base in ['verification','audit'] for p in (root/base).rglob('*') if p.is_file() and out not in p.parents and p.suffix!='.pyc'}
commands=[['python3','scripts/run_php_unit_with_environment_report.py'],['php','tests/backlinks_acceptance_matrix.php'],['php','tests/numeric_service_boundaries.php'],['php','tests/feature_service_contracts.php'],['php','tests/csv_data_key_boundaries.php'],['php','tests/integration/service_boundaries_persistence.php'],['php','tests/integration/paid_workflow_v516.php']]
results=[]
try:
 changed=['src/ServiceWorkbench/Analyses.php','src/ServiceWorkbench/Input.php','src/ServiceWorkbench/Csv.php','src/ServiceWorkbench/MetricText.php','src/ServiceWorkbench/Executor.php','src/Seo/ImportedFactorMeasurements.php','tests/backlinks_acceptance_matrix.php','tests/numeric_service_boundaries.php','tests/feature_service_contracts.php','tests/csv_data_key_boundaries.php','tests/integration/service_boundaries_persistence.php'];errors=[]
 for name in changed:
  r=subprocess.run(['php','-l',name],cwd=root,text=True,capture_output=True)
  if r.returncode:errors.append({'file':name,'output':r.stdout+r.stderr})
 (out/'php-lint.json').write_text(json.dumps({'scope':'Changed PHP files only; previous unrelated lint reused','files':len(changed),'errors':errors},indent=2)+'\n');results.append({'check':'targeted PHP lint','exit_code':int(bool(errors))})
 for i,cmd in enumerate(commands):
  env=os.environ.copy()
  for key in ['AIVISIORY_METADATA_OUT','AIVISIORY_CRAWL_OUT','AIVISIORY_SEMANTIC_OUT','AIVISIORY_FACTOR_ORACLE_OUT','AIVISIORY_BACKLINKS_OUT']:env.pop(key,None)
  env.update(AIVISIORY_PHP_TEST_REPORT='verification/service-boundaries-2026-11-04/php-tests.json',AIVISIORY_AUDIT_DIR='verification/service-boundaries-2026-11-04')
  if i==0:
   for key in ['AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD']:env.pop(key,None)
  else:env['AIVISIORY_BACKLINKS_OUT']='verification/service-boundaries-2026-11-04'
  start=time.monotonic()
  try:r=subprocess.run(cmd,cwd=root,env=env,text=True,capture_output=True,timeout=300);code=r.returncode;log=r.stdout+r.stderr
  except subprocess.TimeoutExpired:code=124;log='TIMEOUT'
  (out/f'gate-{i}.log').write_text(log);results.append({'command':cmd,'exit_code':code,'seconds':round(time.monotonic()-start,3)});print(i,code,flush=True)
finally:
 for p,data in original.items():
  if p.exists() and p.read_bytes()!=data:
   q=out/'generated-evidence'/p.relative_to(root);q.parent.mkdir(parents=True,exist_ok=True);q.write_bytes(p.read_bytes());p.write_bytes(data)
 (out/'gates.json').write_text(json.dumps(results,indent=2)+'\n')
raise SystemExit(any(row['exit_code'] for row in results))
