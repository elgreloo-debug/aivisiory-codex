#!/usr/bin/env python3
"""Relevant regressions; records only current evidence. No external services."""
import ast,json,os,pathlib,shutil,subprocess
R=pathlib.Path(__file__).resolve().parents[1];audit_rel=pathlib.Path(os.getenv('AIVISIORY_AUDIT_DIR','verification/v455'))
if audit_rel.is_absolute() or '..' in audit_rel.parts or not audit_rel.parts or audit_rel.parts[0]!='verification':raise SystemExit('AIVISIORY_AUDIT_DIR must stay under verification/')
O=R/audit_rel;O.mkdir(parents=True,exist_ok=True)
module=ast.parse((R/'scripts/final_offline_gate_v449.py').read_text());checks=next(ast.literal_eval(n.value) for n in module.body if isinstance(n,ast.Assign) and any(isinstance(t,ast.Name) and t.id=='checks' for t in n.targets))
checks += [['php','tests/'+f] for f in ['test_wallet_topup_v453.php','route_registry_truth_v452.php','public_documentroot_routes_v120.php','clean_app_routes_v119.php','route_alignment_v43.php','platform_price_drafts_v123.php','wallet_integrity_v144.php','wallet_integrity_hardening_v145.php','test_wallet_event_shapes_v420.php','test_wallet_audit_cast_guard_v443.php','api_tables_contract_v488.php','sql_pager_v488.php','admin_locale_v490.php']]
checks += [['python3','tests/api_tables_http_v488.py']]
results=[];php=shutil.which('php')
def report(status, reason=None):
 data={'status':status,'blocking_reason':reason,'php_binary':php or None,'suites':results,
       'php_lint_files':0,'php_lint_errors':[],
       'scope':'Current-run evidence only; BLOCKED is not a test pass.'}
 (O/'offline_gate.json').write_text(json.dumps(data,indent=2))
 return data
if not php:
 results.extend({'command':' '.join(c),'exit_code':None,'status':'BLOCKED','reason':'PHP_BINARY_NOT_FOUND'} for c in checks)
 report('BLOCKED','PHP_BINARY_NOT_FOUND')
 print('BLOCKED: PHP executable not found; no PHP suites or lint were run.')
 raise SystemExit(2)
# Historical suites write reports into their own version dirs; restore those bytes afterwards.
tracked={p:p.read_bytes() for parent in ['verification','audit'] for p in (R/parent).rglob('*') if p.is_file() and O not in p.parents}
try:
 for command in checks:
  try:
   p=subprocess.run(command,cwd=R,capture_output=True,text=True,timeout=180)
   results.append({'command':' '.join(command),'exit_code':p.returncode,'status':'PASS' if p.returncode==0 else 'FAIL','stdout':p.stdout,'stderr':p.stderr})
   print(command[-1],p.returncode,flush=True)
  except subprocess.TimeoutExpired as e:
   results.append({'command':' '.join(command),'exit_code':None,'status':'BLOCKED','reason':'TIMEOUT','stdout':e.stdout or '','stderr':e.stderr or ''})
  except OSError as e:
   results.append({'command':' '.join(command),'exit_code':None,'status':'BLOCKED','reason':type(e).__name__+': '+str(e)})
 try:
  p=subprocess.run([php,'tests/test_service_pipeline_v422.php'],cwd=R,capture_output=True,text=True,timeout=180)
  (O/'service_pipeline.json').write_text(p.stdout)
  results.append({'command':'service_pipeline_v422','exit_code':p.returncode,'status':'PASS' if p.returncode==0 else 'FAIL','stderr':p.stderr})
 except (OSError,subprocess.TimeoutExpired) as e:
  results.append({'command':'service_pipeline_v422','exit_code':None,'status':'BLOCKED','reason':type(e).__name__+': '+str(e)})
finally:
 for p,data in tracked.items():
  if p.read_bytes()!=data:p.write_bytes(data)
syntax=[];files=list((R/'src').rglob('*.php'))+list((R/'public').rglob('*.php'))
for f in files:
 try:
  p=subprocess.run([php,'-l',str(f)],text=True,capture_output=True,timeout=30)
  if p.returncode:syntax.append({'file':str(f.relative_to(R)),'status':'FAIL','error':p.stdout+p.stderr})
 except (OSError,subprocess.TimeoutExpired) as e:
  syntax.append({'file':str(f.relative_to(R)),'status':'BLOCKED','error':type(e).__name__+': '+str(e)})
status='BLOCKED' if any(x.get('status')=='BLOCKED' for x in results) or any(x.get('status')=='BLOCKED' for x in syntax) else ('FAIL' if syntax or any(x['exit_code']!=0 for x in results) else 'PASS')
report_data=report(status)
report_data['php_lint_files']=len(files);report_data['php_lint_errors']=syntax
(O/'offline_gate.json').write_text(json.dumps(report_data,indent=2))
raise SystemExit(2 if status=='BLOCKED' else (1 if status=='FAIL' else 0))
