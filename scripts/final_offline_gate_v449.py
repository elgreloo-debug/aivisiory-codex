#!/usr/bin/env python3
"""Evidence-based pre-Work audit; no live services or external calls."""
import csv,json,re,subprocess,hashlib,os,sys
from pathlib import Path
R=Path(__file__).resolve().parents[1]; O=R/'verification/v449';O.mkdir(parents=True,exist_ok=True)
def run(args,timeout=150):
 try:
  p=subprocess.run(args,cwd=R,text=True,capture_output=True,timeout=timeout)
  return {'command':' '.join(args),'exit':p.returncode,'stdout_tail':p.stdout[-1400:],'stderr_tail':p.stderr[-600:]}
 except (OSError,subprocess.TimeoutExpired) as e:return {'command':' '.join(args),'exit':None,'error':str(e)}
rows=list(csv.DictReader((R/'verification/v440/factor_gap_triage.csv').open(encoding='utf-8-sig')))
factors={'total':len(rows),'unique_ids':len(set(r['factor_id'] for r in rows)),'explicit_php_reference':sum(r['explicit_php_reference']=='True' for r in rows),'certified_e2e':sum(r['certified_e2e']=='True' for r in rows),'unverified':sum(r['certified_e2e']!='True' for r in rows)}
ms=sorted((R/'sql').glob('[0-9][0-9][0-9]_*.sql')); ids=[int(p.name[:3]) for p in ms]; gaps=sorted(set(range(min(ids),max(ids)+1))-set(ids)) if ids else []
migrations={'count':len(ms),'duplicate_numbers':sorted({x for x in ids if ids.count(x)>1}),'missing_numbers':gaps,'files':[p.name for p in ms],'note':'Number gaps are audit signals, not proof of a migration defect; inspect runner and history.'}
checks=[['php','tests/test_business_boundary_v448.php'],['php','tests/test_graph_input_contract_v447.php'],['php','tests/test_offline_adversarial_v446.php'],['php','tests/test_offline_security_recommendations_v445.php'],['php','tests/test_offline_factor_chain_v441.php'],['php','tests/test_autonomous_finance_regression_v437.php'],['php','tests/test_autonomous_security_finance_v438.php'],['php','tests/test_wallet_adversarial_v418.php'],['php','tests/test_factor_matrix_integrity_v410.php'],['python3','tests/test_factor_gap_triage_v440.py'],['php','tests/test_service_pipeline_v422.php']]
results=[run(x) for x in checks]
phpfiles=list((R/'src').rglob('*.php'))+list((R/'public').rglob('*.php'))
syntax=[]
for p in phpfiles:
 x=subprocess.run(['php','-l',str(p)],capture_output=True,text=True)
 if x.returncode:syntax.append({'file':str(p.relative_to(R)),'error':x.stderr or x.stdout})
source=R/'docs/PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt'
services=next((x for x in results if 'test_service_pipeline_v422.php' in x['command']),{})
try:service_data=json.loads(services.get('stdout_tail',''))
except Exception:service_data=None
# Service test output is often longer than tail; re-run to parse full JSON reliably.
p=subprocess.run(['php','tests/test_service_pipeline_v422.php'],cwd=R,capture_output=True,text=True,timeout=120)
try:service_data=json.loads(p.stdout)
except Exception:service_data={'parse_error':p.stdout[-300:]}
public_content=R/'content/public/pages.json'
try: pages=json.loads(public_content.read_text(encoding='utf-8'))
except Exception:pages=None
report={'version':'v449','status':'DEVELOPMENT','production_ready':False,'factor_matrix':factors,'migrations':migrations,'source_prompt_sha256':hashlib.sha256(source.read_bytes()).hexdigest() if source.exists() else None,'source_prompt_exists':source.exists(),'public_content_json_valid':pages is not None,'approved_v813_file_present':bool(list(R.rglob('*v8_13*'))),'php_lint':{'checked':len(phpfiles),'failures':syntax},'test_runs':results,'service_pipeline':service_data,'environment':{'php_version':run(['php','-r','echo PHP_VERSION;'])['stdout_tail'],'extensions':run(['php','-r','echo json_encode(["dom"=>extension_loaded("dom"),"mbstring"=>extension_loaded("mbstring"),"pdo_mysql"=>extension_loaded("pdo_mysql")]);'])['stdout_tail']},'gates':{'mysql_live':'BLOCKED','http_browser':'NOT_RUN','external_api':'DEFERRED_BY_USER','paypal':'DEFERRED_BY_USER','factor_e2e':'BLOCKED','v813_visual':'BLOCKED'}}
(O/'final_audit.json').write_text(json.dumps(report,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
summary={'test_pass':sum(x['exit']==0 for x in results),'test_fail':sum(x['exit'] not in (0,None) for x in results),'test_blocked':sum(x['exit'] is None for x in results),'php_lint_fail':len(syntax),'factor_certified':factors['certified_e2e'],'service_pipeline':service_data,'migration_gaps':gaps}
print(json.dumps(summary,indent=2,ensure_ascii=False))
sys.exit(1 if summary['test_fail'] or syntax or factors['total']!=349 else 0)
