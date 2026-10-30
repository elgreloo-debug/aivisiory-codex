#!/usr/bin/env python3
"""Final targeted native, schema, factor roundtrip and static verification; preserve historical files."""
import pathlib,subprocess,json,os
r=pathlib.Path(__file__).resolve().parents[1];out=r/'verification/v520';old={p:p.read_bytes() for base in ['verification','audit'] for p in (r/base).rglob('*') if p.is_file() and 'verification/v520/' not in str(p) and p.suffix!='.pyc'};rows=[]
commands=[['php','tests/native_batch_v520.php'],['php','tests/route_alignment_v43.php'],['php','tests/platform_readiness_snapshot_v486.php'],['php','tests/report_comparison_v514.php'],['php','tests/import_comparison_v515.php'],['php','tests/native_import_v516.php'],['php','tests/service_adverse_v517.php'],['php','tests/factor_boundaries_v517.php'],['php','tests/csv_formats_v517.php'],['php','tests/integration/schema_audit_v513.php'],['php','tests/integration/factor_persistence_v513.php'],['python3','scripts/verify_release_v520.py']]
try:
 for i,cmd in enumerate(commands):
  p=subprocess.run(cmd,cwd=r,capture_output=True,text=True,timeout=180);(out/f'final-{i}.log').write_text(p.stdout+p.stderr);rows.append({'command':cmd,'exit_code':p.returncode});print('final',i,p.returncode,flush=True)
finally:
 for p,b in old.items():
  if p.exists() and p.read_bytes()!=b:
   q=out/'generated-evidence'/p.relative_to(r);q.parent.mkdir(parents=True,exist_ok=True);q.write_bytes(p.read_bytes());p.write_bytes(b)
 (out/'final-checks.json').write_text(json.dumps(rows,indent=2))
raise SystemExit(any(x['exit_code'] for x in rows))
