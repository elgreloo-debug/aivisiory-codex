"""Validate noninterpolated Compose budgets; no deploy, secret output or state changes."""
import copy,json,os,pathlib,re,subprocess,sys
ROOT=pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory

def size(v):
    m=re.fullmatch(r'(\d+)([kmg]?)',str(v).lower())
    if not m:raise ValueError('INVALID_SIZE')
    return int(m[1])*{'':1,'k':1024,'m':1048576,'g':1073741824}[m[2]]

def environment(service):
    value=service['environment'];return value if isinstance(value,dict) else dict(item.split('=',1) for item in value)

def validate(c):
    for name,pids in [('web',64),('runner',32)]:
        service=c['services'][name];e=environment(service)
        if size(service['mem_limit'])!=536870912 or size(service['memswap_limit'])!=536870912:raise ValueError('MEMORY_POLICY')
        if float(service['cpus'])!=1 or int(service['pids_limit'])!=pids:raise ValueError('CPU_PIDS_POLICY')
        if service['logging']!={'driver':'json-file','options':{'max-size':'1m','max-file':'2'}}:raise ValueError('LOG_POLICY')
        if e['AIVISIORY_PILOT_LIMITS']!='YES' or e['AIVISIORY_ENABLE_MOCK_WORKFLOW']!='NO':raise ValueError('PILOT_POLICY')
        if e['AIVISIORY_GROQ_PRODUCTION_DISPATCH']!='DISABLED' or e['AIVISIORY_GROQ_CUSTOMER_BILLING']!='DISABLED' or e['AIVISIORY_GROQ_TEST_MODE']!='NO':raise ValueError('PRODUCTION_POLICY')
    entries=c['services']['web'].get('tmpfs',[])
    expected={'rw','nosuid','nodev','noexec','size=128m','nr_inodes=16384','mode=1777'}
    targets=[v.split(':',1) for v in entries if isinstance(v,str) and v.split(':',1)[0]=='/tmp']
    if len(targets)!=1 or len(targets[0])!=2:raise ValueError('WEB_TMPFS_POLICY')
    options=targets[0][1].split(',')
    if len(options)!=len(expected) or set(options)!=expected:raise ValueError('WEB_TMPFS_POLICY')
    web_env=environment(c['services']['web'])
    if web_env.get('AIVISIORY_HTTP_DEADLINE_ENABLED')!='YES' or web_env.get('AIVISIORY_HTTP_DEADLINE_SECONDS')!='30':raise ValueError('HTTP_DEADLINE_POLICY')
    controls=[v.split(':',1) for v in entries if isinstance(v,str) and v.split(':',1)[0]=='/run/aivisiory-http-deadlines']
    required={'rw','nosuid','nodev','noexec','size=1m','nr_inodes=256','mode=0700','uid=33','gid=33'}
    if len(controls)!=1 or len(controls[0])!=2 or len(controls[0][1].split(','))!=len(required) or set(controls[0][1].split(','))!=required:raise ValueError('HTTP_DEADLINE_CONTROL_MOUNT')
    health=c['services']['web']['healthcheck']['test']
    if health!=['CMD','php','scripts/web_ready.php']:raise ValueError('WEB_HTTP_HEALTH_REQUIRED')
    if not any(v.get('target')=='/etc/apache2/conf-enabled/zz-aivisiory-pilot-budget.conf' and v.get('read_only') for v in c['services']['web']['volumes']):raise ValueError('APACHE_POLICY_MOUNT_REQUIRED')
    worker=c['services']['runner'];e=environment(worker)
    if not worker['read_only'] or not any(v.get('target')=='/var/www/html' and v.get('read_only') for v in worker['volumes']):raise ValueError('WORKER_WRITES')
    if e['AIVISIORY_DB_USER']!='aivisiory_test' or e['AIVISIORY_DISPOSABLE_DB']!='NO' or e['AIV_TEST_ALLOW_DESTRUCTIVE']!='NO':raise ValueError('WORKER_PRIVILEGES')

def validate_apache(text):
    if text.count('<IfModule mpm_prefork_module>')!=1 or text.count('<IfModule reqtimeout_module>')!=1 or text.count('<IfModule php_module>')!=1:raise ValueError('APACHE_MODULE_SCOPE')
    expected={'php_admin_value':'mysqlnd.net_read_timeout 10','LogLevel':'warn reqtimeout:info','StartServers':'2','MinSpareServers':'1','MaxSpareServers':'2','ServerLimit':'4','MaxRequestWorkers':'4','MaxConnectionsPerChild':'100','KeepAlive':'On','MaxKeepAliveRequests':'50','KeepAliveTimeout':'2','RequestReadTimeout':'header=10-20,MinRate=500 body=20-60,MinRate=500'}
    for key,value in expected.items():
        found=re.findall(r'^\s*'+key+r'\s+([^\n]+)$',text,re.M)
        if found!=[value]:raise ValueError('APACHE_POLICY')

