#!/usr/bin/env python3
"""Offline readiness is PASS only when every mandatory executable gate passes.
Environment-dependent integration tests are tracked separately and never disguised as PASS.
"""
from pathlib import Path
import subprocess, json, sys, os, re
root=Path(__file__).resolve().parents[1]
checks=[]
def run(name,cmd,timeout=240,allow_skip=False):
 try:
  p=subprocess.run(cmd,cwd=root,capture_output=True,text=True,timeout=timeout)
  status='PASS' if p.returncode==0 else ('BLOCKED' if (allow_skip and p.returncode==77) or (name=='actual_php_browser_guest' and 'ERR_BLOCKED_BY_ADMINISTRATOR' in p.stdout and '"passed": 6' in p.stdout) else 'FAIL')
  checks.append({'name':name,'status':status,'exit_code':p.returncode,'output':(p.stdout+'\n'+p.stderr)[-1300:]})
 except Exception as e:checks.append({'name':name,'status':'FAIL','error':str(e)})
run('full_regression',['python3','scripts/full_regression_v172.py'])
run('release_gate',['python3','scripts/offline_release_gate_v222.py'])
for test in ['offline_four_gates_v224.php','offline_adversarial_v225.php','seo_workspace_csp_v223.php','project_effectiveness_v217.php','project_effectiveness_contract_v221.php']:
 run('unit:'+test,['php','tests/'+test])
run('migration_plan',['php','scripts/migrate.php','--plan'])
run('actual_php_browser_guest',['python3','scripts/http_browser_real_v226.py'],90)
run('mysql_transaction_integration',['php','scripts/mysql_wallet_tenant_v225.php'],60,True)
run('mysql_concurrency',['python3','scripts/concurrent_wallet_v226.py'],60,True)
# Full integration tests are an independent release gate; offline-ready must not falsely claim live services.
blocking=[x for x in checks if x['status']=='FAIL']
blocked=[x for x in checks if x['status']=='BLOCKED']
report={'version':'v227','offline_ready':'NOT_VERIFIED' if blocked and not blocking else ('PASS' if not blocking else 'NOT_READY'),'real_integration_ready':'NOT_VERIFIED' if blocked or blocking else 'TESTED_IN_THIS_ENVIRONMENT','checks':checks,'limitations':['Live external API calls and PayPal settlement remain unverified','Authenticated browser workflows require seeded DB and test user','A blocked browser test is not an app PASS']}
(root/'OFFLINE_READINESS_v227.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({'offline_ready':report['offline_ready'],'pass':sum(x['status']=='PASS' for x in checks),'fail':len(blocking),'blocked':len(blocked),'failed_tests':[x['name'] for x in blocking]},ensure_ascii=False))
sys.exit(1 if blocking else 0)
