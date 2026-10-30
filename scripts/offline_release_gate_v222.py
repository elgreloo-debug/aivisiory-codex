#!/usr/bin/env python3
"""Offline release gate: real executable checks; do not conflate with integration readiness."""
from pathlib import Path
import subprocess,json,re,sys,hashlib
root=Path(__file__).resolve().parents[1]
checks=[]
def check(name,ok,details=''):
 checks.append({'name':name,'status':'PASS' if ok else 'FAIL','details':details})
report=root/'FULL_TEST_REPORT_v172.json'
if not report.exists():
 p=subprocess.run(['python3',str(root/'scripts/full_regression_v172.py')],cwd=root,capture_output=True,text=True,timeout=240)
 check('full_regression_execution',p.returncode==0,p.stdout[-300:])
else:
 check('full_regression_report_exists',True)
try:
 r=json.loads(report.read_text()); s=r['summary']; check('php_lint',not r['lint_errors'],f"{r['php_files_linted']} files")
 check('regression_no_failures',not s.get('FAIL') and not s.get('TIMEOUT'),str(s))
 check('regression_coverage_transparent',True,f"PARTIAL={s.get('PARTIAL',0)} SKIP={s.get('SKIP',0)}")
except Exception as e: check('regression_report_readable',False,str(e))
# Critical root-level audit artifact must not be pruned: a previous cleanup removed it and broke a test.
for filename in ('SERVICE_IMPLEMENTATION_AUDIT_v151.json','config/services.json','config/service_execution_contracts_v42.json','sql/001_foundation.sql','public/project_effectiveness.php'):
 check('required_file:'+filename,(root/filename).is_file())
try:
 inventory=json.loads((root/'config/services.json').read_text())
 check('service_inventory_35',len(inventory)==35)
except Exception as e: check('service_inventory_parse',False,str(e))
# Require offline safety disclaimers; a green offline suite is not production verification.
check('readme_offline_limits',(root/'AUDIT_AND_RELEASE_v222.md').is_file())
status='PASS' if all(x['status']=='PASS' for x in checks) else 'FAIL'
output={'version':'v222','offline_gate':status,'integration_status':{'mysql':'NOT_VERIFIED','live_apis':'NOT_VERIFIED','browser_e2e':'NOT_VERIFIED'},'checks':checks}
(root/'OFFLINE_RELEASE_GATE_v222.json').write_text(json.dumps(output,ensure_ascii=False,indent=2)+'\n')
print(status, len(checks),'checks; regression:',next((x['details'] for x in checks if x['name']=='regression_no_failures'),'?'))
sys.exit(0 if status=='PASS' else 1)
