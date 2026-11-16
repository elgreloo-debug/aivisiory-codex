"""Own temporary Apache, existing image/internal DB, source read-only, no ports/provider calls."""
from pathlib import Path
import html.parser,json,os,secrets,shutil,subprocess,sys,tempfile,time,urllib.request,urllib.error
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_WEB_SMOKE_OUT','verification/web-budget-policy-2026-11-16/apache'))
if any(OUT.iterdir()):raise RuntimeError('NEW_PROOF_REQUIRED')
HEALTH='php scripts/db_ready.php && curl --fail --silent --show-error --max-time 5 "http://127.0.0.1/aivisiory/login?lang=en" >/dev/null'
D=['docker','--host=unix:///var/run/docker.sock'];name='aivisiory-web-budget-'+secrets.token_hex(8);private='/tmp/aivisiory-browser-upload-web-budget.json'
created=False;fixture=False;state=None;envpath=None;checks=[];errors=[];completed=False;last_http_status=None;diagnostics={};redactions=[]

def run(args,timeout=30):
    r=subprocess.run(D+args,capture_output=True,text=True,timeout=timeout)
    if r.returncode:raise RuntimeError('LOCAL_DOCKER_COMMAND_FAILED')
    return r.stdout.strip()

def check(label,ok):
    checks.append({'name':label,'pass':bool(ok)})
    if not ok:raise AssertionError(label)

def support(script,action):
    return json.loads(run(['exec','-w','/var/www/html','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_BROWSER_FIXTURE_PATH='+private,name,'php','tests/support/'+script,action]))

class Config(html.parser.HTMLParser):
    def __init__(self):super().__init__();self.inside=False;self.value=''
    def handle_starttag(self,tag,attrs):
        if tag=='script' and dict(attrs).get('id')=='workspace-config':self.inside=True
    def handle_endtag(self,tag):
        if tag=='script':self.inside=False
    def handle_data(self,text):
        if self.inside:self.value+=text

