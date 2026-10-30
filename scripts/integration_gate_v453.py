#!/usr/bin/env python3
"""Run against a pre-created, disposable local MySQL-compatible database only."""
import concurrent.futures,json,os,pathlib,re,subprocess
R=pathlib.Path(__file__).resolve().parents[1];AUDIT_PATH=pathlib.Path(os.getenv('AIVISIORY_AUDIT_DIR','verification/v453'))
if AUDIT_PATH.is_absolute() or '..' in AUDIT_PATH.parts or not AUDIT_PATH.parts or AUDIT_PATH.parts[0]!='verification':raise SystemExit('AIVISIORY_AUDIT_DIR must stay under verification/')
AUDIT_DIR=AUDIT_PATH.as_posix();O=R/AUDIT_PATH;O.mkdir(parents=True,exist_ok=True)
dsn=os.getenv('AIVISIORY_DSN','')
local_dsn=re.fullmatch(r'mysql:host=127\.0\.0\.1;port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4',dsn)
compose_dsn=os.getenv('AIVISIORY_DOCKER_TEST_RUNNER')=='YES' and re.fullmatch(r'mysql:host=mysql;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4',dsn)
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or not (local_dsn or compose_dsn):raise SystemExit('Set the exact disposable MySQL DSN and AIVISIORY_DISPOSABLE_DB=YES')
env=os.environ.copy();env['AIVISIORY_AUDIT_DIR']=AUDIT_DIR;env.setdefault('AIVISIORY_RATE_SECRET','local-test-'+os.urandom(32).hex());results=[]
def run(name,command):
 p=subprocess.run(command,cwd=R,env=env,text=True,capture_output=True,timeout=300);(O/(name+'.log')).write_text(p.stdout+p.stderr);results.append({'name':name,'exit_code':p.returncode});print(name,p.returncode,flush=True)
 if p.returncode:raise RuntimeError('Failed '+name)
 return p.stdout
try:
 run('migration_apply',['php','scripts/migrate.php','--apply']);run('migration_repeat',['php','scripts/migrate.php','--apply']);run('migration_status',['php','scripts/migrate.php','--status'])
 run('wallet_unit',['php','tests/test_wallet_topup_v453.php']);run('wallet_sql',['php','tests/integration/wallet_topup_v453.php'])
 env['AIV_WALLET_FIXTURE']=run('race_setup',['php','tests/integration/wallet_topup_v453.php','race-setup']).strip()
 def worker(_):
  p=subprocess.run(['php','tests/integration/wallet_topup_v453.php','race-complete'],cwd=R,env=env,capture_output=True,text=True,timeout=60);return {'exit_code':p.returncode,'result':p.stdout,'stderr':p.stderr}
 with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:race=list(pool.map(worker,range(8)))
 (O/'topup_concurrency.json').write_text(json.dumps(race,indent=2));assert all(x['exit_code']==0 for x in race)
 assert sum(not json.loads(x['result'])['replayed'] for x in race)==1
 run('race_verify',['php','tests/integration/wallet_topup_v453.php','race-verify'])
 if os.getenv('AIV_TEST_ALLOW_DESTRUCTIVE')=='YES':run('pdo_restore',['php','tests/integration/pdo_restore_v453.php'])
 else:results.append({'name':'pdo_restore','exit_code':77,'status':'BLOCKED_EXPLICIT_DISPOSABLE_RESTORE_OPT_IN_REQUIRED'})
 for name,script in [('wallet_http','wallet_http_v453.py'),('wallet_concurrency','wallet_concurrency_v268.py'),('http_auth','http_auth_v268.py'),('account_http','account_http_v269.py'),('service_workflow','service_workflow_v278.py'),('project_comparison_store','project_comparison_store_v481.py'),('project_comparison_http','project_comparison_http_v483.py'),('platform_admin_http','platform_admin_http_v486.py'),('customer_settings_report_http','customer_settings_report_http_v486.py')]:run(name,['python3','tests/integration/'+script])
finally:(O/'integration_runs.json').write_text(json.dumps(results,indent=2))
