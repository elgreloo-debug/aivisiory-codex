"""Read Compose policy without interpolating/persisting credentials; never deploys."""
import json,os,pathlib,re,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[1];OUT=ROOT/'verification/project-queues-resources-2026-11-13/compose-policy.json'
if OUT.exists():raise RuntimeError('NEW_PROOF_REQUIRED')
env=os.environ.copy()
for k in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:env.pop(k,None)
r=subprocess.run(['docker','--host=unix:///var/run/docker.sock','compose','-f','infra/compose.cloud.yml','-f','infra/compose.worker-budgets.yml','config','--no-interpolate','--format','json'],cwd=ROOT,env=env,capture_output=True,text=True,timeout=30)
if r.returncode:raise RuntimeError('COMPOSE_POLICY_INVALID')
config=json.loads(r.stdout);worker=config['services']['runner']
def byte_size(v):
 m=re.fullmatch(r'(\d+)([kmg]?)',str(v).lower());assert m;return int(m[1])*{'':1,'k':1024,'m':1048576,'g':1073741824}[m[2]]
def environment(s):
 raw=s['environment'];return raw if isinstance(raw,dict) else dict(item.split('=',1) for item in raw)
e=environment(worker);web=environment(config['services']['web'])
assert byte_size(worker['mem_limit'])==byte_size(worker['memswap_limit'])==536870912
assert float(worker['cpus'])==1 and int(worker['pids_limit'])==32 and worker['read_only']
assert any(v.get('target')=='/var/www/html' and v.get('read_only') for v in worker['volumes'])
assert worker['logging']['options']=={'max-size':'1m','max-file':'2'}
assert e['AIVISIORY_PILOT_LIMITS']==web['AIVISIORY_PILOT_LIMITS']=='YES'
assert e['AIVISIORY_GROQ_PRODUCTION_DISPATCH']==e['AIVISIORY_GROQ_CUSTOMER_BILLING']=='DISABLED'
assert e['AIVISIORY_DB_USER']=='aivisiory_test' and e['AIV_TEST_ALLOW_DESTRUCTIVE']==e['AIVISIORY_DISPOSABLE_DB']=='NO'
assert e['AIVISIORY_ENABLE_MOCK_WORKFLOW']==web['AIVISIORY_ENABLE_MOCK_WORKFLOW']=='NO'
OUT.write_text(json.dumps({'status':'PASS','memory_bytes':byte_size(worker['mem_limit']),'memory_and_swap_bytes':byte_size(worker['memswap_limit']),'cpus':worker['cpus'],'pids':worker['pids_limit'],'read_only':True,'source_mount_read_only':True,'tmpfs':worker['tmpfs'],'logging':worker['logging'],'uniform_web_worker_pilot':True,'production_dispatch_disabled':True,'mock_and_destructive_tests_disabled':True,'worker_admin_db_account':False,'applied_to_working_containers':False},indent=2)+'\n')
print('PASS Compose budgets/roles/flags; selected nonsecret settings only')