try:
    if shutil.disk_usage(ROOT).free<128*1024*1024:raise RuntimeError('LOW_DISK')
    app=json.loads(run(['inspect','aivisiory-audit-20261103-scheduler-1']))[0]
    mysql=json.loads(run(['inspect','aivisiory-audit-20261103-mysql-1']))[0]
    networks=list(app['NetworkSettings']['Networks']);check('one existing internal network',len(networks)==1)
    network=networks[0];check('network has no external routing',json.loads(run(['network','inspect',network]))[0]['Internal'])
    ae=dict(x.split('=',1) for x in app['Config']['Env'] if '=' in x);me=dict(x.split('=',1) for x in mysql['Config']['Env'] if '=' in x)
    settings={k:ae[k] for k in ['AIVISIORY_DSN','AIVISIORY_RATE_SECRET']}
    if 'dbname=aivisiory_integration_test;' not in settings['AIVISIORY_DSN']:raise RuntimeError('DISPOSABLE_SCHEMA_REQUIRED')
    settings.update({'AIVISIORY_DB_USER':'aivisiory_test','AIVISIORY_DB_PASSWORD':me['MYSQL_PASSWORD'],'AIVISIORY_ENV':'test','AIVISIORY_PILOT_LIMITS':'YES','AIVISIORY_ENABLE_MOCK_WORKFLOW':'NO','AIVISIORY_GROQ_PRODUCTION_DISPATCH':'DISABLED','AIVISIORY_GROQ_CUSTOMER_BILLING':'DISABLED','AIVISIORY_GROQ_TEST_MODE':'NO'})
    redactions=[v for k,v in settings.items() if ('PASSWORD' in k or 'SECRET' in k) and len(v)>=4]
    fd,envpath=tempfile.mkstemp(prefix='aivisiory-web-budget-env-',dir='/tmp');os.fchmod(fd,0o600)
    with os.fdopen(fd,'w') as stream:
        for key,value in settings.items():
            if any(c in value for c in '\r\n\0'):raise RuntimeError('INVALID_ENV_VALUE')
            stream.write(key+'='+value+'\n')
    run(['create','--name',name,'--network',network,'--memory=512m','--memory-swap=512m','--cpus=1','--pids-limit=64','--log-driver=json-file','--log-opt=max-size=1m','--log-opt=max-file=2','--health-cmd',HEALTH,'--health-interval=15s','--health-timeout=10s','--health-retries=3','--health-start-period=30s','--env-file',envpath,'--mount','type=bind,src='+str(ROOT)+',dst=/var/www/html,readonly','aivisiory-dev:php83','apache2-foreground']);created=True
    os.unlink(envpath);envpath=None;settings.clear();ae.clear();me.clear()
    run(['start',name]);info=json.loads(run(['inspect',name]))[0];host=info['HostConfig']
    check('memory and swap bounded512MiB',host['Memory']==host['MemorySwap']==536870912)
    check('CPU and pids bounded',host['NanoCpus']==1000000000 and host['PidsLimit']==64)
    check('no published ports',not host.get('PortBindings'))
    check('source mount read-only',any(m['Destination']=='/var/www/html' and not m['RW'] for m in info['Mounts']))
    check('logs rotated',host['LogConfig']=={'Type':'json-file','Config':{'max-size':'1m','max-file':'2'}})
    kernel=run(['exec',name,'sh','-c','cat /sys/fs/cgroup/memory.max /sys/fs/cgroup/cpu.max /sys/fs/cgroup/pids.max']).splitlines()
    check('actual cgroup values',kernel==['536870912','100000 100000','64'])
    address=info['NetworkSettings']['Networks'][network]['IPAddress'];base='http://'+address+'/aivisiory'
    opener=urllib.request.build_opener(urllib.request.ProxyHandler({}))
    for attempt in range(40):
        try:
            with opener.open(base+'/login?lang=en',timeout=2) as response:
                if response.status==200:break
        except OSError as error:last_http_status=getattr(error,'code',None);time.sleep(.1)
    else:
        diagnostics['last_http_status']=last_http_status
        log=run(['logs','--tail','25',name]);
        # Docker logs also use stderr; never persist raw environment values.
        lr=subprocess.run(D+['logs','--tail','25',name],capture_output=True,text=True,timeout=10);log=(lr.stdout+lr.stderr)[-6000:]
        for value in redactions:log=log.replace(value,'[REDACTED]')
        diagnostics['apache_log']=log
        diagnostics['state']=json.loads(run(['inspect','--format','{{json .State}}',name]))
        raise RuntimeError('APACHE_NOT_READY')
    check('Apache login200',True)
    check('combined DB and Apache HTTP health succeeds','DB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
    state=support('BrowserUploadFixture.php','create');fixture=True;project=state['projects'][0]
    # The trusted CLI fixture runs as container root so test-only sources may remain private.
    # Transfer only its own temporary session/state to the actual Apache account.
    sessiondir=run(['exec',name,'php','-r','echo session_save_path()?:sys_get_temp_dir();'])
    if not sessiondir.startswith('/') or '/' in state['session']:raise RuntimeError('FIXTURE_SESSION_PATH')
    run(['exec',name,'chown','www-data:www-data',private,sessiondir+'/sess_'+state['session']])
    headers={'Cookie':'PHPSESSID='+state['session']}
    with opener.open(urllib.request.Request(base+'/analysis-workspace?project_id='+str(project)+'&lang=en',headers=headers),timeout=10) as response:
        parser=Config();parser.feed(response.read().decode());config=json.loads(parser.value);check('authenticated workspace200',response.status==200)
    payload={'csrf':config['csrf'],'project_id':project,'report_kind':'service','service':'decline_detection','data':{'history':[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':50}]},'request_key':secrets.token_hex(16),'lang':'en'}
    def post():
        request=urllib.request.Request(base+'/api/local-reports',data=json.dumps(payload).encode(),headers=dict(headers,**{'Content-Type':'application/json'}),method='POST')
        with opener.open(request,timeout=15) as response:return response.status,json.loads(response.read())
    code,saved=post();check('real Apache analysis saves',code==201 and saved['replayed'] is False and saved['charged_cents']==0)
    code,replayed=post();check('same request replays without charge',code==200 and replayed['replayed'] and replayed['report_id']==saved['report_id'])
    with opener.open(urllib.request.Request(base+'/api/local-reports?project_id='+str(project)+'&report_kind=service&report_id='+str(saved['report_id']),headers=headers),timeout=10) as response:check('saved report reads200',response.status==200)
    check('container survived real requests',json.loads(run(['inspect',name]))[0]['State']['Running'])
    completed=True
finally:
    if fixture:
        try:support('SyncAdmissionHttpFixture20261115.php','cleanup');support('BrowserUploadFixture.php','cleanup');checks.append({'name':'own fixture cleanup','pass':True})
        except Exception:errors.append('OWN_FIXTURE_CLEANUP_FAILED')
    if created:
        try:run(['rm','-f',name]);checks.append({'name':'own temporary Apache removed','pass':True})
        except Exception:errors.append('OWN_CONTAINER_CLEANUP_FAILED')
    if envpath and os.path.exists(envpath):os.unlink(envpath)
    proof={'completed':completed,'diagnostics':diagnostics,'checks':checks,'cleanup_errors':errors,'provider_calls':0,'customer_charges':0,'existing_containers_restarted':False,'scope':'Short isolated Apache real application smoke,cgroup readback,source read-only,no published ports,existing disposable MySQL;not sustained load/OOM/disk/production rollout'}
    if errors and state:proof['own_fixture_ids']={k:state[k] for k in ['tenant','user','projects']}
    (OUT/'apache.json').write_text(json.dumps(proof,indent=2)+'\n')
    if errors:raise RuntimeError('CLEANUP_REQUIRES_REVIEW')
print(json.dumps({'status':'PASS','checks':len(checks)}))
