#!/usr/bin/env python3
"""Offline PHP regression for top-level comparison explanations; preserve old evidence."""
from pathlib import Path
import json,subprocess,os
root=Path(__file__).resolve().parents[1];out=root/'verification/comparison-reasons-2026-11-03';out.mkdir(parents=True,exist_ok=True)
original={p:p.read_bytes() for base in ['verification','audit'] for p in (root/base).rglob('*') if p.is_file() and out not in p.parents and p.suffix!='.pyc'}
commands=[*[['php','-l',f] for f in ['src/ServiceWorkbench/ReportComparison.php','src/ServiceWorkbench/View.php','src/ServiceWorkbench/Pdf.php','tests/comparison_top_level_reasons.php']],['python3','scripts/run_php_unit_with_environment_report.py']]
results=[]
try:
 env=os.environ.copy();env['AIVISIORY_PHP_TEST_REPORT']='verification/comparison-reasons-2026-11-03/php-tests.json'
 for k in ['AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD']:env.pop(k,None)
 for i,cmd in enumerate(commands):
  run=subprocess.run(cmd,cwd=root,env=env,capture_output=True,text=True,timeout=240);(out/f'check-{i}.log').write_text(run.stdout+run.stderr);results.append({'command':cmd,'exit_code':run.returncode});print(i,run.returncode,flush=True)
finally:
 for p,data in original.items():
  if p.exists() and p.read_bytes()!=data:
   q=out/'generated-evidence'/p.relative_to(root);q.parent.mkdir(parents=True,exist_ok=True);q.write_bytes(p.read_bytes());p.write_bytes(data)
 (out/'checks.json').write_text(json.dumps(results,indent=2)+'\n')
raise SystemExit(any(x['exit_code'] for x in results))
