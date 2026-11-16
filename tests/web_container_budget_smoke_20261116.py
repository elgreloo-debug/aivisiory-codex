"""Own temporary Apache, existing image/internal DB, source read-only, no ports/provider calls."""
from pathlib import Path
import concurrent.futures,html.parser,json,os,secrets,shutil,subprocess,sys,tempfile,time,urllib.request,urllib.error,threading,socket
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_WEB_SMOKE_OUT','verification/web-budget-policy-2026-11-16/apache'))
if any(OUT.iterdir()):raise RuntimeError('NEW_PROOF_REQUIRED')
HEALTH='php scripts/db_ready.php && curl --fail --silent --show-error --max-time 5 "http://127.0.0.1/aivisiory/login?lang=en" >/dev/null'
D=['docker','--host=unix:///var/run/docker.sock'];name='aivisiory-web-budget-'+secrets.token_hex(8);private='/tmp/aivisiory-browser-upload-web-budget.json'
created=False;fixture=False;state=None;envpath=None;checks=[];errors=[];completed=False;last_http_status=None;diagnostics={};redactions=[];load_result=None;saturation_result=None;body_result=None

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
    run(['create','--name',name,'--network',network,'--memory=512m','--memory-swap=512m','--cpus=1','--pids-limit=64','--log-driver=json-file','--log-opt=max-size=1m','--log-opt=max-file=2','--health-cmd',HEALTH,'--health-interval=15s','--health-timeout=10s','--health-retries=3','--health-start-period=30s','--env-file',envpath,'--mount','type=bind,src='+str(ROOT)+',dst=/var/www/html,readonly','--mount','type=bind,src='+str(ROOT/'infra/apache-pilot-budget.conf')+',dst=/etc/apache2/conf-enabled/zz-aivisiory-pilot-budget.conf,readonly','aivisiory-dev:php83','apache2-foreground']);created=True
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
    check('Apache config syntax','Syntax OK' in run(['exec',name,'sh','-c','apache2ctl -t 2>&1']))
    if os.getenv('AIVISIORY_WEB_PARALLEL')=='YES':
        # Selected small saved-report read/replay profile, no new report or provider per cycle.
        barrier=threading.Barrier(8);deadline=time.monotonic()+60;failures=[];samples=[]
        def client():
            local=urllib.request.build_opener(urllib.request.ProxyHandler({}));counts={'read200':0,'replay200':0,'busy429':0};latencies=[];barrier.wait(timeout=10)
            while time.monotonic()<deadline:
                started=time.monotonic()
                with local.open(urllib.request.Request(base+'/api/local-reports?project_id='+str(project)+'&report_kind=service&report_id='+str(saved['report_id']),headers=headers),timeout=10) as response:
                    if response.status!=200:raise RuntimeError('READ_FAILED')
                    response.read();counts['read200']+=1
                req=urllib.request.Request(base+'/api/local-reports',data=json.dumps(payload).encode(),headers=dict(headers,**{'Content-Type':'application/json'}),method='POST')
                try:
                    with local.open(req,timeout=10) as response:
                        body=json.loads(response.read())
                        if response.status!=200 or not body['replayed'] or body['report_id']!=saved['report_id']:raise RuntimeError('REPLAY_FAILED')
                        counts['replay200']+=1
                except urllib.error.HTTPError as error:
                    body=json.loads(error.read())
                    if error.code!=429 or body.get('error')!='SYNCHRONOUS_ANALYSIS_BUSY' or error.headers.get('Retry-After')!='1':raise RuntimeError('UNEXPECTED_BUSY_RESPONSE')
                    counts['busy429']+=1
                latencies.append(time.monotonic()-started);time.sleep(.2)
            return counts,latencies
        def sample():
            raw=run(['exec',name,'php','-r','$p=[];foreach(glob("/proc/[0-9]*/comm") as $f)if(trim((string)@file_get_contents($f))==="apache2")$p[]=basename(dirname($f));echo json_encode(["apache_processes"=>count($p),"memory_bytes"=>(int)file_get_contents("/sys/fs/cgroup/memory.current"),"pids"=>(int)file_get_contents("/sys/fs/cgroup/pids.current"),"memory_events"=>file_get_contents("/sys/fs/cgroup/memory.events")]);'])
            return json.loads(raw)
        started=time.monotonic()
        with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
            futures=[pool.submit(client) for _ in range(8)]
            while not all(f.done() for f in futures):
                samples.append(sample());time.sleep(5)
            totals={'read200':0,'replay200':0,'busy429':0};latencies=[]
            for future in futures:
                counts,times=future.result()
                for key,value in counts.items():totals[key]+=value
                latencies.extend(times)
        elapsed=time.monotonic()-started
        check('parallel profile lasts60s',elapsed>=60)
        check('parallel successful reads and replay',totals['read200']>0 and totals['replay200']>0)
        check('Apache prefork cap observed',all(1<=s['apache_processes']<=5 for s in samples))
        check('memory and pids remained bounded',all(s['memory_bytes']<=536870912 and s['pids']<=64 for s in samples))
        check('no cgroup OOM kill',all('oom_kill 0' in s['memory_events'] for s in samples))
        check('one saved report after load',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==1)
        check('health after parallel load','DB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
        times=sorted(latencies);load_result={'seconds':round(elapsed,3),'clients':8,'totals':totals,'cycles':len(times),'pair_p95_seconds':round(times[max(0,int(len(times)*.95)-1)],3),'pair_max_seconds':round(max(times),3),'samples':samples,'scope':'Small saved report reads/idempotent replay on one synthetic project;not fresh/max-report computation or production SLA'}
    if os.getenv('AIVISIORY_WEB_SATURATION')=='YES':
        sockets=[];observed=[];began=time.monotonic()
        try:
            for _ in range(8):
                connection=socket.create_connection((address,80),timeout=2);connection.settimeout(13);connection.sendall(b'GET /aivisiory/login?lang=en HTTP/1.1\r\nHost: localhost\r\nX-Own-Probe: ');sockets.append(connection)
            for _ in range(8):
                count=int(run(['exec',name,'php','-r','$n=0;foreach(glob("/proc/[0-9]*/comm") as $f)if(trim((string)@file_get_contents($f))==="apache2")$n++;echo $n;']))
                observed.append(count);time.sleep(.5)
            check('saturation reaches four prefork workers',max(observed)==5)
            check('saturation never exceeds prefork cap',all(1<=n<=5 for n in observed))
            response=sockets[0].recv(4096);elapsed=time.monotonic()-began
            check('incomplete header receives408',b' 408 ' in response.split(b'\r\n',1)[0])
            check('header timeout bounded',8<=elapsed<15)
            saturation_result={'connections':8,'max_apache_processes_including_parent':max(observed),'first_header_timeout_seconds':round(elapsed,3),'http_status':408,'scope':'Own local incomplete-header sockets;not a distributed DoS or whole-request CPU deadline'}
        finally:
            for connection in sockets:connection.close()
        check('health recovers after header saturation','DB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
    if os.getenv('AIVISIORY_WEB_BODY_TIMEOUT')=='YES':
        complete=b'email='+b'x'*7994;control_started=time.monotonic()
        req=urllib.request.Request(base+'/login?lang=en',data=complete,headers={'Content-Type':'application/x-www-form-urlencoded'},method='POST')
        try:
            with opener.open(req,timeout=5) as control:control_status=control.status;control.read()
        except urllib.error.HTTPError as control:control_status=control.code;control.read()
        check('complete8k body reaches CSRF guard',control_status==403 and time.monotonic()-control_started<5)
        began=time.monotonic()
        with socket.create_connection((address,80),timeout=2) as connection:
            connection.settimeout(25)
            connection.sendall(b'POST /aivisiory/login?lang=en HTTP/1.1\r\nHost: localhost\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: 8000\r\nConnection: close\r\n\r\nemail=')
            response=connection.recv(4096);elapsed=time.monotonic()-began
        status=int(response.split(b'\r\n',1)[0].split()[1])
        body_result={'seconds':round(elapsed,3),'status':status,'status_line':response.split(b'\r\n',1)[0].decode('ascii',errors='replace'),'bytes_declared':8000,'bytes_sent':6}
        # Stay below the login16KiB contract and verify timeout independently of CSRF refusal.
        logs=subprocess.run(D+['logs','--tail','30',name],capture_output=True,text=True,timeout=10)
        timeout_lines=[line for line in (logs.stdout+logs.stderr).splitlines() if 'reqtimeout:' in line and 'Request body read timeout' in line]
        for value in redactions:timeout_lines=[line.replace(value,'[REDACTED]') for line in timeout_lines]
        body_result['timeout_log']=timeout_lines;body_result['complete_body_status']=control_status
        check('body failure is logged read timeout',bool(timeout_lines))
        check('stalled body still refuses missing CSRF',status==403)
        check('body inactivity timeout bounded',18<=elapsed<25)
        check('health recovers after body timeout','DB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
        body_result['scope']='Own8k form within login16KiB limit;complete body403 immediately,stalled body403 after logged20s read timeout. Maximum60s configured,not tested by this inactivity probe;not a CPU execution deadline.'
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
    proof={'completed':completed,'parallel_profile':load_result,'saturation_profile':saturation_result,'body_timeout_profile':body_result,'diagnostics':diagnostics,'checks':checks,'cleanup_errors':errors,'provider_calls':0,'customer_charges':0,'existing_containers_restarted':False,'scope':'Short isolated Apache real application smoke,cgroup readback,source read-only,no published ports,existing disposable MySQL;not sustained load/OOM/disk/production rollout'}
    if errors and state:proof['own_fixture_ids']={k:state[k] for k in ['tenant','user','projects']}
    (OUT/'apache.json').write_text(json.dumps(proof,indent=2)+'\n')
    if errors:raise RuntimeError('CLEANUP_REQUIRES_REVIEW')
print(json.dumps({'status':'PASS','checks':len(checks)}))
