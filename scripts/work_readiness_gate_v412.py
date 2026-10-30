#!/usr/bin/env python3
"""Read-only integration handoff gate. Never invokes APIs or databases."""
import json, pathlib, shutil, subprocess, csv, sys
ROOT=pathlib.Path(__file__).resolve().parents[1]
OUT=ROOT/'verification/v412'
OUT.mkdir(parents=True,exist_ok=True)
def run(cmd, timeout=15):
 try:
  p=subprocess.run(cmd,cwd=ROOT,capture_output=True,text=True,timeout=timeout)
  return {'status':'PASS' if p.returncode==0 else 'FAIL','exit_code':p.returncode,'output':(p.stdout+'\n'+p.stderr)[-1200:]}
 except (subprocess.TimeoutExpired,OSError) as e:return {'status':'BLOCKED','error':str(e)}
php=shutil.which('php'); mods=[]
if php:
 r=run([php,'-m']);mods=[s.strip().lower() for s in r.get('output','').splitlines()]
required=['dom','mbstring','pdo','pdo_mysql']
services=json.loads((ROOT/'config/services.json').read_text())
factors=json.loads((ROOT/'config/factors.json').read_text())
checks={}
for name,file in [('service_batch','tests/test_service_batch_evidence_v408.php'),('factor_evidence','tests/test_factor_measurements_v411.php'),('security','tests/test_security_regression_v383.php'),('finance','tests/test_finance_readability_guard_v390.php'),('tenant_isolation','tests/test_service_run_user_isolation_v385.php'),('billing_policy','tests/test_job_billing_policy_v387.php'),('matrix','tests/test_factor_matrix_integrity_v410.php')]:
 path=ROOT/file
 checks[name]=run([php,str(path)],30) if php and path.exists() else {'status':'NOT_RUN','reason':'test missing or PHP unavailable','path':file}
# Count evidence mappings, not implementation certification.
try:
 matrix=list(csv.DictReader((ROOT/'verification/v409/factor_acceptance_matrix.csv').open(encoding='utf-8-sig',newline='')))
except (OSError,csv.Error) as e:matrix=[];checks['matrix_csv']={'status':'FAIL','reason':str(e)}
checks['registries']={'status':'PASS' if len(services)==35 and len(factors)==349 and len({s['id'] for s in services})==35 and len(matrix)==349 else 'FAIL','services':len(services),'factors':len(factors),'matrix_rows':len(matrix)}
blocked=[m for m in required if m not in mods]
report={'version':'v412','scope':'offline source readiness; no database, browser, or API execution','runtime':{'php':bool(php),'required_modules':required,'missing_modules':blocked},'checks':checks,'gates':{'offline_source_gate':'PASS' if all(c.get('status')=='PASS' for c in checks.values()) else 'PARTIAL','integration_environment_gate':'BLOCKED' if blocked else 'UNVERIFIED','mysql_transaction_gate':'NOT_RUN','browser_e2e_gate':'NOT_RUN','external_provider_gate':'DEFERRED_BY_POLICY','paypal_sandbox_gate':'DEFERRED_BY_POLICY','all_349_factors_certified':False,'all_35_services_e2e_certified':False},'next_steps':['Provision isolated PHP 8.x with DOM, mbstring, PDO MySQL and exact MySQL/phpMyAdmin version','Run all PHP tests and 35-service positive/negative fixtures; fix actual failures','Provision disposable MySQL database, run migrations and rollback; verify tenant isolation','Run wallet concurrent reservation/settlement/idempotency SQL tests with synthetic funds','Run browser E2E on public, customer, admin and EN/RU/UA; preserve approved V8.13 design','Trace each factor to actual signal, evidence, recommendation and test; keep unmeasured explicit','Only after development completion and approval connect sandbox/live external integrations']}
(OUT/'work_readiness.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'checks':{k:v['status'] for k,v in checks.items()},'runtime_missing':blocked,'gates':report['gates']},ensure_ascii=False))
sys.exit(0)