def main():
    out=output_directory(ROOT,os.getenv('AIVISIORY_WEB_BUDGET_OUT','verification/web-budget-policy-2026-11-16'))
    if any(out.iterdir()):raise RuntimeError('NEW_PROOF_REQUIRED')
    env=os.environ.copy()
    for k in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']:env.pop(k,None)
    r=subprocess.run(['docker','--host=unix:///var/run/docker.sock','compose','-f','infra/compose.cloud.yml','-f','infra/compose.worker-budgets.yml','config','--no-interpolate','--format','json'],cwd=ROOT,env=env,capture_output=True,text=True,timeout=30)
    if r.returncode:raise RuntimeError('COMPOSE_POLICY_INVALID')
    config=json.loads(r.stdout);validate(config);checks=1
    # Mutation checks exercise rejection, rather than treating absent/unbounded values as safe.
    for name in ['web','runner']:
        for field,bad in [('mem_limit','0'),('memswap_limit','1g'),('cpus',0),('pids_limit',0),('logging',{'driver':'none'})]:
            altered=copy.deepcopy(config);altered['services'][name][field]=bad
            try:validate(altered)
            except (ValueError,KeyError,TypeError):checks+=1
            else:raise AssertionError('UNSAFE_POLICY_ACCEPTED')
        for field in ['AIVISIORY_GROQ_PRODUCTION_DISPATCH','AIVISIORY_GROQ_CUSTOMER_BILLING','AIVISIORY_GROQ_TEST_MODE']:
            altered=copy.deepcopy(config);altered['services'][name]['environment']=environment(altered['services'][name]);altered['services'][name]['environment'][field]='ENABLED'
            try:validate(altered)
            except ValueError:checks+=1
            else:raise AssertionError('UNSAFE_FLAG_ACCEPTED')
    altered=copy.deepcopy(config);altered['services']['web']['healthcheck']['test']=['CMD','php','scripts/db_ready.php']
    try:validate(altered)
    except ValueError:checks+=1
    else:raise AssertionError('CLI_ONLY_WEB_HEALTH_ACCEPTED')
    altered=copy.deepcopy(config);altered['services']['web']['volumes']=[v for v in altered['services']['web']['volumes'] if v.get('target')!='/etc/apache2/conf-enabled/zz-aivisiory-pilot-budget.conf']
    try:validate(altered)
    except ValueError:checks+=1
    else:raise AssertionError('MISSING_APACHE_MOUNT_ACCEPTED')
    valid_tmp='/tmp:rw,nosuid,nodev,noexec,size=128m,nr_inodes=16384,mode=1777'
    for bad in [[],['/tmp:rw,size=128m'],[valid_tmp.replace('128m','1g')],[valid_tmp+',exec'],[valid_tmp+',size=1g'],[valid_tmp,valid_tmp.replace('128m','1g')],[valid_tmp,'/tmp'],['/tmp'],['']]:
        altered=copy.deepcopy(config);altered['services']['web']['tmpfs']=bad
        try:validate(altered)
        except ValueError:checks+=1
        else:raise AssertionError('UNSAFE_TMPFS_ACCEPTED')
    altered=copy.deepcopy(config);altered['services']['web']['healthcheck']['test']=['CMD-SHELL','php scripts/db_ready.php && curl --fail --silent --show-error --max-time 5 "http://127.0.0.1/aivisiory/login?lang=en" >/dev/null']
    try:validate(altered)
    except ValueError:checks+=1
    else:raise AssertionError('HTTP200_WITHOUT_SESSION_READINESS_ACCEPTED')
    for field,bad in [('AIVISIORY_HTTP_DEADLINE_ENABLED','NO'),('AIVISIORY_HTTP_DEADLINE_SECONDS','86400')]:
        altered=copy.deepcopy(config);altered['services']['web']['environment']=environment(altered['services']['web']);altered['services']['web']['environment'][field]=bad
        try:validate(altered)
        except ValueError:checks+=1
        else:raise AssertionError('UNSAFE_HTTP_DEADLINE_POLICY')
    altered=copy.deepcopy(config);altered['services']['web']['tmpfs']=[v for v in altered['services']['web']['tmpfs'] if not v.startswith('/run/aivisiory-http-deadlines:')]
    try:validate(altered)
    except ValueError:checks+=1
    else:raise AssertionError('MISSING_HTTP_DEADLINE_PRIVATE_MOUNT')
    apache=(ROOT/'infra/apache-pilot-budget.conf').read_text();validate_apache(apache);checks+=1
    for key,bad in [('MaxRequestWorkers 4','MaxRequestWorkers 150'),('ServerLimit 4','ServerLimit 256'),('KeepAliveTimeout 2','KeepAliveTimeout 300'),('body=20-60,MinRate=500','body=20,MinRate=500'),('mysqlnd.net_read_timeout 10','mysqlnd.net_read_timeout 86400')]:
        try:validate_apache(apache.replace(key,bad))
        except ValueError:checks+=1
        else:raise AssertionError('UNSAFE_APACHE_POLICY_ACCEPTED')
    result={'status':'PASS','checks':checks,'web':{'memory_bytes':536870912,'memory_and_swap_bytes':536870912,'cpus':1,'pids':64,'logs':{'max_size':'1m','max_files':2}},'web_tmpfs_bytes':134217728,'web_tmpfs_inodes':16384,'runner_budget_preserved':True,'production_and_billing_disabled':True,'applied_to_working_containers':False,'scope':'Candidate merged Compose policy and negative mutations;not Apache load,OS enforcement or deployment acceptance','remaining':['isolated Apache/application load acceptance','HTTP execution deadline and DB-loss guard','web writable layer/uploads/disk budget','host-wide limits']}
    (out/'policy.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps({'status':'PASS','checks':checks}))
if __name__=='__main__':main()
