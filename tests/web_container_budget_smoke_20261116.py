"""Own temporary Apache, existing image/internal DB, source read-only, no ports/provider calls."""
from pathlib import Path
import concurrent.futures,re,hashlib,html.parser,json,os,secrets,shutil,subprocess,sys,tempfile,time,urllib.request,urllib.error,urllib.parse,threading,socket,http.client,http.cookiejar
ROOT=Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'scripts'))
from proof_output_guard import output_directory
OUT=output_directory(ROOT,os.getenv('AIVISIORY_WEB_SMOKE_OUT','verification/web-budget-policy-2026-11-16/apache'))
if any(OUT.iterdir()):raise RuntimeError('NEW_PROOF_REQUIRED')
HEALTH='php scripts/web_ready.php'
LEGACY_HEALTH='php scripts/db_ready.php && curl --fail --silent --show-error --max-time 5 "http://127.0.0.1/aivisiory/login?lang=en" >/dev/null'
D=['docker','--host=unix:///var/run/docker.sock'];name='aivisiory-web-budget-'+secrets.token_hex(8);private='/tmp/aivisiory-browser-upload-web-budget.json'
wall_ack=os.getenv('AIVISIORY_WEB_WALL_ACK')=='YES'
beforewrite=os.getenv('AIVISIORY_WEB_BEFORE_WRITE_DISCONNECT')=='YES'
precommit=os.getenv('AIVISIORY_WEB_PRECOMMIT_DISCONNECT')=='YES' or beforewrite
proxy_created=False;proxy_name='aivisiory-db-ack-'+secrets.token_hex(8);commit_drop_key=secrets.token_hex(16);commit_ack_result=None;browser_pending_result=None;health_session_result=None;wall_deadline_result=None;fresh_result=None;parallel_fresh_result=None;additional_routes_result=None
created=False;fixture=False;state=None;envpath=None;checks=[];errors=[];completed=False;last_http_status=None;diagnostics={};redactions=[];load_result=None;saturation_result=None;body_result=None;truncated_result=None;framing_result=None;job_framing_result=None;tmpfs_result=None;full_storage_result=None;low_storage_result=None;max_content_result=None;db_read_timeout_result=None

def run(args,timeout=30):
    r=subprocess.run(D+args,capture_output=True,text=True,timeout=timeout)
    if r.returncode:raise RuntimeError('LOCAL_DOCKER_COMMAND_FAILED')
    return r.stdout.strip()

def check(label,ok):
    checks.append({'name':label,'pass':bool(ok)})
    if not ok:raise AssertionError(label)

def support(script,action,*args):
    return json.loads(run(['exec','-w','/var/www/html','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_BROWSER_FIXTURE_PATH='+private,name,'php','tests/support/'+script,action,*map(str,args)]))

class Config(html.parser.HTMLParser):
    def __init__(self):super().__init__();self.inside=False;self.value=''
    def handle_starttag(self,tag,attrs):
        if tag=='script' and dict(attrs).get('id')=='workspace-config':self.inside=True
    def handle_endtag(self,tag):
        if tag=='script':self.inside=False
    def handle_data(self,text):
        if self.inside:self.value+=text

try:
    if os.getenv('AIVISIORY_WEB_HEALTH_FAILURE_CLEANUP')=='YES' and (os.getenv('AIVISIORY_WEB_HEALTH_SESSIONS')!='YES' or os.getenv('AIVISIORY_WEB_DB_READ_DRILL')=='YES'):raise RuntimeError('INVALID_HEALTH_DRILL_COMBINATION')
    if os.getenv('AIVISIORY_WEB_MAX_SUSTAINED')=='YES' and not (os.getenv('AIVISIORY_WEB_MAX_CONTENT')=='YES' and os.getenv('AIVISIORY_WEB_PARALLEL')=='YES'):raise RuntimeError('MAX_SUSTAINED_REQUIRES_MAX_CONTENT_AND_PARALLEL')
    from local_capacity_budget_20261116 import inspect as capacity_inspect
    capacity=capacity_inspect('parallel_fresh_maximum' if os.getenv('AIVISIORY_WEB_PARALLEL_FRESH')=='YES' else 'fresh_maximum' if os.getenv('AIVISIORY_WEB_FRESH_MAX_ENDURANCE')=='YES' else 'apache_smoke')
    diagnostics['capacity_preflight']=capacity
    if not capacity['admitted']:raise RuntimeError('LOCAL_TEST_CAPACITY_REQUIRED')
    if (os.getenv('AIVISIORY_WEB_TMPFS_DRILL')=='YES' or os.getenv('AIVISIORY_WEB_TMPFS_FULL')=='YES' or os.getenv('AIVISIORY_WEB_STORAGE_LOW')=='YES'):
        available=int(next(line.split()[1] for line in Path('/proc/meminfo').read_text().splitlines() if line.startswith('MemAvailable:')))*1024
        if available<768*1048576:raise RuntimeError('LOW_MEMORY_FOR_OWN_TMPFS_PROBE')
    app=json.loads(run(['inspect','aivisiory-audit-20261103-scheduler-1']))[0]
    mysql=json.loads(run(['inspect','aivisiory-audit-20261103-mysql-1']))[0]
    networks=list(app['NetworkSettings']['Networks']);check('one existing internal network',len(networks)==1)
    network=networks[0];check('network has no external routing',json.loads(run(['network','inspect',network]))[0]['Internal'])
    ae=dict(x.split('=',1) for x in app['Config']['Env'] if '=' in x);me=dict(x.split('=',1) for x in mysql['Config']['Env'] if '=' in x)
    settings={k:ae[k] for k in ['AIVISIORY_DSN','AIVISIORY_RATE_SECRET']}
    if 'dbname=aivisiory_integration_test;' not in settings['AIVISIORY_DSN']:raise RuntimeError('DISPOSABLE_SCHEMA_REQUIRED')
    settings.update({'AIVISIORY_DB_USER':'aivisiory_test','AIVISIORY_DB_PASSWORD':me['MYSQL_PASSWORD'],'AIVISIORY_ENV':'test','AIVISIORY_PILOT_LIMITS':'YES','AIVISIORY_ENABLE_MOCK_WORKFLOW':'NO','AIVISIORY_GROQ_PRODUCTION_DISPATCH':'DISABLED','AIVISIORY_GROQ_CUSTOMER_BILLING':'DISABLED','AIVISIORY_GROQ_TEST_MODE':'NO'})
    redactions=[v for k,v in settings.items() if ('PASSWORD' in k or 'SECRET' in k) and len(v)>=4]
    if os.getenv('AIVISIORY_WEB_STORAGE_CONTROL')=='YES':settings['AIVISIORY_LARGE_DATASET_ENABLED']='YES'
    if os.getenv('AIVISIORY_WEB_DB_READ_DRILL')=='YES':settings['AIVISIORY_WEB_DB_READ_DRILL']='YES'
    if os.getenv('AIVISIORY_WEB_COMMIT_ACK_LOSS')=='YES' or precommit or wall_ack or os.getenv('AIVISIORY_WEB_ADDITIONAL_ROUTES')=='YES':
        match=re.search(r'(?:^|;)host=([^;]+)',settings['AIVISIORY_DSN'][6:])
        if not match:raise RuntimeError('OWN_PROXY_UPSTREAM_REQUIRED')
        run(['create','--name',proxy_name,'--network',network,'--memory=64m','--memory-swap=64m','--user',str(os.getuid())+':'+str(os.getgid()),'--cpus=.25','--pids-limit=32','--read-only','--cap-drop=ALL','--security-opt=no-new-privileges:true','--log-driver=json-file','--log-opt=max-size=1m','--log-opt=max-file=1','--env','AIVISIORY_COMMIT_ACK_DRILL=YES','--env','UPSTREAM_HOST='+match.group(1),'--env','TARGET_REQUEST_KEY='+commit_drop_key,'--env','OWN_PROXY_FAULT_MODE='+('disconnect_before_write' if beforewrite else ('disconnect_before_commit' if precommit else 'commit_ack_loss')),'--mount','type=bind,src='+str(ROOT/'tests/fixtures/mysql_commit_ack_proxy_20261116.py')+',dst=/tmp/own_commit_ack_proxy.py,readonly','aivisiory-dev:php83','python3','-B','/tmp/own_commit_ack_proxy.py']);proxy_created=True
        run(['start',proxy_name])
        for attempt in range(30):
            if 'OWN_PROXY_READY' in run(['logs',proxy_name]):break
            time.sleep(.1)
        else:raise RuntimeError('OWN_PROXY_NOT_READY')
        settings['AIVISIORY_DSN']=re.sub(r'host=[^;]+','host='+proxy_name,settings['AIVISIORY_DSN'],count=1)
    if os.getenv('AIVISIORY_WEB_HEALTH_FAILURE_CLEANUP')=='YES':settings['AIVISIORY_HEALTH_CORRUPT_DRILL']='YES'
    if os.getenv('AIVISIORY_WEB_WALL_DEADLINE')=='YES' or os.getenv('AIVISIORY_WEB_WALL_REGRESSION')=='YES' or os.getenv('AIVISIORY_WEB_WALL_POLICY')=='YES':settings.update({'AIVISIORY_HTTP_DEADLINE_ENABLED':'YES','AIVISIORY_HTTP_DEADLINE_SECONDS':os.getenv('AIVISIORY_OWN_DEADLINE_SECONDS','2' if os.getenv('AIVISIORY_WEB_WALL_DEADLINE')=='YES' else '30'),'AIVISIORY_HTTP_DEADLINE_DRILL':'YES'})
    fd,envpath=tempfile.mkstemp(prefix='aivisiory-web-budget-env-',dir='/tmp');os.fchmod(fd,0o600)
    with os.fdopen(fd,'w') as stream:
        for key,value in settings.items():
            if any(c in value for c in '\r\n\0'):raise RuntimeError('INVALID_ENV_VALUE')
            stream.write(key+'='+value+'\n')
    probe_mount=['--mount','type=bind,src='+str(ROOT/'tests/fixtures/web_db_read_timeout_20261116.php')+',dst=/var/www/html/public/logout.php,readonly'] if os.getenv('AIVISIORY_WEB_DB_READ_DRILL')=='YES' else []
    if os.getenv('AIVISIORY_WEB_HEALTH_FAILURE_CLEANUP')=='YES':probe_mount=['--mount','type=bind,src='+str(ROOT/'public/login.php')+',dst=/var/www/html/public/logout.php,readonly','--mount','type=bind,src='+str(ROOT/'tests/fixtures/health_login_corrupt_second_get_20261116.php')+',dst=/var/www/html/public/login.php,readonly']
    if os.getenv('AIVISIORY_WEB_WALL_DEADLINE')=='YES' or os.getenv('AIVISIORY_WEB_WALL_POLICY')=='YES':probe_mount=['--mount','type=bind,src='+str(ROOT/'tests/fixtures/http_wall_deadline_probe_20261116.php')+',dst=/var/www/html/public/logout.php,readonly']
    run(['create','--name',name,'--network',network,'--memory=512m','--memory-swap=512m','--cpus=1','--pids-limit=64','--tmpfs','/tmp:rw,nosuid,nodev,noexec,size=128m,nr_inodes=16384,mode=1777','--tmpfs','/run/aivisiory-http-deadlines:rw,nosuid,nodev,noexec,size=1m,nr_inodes=256,mode=0700,uid=33,gid=33','--log-driver=json-file','--log-opt=max-size=1m','--log-opt=max-file=2','--health-cmd','exec '+HEALTH,'--health-interval=1h' if (os.getenv('AIVISIORY_WEB_HEALTH_FAILURE_CLEANUP')=='YES' or os.getenv('AIVISIORY_WEB_WALL_DEADLINE')=='YES' or os.getenv('AIVISIORY_WEB_ADDITIONAL_ROUTES')=='YES') else '--health-interval=15s','--health-timeout=10s','--health-retries=3','--health-start-period=30s','--env-file',envpath,'--mount','type=bind,src='+str(ROOT)+',dst=/var/www/html,readonly','--mount','type=bind,src='+str(ROOT/'infra/apache-pilot-budget.conf')+',dst=/etc/apache2/conf-enabled/zz-aivisiory-pilot-budget.conf,readonly',*probe_mount,'aivisiory-dev:php83','apache2-foreground']);created=True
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
    check('combined DB and Apache HTTP health succeeds','WEB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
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
    if os.getenv('AIVISIORY_WEB_MAX_CONTENT')=='YES':
        from datetime import date,timedelta
        v=9007199254740991;history=[]
        for day in range(365):
            history.append({'date':(date(2024,1,1)+timedelta(days=day)).isoformat(),'value':v});v=v//2 if v else 9007199254740991
        payload['data']={'history':history,'content_context':{'page_url':'https://example.com/'+('a'*2028),'metric':'clicks','unit':'count','timezone':'UTC','period':'day','complete':True,'source':'USER_DECLARED'}}
    def post():
        request=urllib.request.Request(base+'/api/local-reports',data=json.dumps(payload).encode(),headers=dict(headers,**{'Content-Type':'application/json'}),method='POST')
        with opener.open(request,timeout=15) as response:return response.status,json.loads(response.read())
    code,saved=post();check('real Apache analysis saves',code==201 and saved['replayed'] is False and saved['charged_cents']==0)
    code,replayed=post();check('same request replays without charge',code==200 and replayed['replayed'] and replayed['report_id']==saved['report_id'])
    with opener.open(urllib.request.Request(base+'/api/local-reports?project_id='+str(project)+'&report_kind=service&report_id='+str(saved['report_id']),headers=headers),timeout=10) as response:check('saved report reads200',response.status==200)
    if os.getenv('AIVISIORY_WEB_COMMIT_ACK_LOSS')=='YES' or precommit:
        old_id=saved['report_id'];count_before=support('SyncAdmissionHttpFixture20261115.php','count')['reports'];payload['request_key']=commit_drop_key
        began=time.monotonic()
        try:post();raise AssertionError('COMMIT_ACK_WAS_NOT_LOST')
        except urllib.error.HTTPError as response:
            answer=json.loads(response.read());elapsed=time.monotonic()-began
            check('own transaction fault returns sanitized503',response.code==503 and answer=={'error':'SERVICE_UNAVAILABLE'} and (elapsed<5 if precommit else 8<=elapsed<=13))
        count_after=support('SyncAdmissionHttpFixture20261115.php','count')['reports'];check('server report count matches precommit or lost-ack fault',count_after==(count_before if precommit else count_before+1))
        events=[json.loads(line) for line in run(['logs',proxy_name]).splitlines()]
        check('only one own fault event',sum(e.get('event')==('OWN_DISCONNECT_BEFORE_WRITE' if beforewrite else ('OWN_DISCONNECT_BEFORE_COMMIT' if precommit else 'COMMIT_OK_ACK_DROPPED')) for e in events)==1)
        code,saved=post();check('explicit same-key retry reconciles transaction outcome',code==(201 if precommit else 200) and saved['replayed'] is (not precommit) and saved['report_id']!=old_id and saved['charged_cents']==0)
        check('retry does not duplicate report',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==count_before+1)
        original=payload['data']['history'][1]['value'];payload['data']['history'][1]['value']=original-1
        try:post();raise AssertionError('CHANGED_RETRY_NOT_REJECTED')
        except urllib.error.HTTPError as response:
            answer=json.loads(response.read());check('changed body with committed key remains conflict',response.code==409 and answer.get('error')=='IDEMPOTENCY_CONFLICT')
        payload['data']['history'][1]['value']=original
        check('conflicting retry does not duplicate report',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==count_before+1)
        with opener.open(urllib.request.Request(base+'/api/local-reports?'+urllib.parse.urlencode({'project_id':project,'report_kind':'service','report_id':saved['report_id']}),headers=headers),timeout=5) as response:check('reconciled report readable',response.status==200)
        check('readiness after lost acknowledgment','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
        commit_ack_result={'seconds_to_failure':round(elapsed,3),'reports_before':count_before,'reports_after_failed_http':count_after,'after_retry':count_before+1,'fault_mode':'disconnect_before_write' if beforewrite else ('disconnect_before_commit' if precommit else 'commit_ack_loss'),'drop_events':events,'scope':'Own MySQL disconnect before COMMIT or lost committed OK after own key,HTTP503 then explicit same-key retry;no customer charges or providers,not all transaction types'}
    if os.getenv('AIVISIORY_WEB_MAX_CONTENT')=='YES':
        expected=sum(a['value']>0 and b['value']*5<=a['value']*4 for a,b in zip(history,history[1:]));check('independent integer oracle358',expected==358)
        max_content_result={'input_url_bytes':len(payload['data']['content_context']['page_url'].encode()),'input_points':len(history),'scope':'365 points/2048byteURL via real Apache512MiB;three locales,no PDF or sustained load','profiles':[]}
        for locale in ['en','ru','ua']:
            started=time.monotonic()
            if locale!='en':
                payload['lang']=locale;payload['request_key']=secrets.token_hex(16);code,saved=post();check(locale+' maximum HTTP201',code==201 and saved['charged_cents']==0)
            with opener.open(urllib.request.Request(base+'/api/local-reports?'+urllib.parse.urlencode({'project_id':project,'report_kind':'service','report_id':saved['report_id']}),headers=headers),timeout=15) as response:
                body=response.read();wrapper=json.loads(body);report=wrapper['result']
            check(locale+' full signal count and recommendations',report['metrics']['points_checked']==365 and report['metrics']['alerts']==expected and len(report['checks'])==expected and len(report['recommendations'])==expected)
            check(locale+' first and last signal preserved',report['detail']['alerts'][0]['date']=='2024-01-02' and report['detail']['alerts'][-1]['date']=='2024-12-30')
            check(locale+' source context preserved',report['detail']['content_context']==payload['data']['content_context'])
            code,replayed=post();check(locale+' maximum replay remains idempotent',code==200 and replayed['replayed'] and replayed['report_id']==saved['report_id'])
            max_content_result['profiles'].append({'locale':locale,'response_bytes':len(body),'measured_phase':'read_replay' if locale=='en' else 'save_read_replay','seconds_measured_phase':round(time.monotonic()-started,3),'alerts':expected})
        stats=json.loads(run(['exec',name,'php','-r','echo json_encode(["memory_peak_bytes"=>(int)file_get_contents("/sys/fs/cgroup/memory.peak"),"memory_events"=>file_get_contents("/sys/fs/cgroup/memory.events")]);']))
        check('maximum HTTP requests fit cgroup without OOM',stats['memory_peak_bytes']<=536870912 and 'oom_kill 0' in stats['memory_events'])
        max_content_result['cgroup']=stats
        check('readiness after maximum report','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
    check('Apache config syntax','Syntax OK' in run(['exec',name,'sh','-c','apache2ctl -t 2>&1']))
    if os.getenv('AIVISIORY_WEB_ADDITIONAL_ROUTES')=='YES':
        if not proxy_created:raise RuntimeError('OWN_PROXY_REQUIRED')
        local_body={'csrf':config['csrf'],'project_id':project,'service':'decline_detection','input':{'history':[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':50}]},'lang':'en'}
        routes=[('project-urls','GET',None),('offline-jobs','GET',None),('local-analyze','POST',local_body)]
        def route_request(route,method,body=None,auth=True,pid=None):
            query={'project_id':project if pid is None else pid}
            if route=='offline-jobs':query['action']='list'
            hdr=dict(headers) if auth else {}
            if method=='POST':
                hdr['Content-Type']='application/json';body=dict(body or {});body['project_id']=query['project_id'];data=json.dumps(body).encode()
            else:data=None
            req=urllib.request.Request(base+'/api/'+route+'?'+urllib.parse.urlencode(query),data=data,headers=hdr,method=method)
            try:
                with opener.open(req,timeout=6) as response:return response.status,json.loads(response.read()),response.headers
            except urllib.error.HTTPError as e:return e.code,json.loads(e.read()),e.headers
        for route,method,body in routes:
            status,result,hdr=route_request(route,method,body);check(route+' valid authenticated request',status==200)
            if route=='local-analyze':check('legacy analysis never charges',result['billing_status']=='NOT_BILLABLE' and result['charged_cents']==0)
            status,result,hdr=route_request(route,method,body,auth=False);check(route+' anonymous401',status==401 and result=={'error':'UNAUTHENTICATED'})
            status,result,hdr=route_request(route,method,body,pid=project+1000000);check(route+' unauthorized project403',status==403 and result=={'error':'FORBIDDEN'})
        for route,body in [('local-analyze',local_body),('offline-jobs',{'csrf':'invalid','project_id':project,'action':'enqueue','job_id':'own-invalid-csrf'})]:
            bad=dict(body);bad['csrf']='invalid';status,result,hdr=route_request(route,'POST',bad);check(route+' bad CSRF403',status==403 and result=={'error':'FORBIDDEN'})
        original_payload=json.loads(json.dumps(payload));payload['data']['content_context']={'page_url':'https://example.com/http-p05','metric':'clicks','unit':'count','timezone':'UTC','period':'day','complete':True,'source':'USER_DECLARED'};payload['request_key']=secrets.token_hex(16)
        status,content_saved=post();check('content report source saved for bridge',status==201)
        bridge={'csrf':config['csrf'],'action':'from_report','report_id':content_saved['report_id'],'data':payload['data'],'lang':'en'}
        status,prepared,hdr=route_request('offline-jobs','POST',bridge);check('HTTP P05 content branch prepares job',status==200 and prepared['job']['status']=='VALIDATED' and prepared['charged_cents']==0)
        status,replayed,hdr=route_request('offline-jobs','POST',bridge);check('HTTP prepared job replay stable',status==200 and replayed['job']==prepared['job'])
        changed=json.loads(json.dumps(bridge));changed['data']['history'][1]['value']=40
        status,result,hdr=route_request('offline-jobs','POST',changed);check('HTTP changed source cannot prepare job',status==409 and result=={'error':'JOB_CONFLICT'})
        status,result,hdr=route_request('offline-jobs','POST',bridge,pid=state['projects'][1]);check('HTTP report from other project404',status==404 and result=={'error':'NOT_FOUND'})
        support('SyncAdmissionHttpFixture20261115.php','release-own-report-job',content_saved['report_id']);support('SyncAdmissionHttpFixture20261115.php','release-own-report',content_saved['report_id']);payload=original_payload
        support('SyncAdmissionHttpFixture20261115.php','worker-hold')
        try:
            for locale in ['en','ru','ua']:
                busy=dict(local_body,lang=locale);status,result,hdr=route_request('local-analyze','POST',busy)
                check(locale+' legacy route respects active worker budget',status==429 and result.get('error')=='SYNCHRONOUS_ANALYSIS_BUSY' and bool(result.get('message')) and hdr.get('Retry-After')=='1')
            status,result,hdr=route_request('local-analyze','POST',local_body,pid=state['projects'][1]);check('legacy other project remains available',status==200)
        finally:support('SyncAdmissionHttpFixture20261115.php','worker-stop')
        check('legacy slot released after response',route_request('local-analyze','POST',local_body)[0]==200)
        expiries=[]
        for route,method,body in routes:
            holder=subprocess.Popen(D+['exec','-i','-w','/var/www/html','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_BROWSER_FIXTURE_PATH='+private,name,'php','tests/fixtures/http_session_holder_20261116.php'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
            try:
                check(route+' own session held',holder.stdout.readline().strip()=='LOCKED')
                began=time.monotonic();aborted=False
                try:route_request(route,method,body)
                except (OSError,http.client.HTTPException):aborted=True
                elapsed=time.monotonic()-began;check(route+' deadline covers session wait',aborted and 1.5<=elapsed<5)
                check(route+' unrelated session holder alive',holder.poll() is None);expiries.append({'route':route,'seconds':round(elapsed,3)})
            finally:
                if holder.poll() is None:holder.stdin.write('release\n');holder.stdin.flush()
                holder.communicate(timeout=5)
            check(route+' recovers after expired request',route_request(route,method,body)[0]==200)
        run(['stop','--time','1',proxy_name]);unavailable=[]
        try:
            for route,method,body in routes:
                status,result,hdr=route_request(route,method,body)
                expected_error='LOCAL_ANALYSIS_UNAVAILABLE' if route=='local-analyze' else 'SERVICE_UNAVAILABLE'
                check(route+' DB unavailable sanitized503',status==503 and result=={'error':expected_error});unavailable.append(route)
        finally:
            run(['start',proxy_name])
            for attempt in range(40):
                try:
                    if route_request('project-urls','GET')[0]==200:break
                except (OSError,http.client.HTTPException):pass
                time.sleep(.1)
            else:raise RuntimeError('OWN_PROXY_RESTART_NOT_READY')
        for route,method,body in routes:check(route+' DB recovery200',route_request(route,method,body)[0]==200)
        check('selected route checks do not create reports',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==1)
        check('healthy after selected routes','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
        additional_routes_result={'routes':[r[0] for r in routes],'deadline_drill_seconds':2,'session_expiries':expiries,'own_proxy_disconnect_routes':unavailable,'scope':'Selected3realHTTP route ACL/CSRF/session-wait deadline/isolated proxy outage;legacy stateless analysis shares project admission;not allroutes/realbilling/host failure'}
    if os.getenv('AIVISIORY_WEB_PARALLEL_FRESH')=='YES':
        if max_content_result is None:raise RuntimeError('PARALLEL_FRESH_REQUIRES_MAXIMUM')
        check('parallel fresh actual watchdog30',run(['exec',name,'php','-r','echo getenv("AIVISIORY_HTTP_DEADLINE_ENABLED").":".getenv("AIVISIORY_HTTP_DEADLINE_SECONDS");'])=='YES:30')
        initial_count=support('SyncAdmissionHttpFixture20261115.php','count')['reports'];waves=[];all_ids=set();samples=[];max_active=0
        def parallel_post(data,barrier=None):
            local=urllib.request.build_opener(urllib.request.ProxyHandler({}))
            if barrier:barrier.wait(timeout=10)
            req=urllib.request.Request(base+'/api/local-reports',data=json.dumps(data).encode(),headers=dict(headers,**{'Content-Type':'application/json'}),method='POST')
            try:
                with local.open(req,timeout=15) as response:return response.status,json.loads(response.read())
            except urllib.error.HTTPError as response:
                result=json.loads(response.read())
                if response.code!=429 or set(result)!={'error','message'} or result['error']!='SYNCHRONOUS_ANALYSIS_BUSY' or not isinstance(result['message'],str) or not result['message'].strip() or response.headers.get('Retry-After')!='1':raise
                return response.code,result
        def measure_parallel():
            return json.loads(run(['exec',name,'php','-r','$n=0;foreach(glob("/run/aivisiory-http-deadlines/request-*.json") as $f){$m=json_decode((string)@file_get_contents($f),true);if(($m["state"]??null)==="ACTIVE"&&!empty($m["connections"]))$n++;}echo json_encode(["registered_active"=>$n,"memory_bytes"=>(int)file_get_contents("/sys/fs/cgroup/memory.current"),"pids"=>(int)file_get_contents("/sys/fs/cgroup/pids.current"),"events"=>file_get_contents("/sys/fs/cgroup/memory.events")]);']))
        def paired(jobs):
            barrier=threading.Barrier(2)
            with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
                futures=[pool.submit(parallel_post,j,barrier) for j in jobs]
                while not all(f.done() for f in futures):samples.append(measure_parallel());time.sleep(.01)
                return [f.result() for f in futures]
        def verify_saved(job,reply):
            code,result=reply
            check('parallel fresh201 unique',code==201 and not result['replayed'] and result['charged_cents']==0 and result['report_id'] not in all_ids)
            rid=result['report_id'];all_ids.add(rid)
            url=base+'/api/local-reports?'+urllib.parse.urlencode({'project_id':job['project_id'],'report_kind':'service','report_id':rid})
            with opener.open(urllib.request.Request(url,headers=headers),timeout=15) as response:raw=response.read();r=json.loads(raw)['result']
            check('parallel independent maximum oracle',r['metrics']['points_checked']==365 and r['metrics']['alerts']==expected and len(r['checks'])==expected and len(r['recommendations'])==expected and r['detail']['content_context']==job['data']['content_context'])
            check('parallel first last date',r['detail']['alerts'][0]['date']=='2024-01-02' and r['detail']['alerts'][-1]['date']=='2024-12-30')
            code,replay=parallel_post(job);check('parallel same key replay',code==200 and replay['replayed'] and replay['report_id']==rid)
            with opener.open(urllib.request.Request(url,headers=headers),timeout=15) as response:check('parallel saved byte integrity',response.read()==raw)
            wrong=state['projects'][1] if job['project_id']==project else project
            try:
                with opener.open(urllib.request.Request(base+'/api/local-reports?'+urllib.parse.urlencode({'project_id':wrong,'report_kind':'service','report_id':rid}),headers=headers),timeout=10):raise AssertionError('PARALLEL_PROJECT_LEAK')
            except urllib.error.HTTPError as e:check('parallel cross project404',e.code==404 and json.loads(e.read())=={'error':'NOT_FOUND'})
            return rid
        for locale in ['en','ru','ua']:
            jobs=[]
            for i,pid in enumerate(state['projects']):
                job=json.loads(json.dumps(payload));job.update(project_id=pid,request_key=secrets.token_hex(16),lang=locale)
                if i:job['data']['content_context'].update(page_url=job['data']['content_context']['page_url'][:-1]+'b',metric='impressions')
                jobs.append(job)
            started=time.monotonic();replies=paired(jobs);ids=[verify_saved(j,r) for j,r in zip(jobs,replies)]
            check('two projects create exactly two reports',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==initial_count+2)
            for j,rid in zip(jobs,ids):support('SyncAdmissionHttpFixture20261115.php','release-own-report',rid,j['project_id'])
            race=json.loads(json.dumps(jobs[0]));race['request_key']=secrets.token_hex(16);answers=paired([race,race])
            created=[a for a in answers if a[0]==201];check('same project same key creates once',len(created)==1 and all(a[0] in [201,200,429] for a in answers))
            rid=verify_saved(race,created[0]);check('same project exact one row',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==initial_count+1)
            support('SyncAdmissionHttpFixture20261115.php','release-own-report',rid,race['project_id'])
            check('parallel own window cleaned',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==initial_count)
            waves.append({'locale':locale,'seconds':round(time.monotonic()-started,3),'two_project_statuses':[r[0] for r in replies],'same_project_statuses':[r[0] for r in answers]})
            disk=shutil.disk_usage(ROOT)
            if disk.free<max(1073741824,(disk.total+9)//10) or os.statvfs(ROOT).f_favail<2048:raise RuntimeError('PARALLEL_DISK_RESERVE')
        max_active=max(s['registered_active'] for s in samples)
        check('observed concurrent registered PHP requests',max_active>=2)
        check('parallel bounded memory pids no OOM',all(s['memory_bytes']<=536870912 and s['pids']<=64 and 'oom_kill 0' in s['events'] for s in samples))
        check('parallel healthy afterward','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
        check('parallel all watchdog controls released',run(['exec',name,'php','-r','echo count(glob("/run/aivisiory-http-deadlines/request-*.json"));'])=='0')
        parallel_fresh_result={'waves':waves,'unique_new_reports':len(all_ids),'max_registered_active':max_active,'samples':samples,'scope':'Three bounded two-project fresh maximum waves and same-project same-key races,EN/RU/UA;not sustained concurrency/hostfaults/SLA;own fixtures released perwave'}
    if os.getenv('AIVISIORY_WEB_FRESH_MAX_ENDURANCE')=='YES':
        if max_content_result is None:raise RuntimeError('FRESH_MAX_REQUIRES_MAXIMUM')
        check('fresh maximum actual watchdog policy30s',run(['exec',name,'php','-r','echo getenv("AIVISIORY_HTTP_DEADLINE_ENABLED").":".getenv("AIVISIORY_HTTP_DEADLINE_SECONDS");'])=='YES:30')
        started=time.monotonic();until=started+300;cycles=[];ids=set();initial_count=support('SyncAdmissionHttpFixture20261115.php','count')['reports']
        while time.monotonic()<until:
            cycle=time.monotonic();locale=['en','ru','ua'][len(cycles)%3]
            payload['lang']=locale;payload['request_key']=secrets.token_hex(16)
            code,fresh=post()
            if code!=201 or fresh['replayed'] or fresh['charged_cents']!=0 or fresh['report_id'] in ids:raise RuntimeError('FRESH_COMPUTE_NOT_CREATED')
            ids.add(fresh['report_id'])
            request=urllib.request.Request(base+'/api/local-reports?'+urllib.parse.urlencode({'project_id':project,'report_kind':'service','report_id':fresh['report_id']}),headers=headers)
            with opener.open(request,timeout=15) as response:raw=response.read();report=json.loads(raw)['result']
            if report['metrics']['points_checked']!=365 or report['metrics']['alerts']!=expected or len(report['checks'])!=expected or len(report['recommendations'])!=expected or report['detail']['content_context']!=payload['data']['content_context']:raise RuntimeError('FRESH_ORACLE_MISMATCH')
            if report['detail']['alerts'][0]['date']!='2024-01-02' or report['detail']['alerts'][-1]['date']!='2024-12-30':raise RuntimeError('FRESH_DATES_MISMATCH')
            code,replay=post()
            if code!=200 or not replay['replayed'] or replay['report_id']!=fresh['report_id']:raise RuntimeError('FRESH_REPLAY_MISMATCH')
            with opener.open(request,timeout=15) as response:
                if response.read()!=raw:raise RuntimeError('FRESH_SAVED_BYTES_CHANGED')
            stats=json.loads(run(['exec',name,'php','-r','echo json_encode(["memory_bytes"=>(int)file_get_contents("/sys/fs/cgroup/memory.current"),"pids"=>(int)file_get_contents("/sys/fs/cgroup/pids.current"),"events"=>file_get_contents("/sys/fs/cgroup/memory.events"),"controls"=>count(glob("/run/aivisiory-http-deadlines/request-*.json"))]);']))
            if stats['memory_bytes']>536870912 or stats['pids']>64 or 'oom_kill 0' not in stats['events']:raise RuntimeError('FRESH_RESOURCE_LIMIT')
            if support('SyncAdmissionHttpFixture20261115.php','count')['reports']!=initial_count+1:raise RuntimeError('FRESH_COUNT_MISMATCH')
            support('SyncAdmissionHttpFixture20261115.php','release-own-report',fresh['report_id'])
            if support('SyncAdmissionHttpFixture20261115.php','count')['reports']!=initial_count:raise RuntimeError('FRESH_RELEASE_MISMATCH')
            disk=shutil.disk_usage(ROOT)
            if disk.free<max(1073741824,(disk.total+9)//10) or os.statvfs(ROOT).f_favail<2048:raise RuntimeError('FRESH_DISK_RESERVE')
            cycles.append({'locale':locale,'seconds':round(time.monotonic()-cycle,3),'response_bytes':len(raw),'sha256':hashlib.sha256(raw).hexdigest(),**stats})
            time.sleep(max(0,min(until,started+len(cycles)*10)-time.monotonic()))
        check('fresh maximum endurance lasts300s',time.monotonic()-started>=300)
        check('fresh maximum independent results all locales',len(cycles)>=24 and {c['locale'] for c in cycles}=={'en','ru','ua'})
        check('fresh maximum saves exactly once per new key',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==initial_count)
        check('health after fresh maximum endurance','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
        controls=int(run(['exec',name,'php','-r','echo count(glob("/run/aivisiory-http-deadlines/request-*.json"));']))
        check('fresh maximum watchdog controls cleaned',controls==0)
        fresh_result={'requested_seconds':300,'seconds':round(time.monotonic()-started,3),'unique_fresh_reports':len(ids),'cycles':cycles,'scope':'Sequential fresh365point2048byteURL358signal synthetic decline reports,EN/RU/UA;each own fresh report deleted after read/replay/count checks to bound storage;not retained-archive/rate-limit endurance,ownApache512MiB/CPU1/pids64,deadline30;not concurrent compute,productionSLA or full semantic acceptance'}
    if os.getenv('AIVISIORY_WEB_PARALLEL')=='YES':
        # Reuse three maximum reports rather than grow DB/binlog per cycle.
        sustained=os.getenv('AIVISIORY_WEB_MAX_SUSTAINED')=='YES';duration=300 if sustained else 60;clients=4 if sustained else 8;pause=1.0 if sustained else .2
        expected_hash=hashlib.sha256(body).hexdigest() if sustained else None
        barrier=threading.Barrier(clients);deadline=time.monotonic()+duration;failures=[];samples=[]
        def client():
            local=urllib.request.build_opener(urllib.request.ProxyHandler({}));counts={'read200':0,'replay200':0,'busy429':0};latencies=[];barrier.wait(timeout=10)
            while time.monotonic()<deadline:
                started=time.monotonic()
                with local.open(urllib.request.Request(base+'/api/local-reports?project_id='+str(project)+'&report_kind=service&report_id='+str(saved['report_id']),headers=headers),timeout=10) as response:
                    if response.status!=200:raise RuntimeError('READ_FAILED')
                    raw=response.read()
                    if expected_hash is not None and hashlib.sha256(raw).hexdigest()!=expected_hash:raise RuntimeError('MAXIMUM_REPORT_BYTES_CHANGED')
                    counts['read200']+=1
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
                latencies.append(time.monotonic()-started);time.sleep(pause)
            return counts,latencies
        def sample():
            raw=run(['exec',name,'php','-r','$p=[];foreach(glob("/proc/[0-9]*/comm") as $f)if(trim((string)@file_get_contents($f))==="apache2")$p[]=basename(dirname($f));echo json_encode(["apache_processes"=>count($p),"memory_bytes"=>(int)file_get_contents("/sys/fs/cgroup/memory.current"),"pids"=>(int)file_get_contents("/sys/fs/cgroup/pids.current"),"memory_events"=>file_get_contents("/sys/fs/cgroup/memory.events")]);'])
            return json.loads(raw)
        started=time.monotonic()
        with concurrent.futures.ThreadPoolExecutor(max_workers=clients) as pool:
            futures=[pool.submit(client) for _ in range(clients)]
            while not all(f.done() for f in futures):
                samples.append(sample());time.sleep(5)
            totals={'read200':0,'replay200':0,'busy429':0};latencies=[]
            for future in futures:
                counts,times=future.result()
                for key,value in counts.items():totals[key]+=value
                latencies.extend(times)
        elapsed=time.monotonic()-started
        check('parallel profile meets selected duration',elapsed>=duration)
        check('parallel successful reads and replay',totals['read200']>0 and totals['replay200']>0)
        check('Apache prefork cap observed',all(1<=s['apache_processes']<=5 for s in samples))
        check('memory and pids remained bounded',all(s['memory_bytes']<=536870912 and s['pids']<=64 for s in samples))
        check('no cgroup OOM kill',all('oom_kill 0' in s['memory_events'] for s in samples))
        check('saved report count unchanged by read replay load',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==(3 if max_content_result is not None else 1))
        check('health after parallel load','WEB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
        times=sorted(latencies);load_result={'seconds':round(elapsed,3),'clients':clients,'requested_seconds':duration,'totals':totals,'cycles':len(times),'pair_p95_seconds':round(times[max(0,int(len(times)*.95)-1)],3),'pair_max_seconds':round(max(times),3),'samples':samples,'maximum_response_sha256':expected_hash,'scope':'Maximum saved report exact-byte reads/idempotent replay on one synthetic project;no fresh computation per cycle or production SLA' if sustained else 'Small saved report reads/idempotent replay on one synthetic project;not fresh/max-report computation or production SLA'}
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
        check('health recovers after header saturation','WEB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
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
        check('health recovers after body timeout','WEB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
        body_result['scope']='Own8k form within login16KiB limit;complete body403 immediately,stalled body403 after logged20s read timeout. Maximum60s configured,not tested by this inactivity probe;not a CPU execution deadline.'
    if os.getenv('AIVISIORY_WEB_TRUNCATED_JSON')=='YES':
        truncated=dict(payload,request_key=secrets.token_hex(16));wire=json.dumps(truncated).encode();declared=len(wire)+1000
        head=('POST /aivisiory/api/local-reports HTTP/1.1\r\nHost: localhost\r\nContent-Type: application/json\r\nCookie: PHPSESSID='+state['session']+'\r\nContent-Length: '+str(declared)+'\r\nConnection: close\r\n\r\n').encode()
        began=time.monotonic()
        with socket.create_connection((address,80),timeout=2) as connection:
            connection.settimeout(25);connection.sendall(head+wire);response=b''
            while True:
                chunk=connection.recv(65536)
                if not chunk:break
                response+=chunk
        status=int(response.split(b'\r\n',1)[0].split()[1]);count=support('SyncAdmissionHttpFixture20261115.php','count')['reports']
        truncated_result={'seconds':round(time.monotonic()-began,3),'status':status,'declared_bytes':declared,'sent_bytes':len(wire),'reports_after':count,'scope':'Valid authenticated JSON prefix with fresh request key,deliberately missing declared tail;no provider or customer funds'}
        check('incomplete declared body rejected before save',status in [400,408,411,413,422] and count==1)
        check('health after incomplete JSON','WEB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
    if os.getenv('AIVISIORY_WEB_FRAMING_MATRIX')=='YES' or os.getenv('AIVISIORY_WEB_JOB_FRAMING')=='YES':
        def raw_request(body,extra,half_close=False,endpoint='/api/local-reports'):
            head=('POST /aivisiory'+endpoint+' HTTP/1.1\r\nHost: localhost\r\nContent-Type: application/json\r\nCookie: PHPSESSID='+state['session']+'\r\nConnection: close\r\n'+extra+'\r\n').encode();began=time.monotonic()
            with socket.create_connection((address,80),timeout=2) as connection:
                connection.settimeout(25);connection.sendall(head+body)
                if half_close:connection.shutdown(socket.SHUT_WR)
                try:
                    response=http.client.HTTPResponse(connection);response.begin();status=response.status;data=response.read()
                except http.client.RemoteDisconnected:status=None;data=b''
            return status,data,round(time.monotonic()-began,3)
    if os.getenv('AIVISIORY_WEB_FRAMING_MATRIX')=='YES':
        cases=[]
        for label,chunked,invalid_json in [('early EOF length',False,False),('early EOF chunked',True,False),('complete frame invalid JSON',False,True)]:
            request=dict(payload,request_key=secrets.token_hex(16));wire=json.dumps(request).encode()
            if invalid_json:wire=wire[:-2]
            if chunked:body=(hex(len(wire))[2:]+'\r\n').encode()+wire+b'\r\n';extra='Transfer-Encoding: chunked\r\n'
            else:body=wire;extra='Content-Length: '+str(len(wire)+(0 if invalid_json else 1000))+'\r\n'
            status,data,seconds=raw_request(body,extra,True);count=support('SyncAdmissionHttpFixture20261115.php','count')['reports']
            cases.append({'name':label,'status':status,'seconds':seconds,'reports':count})
            check(label+' rejected without save',status in [None,400,408,411,413,422] and count==1)
            check(label+' early EOF returns promptly',seconds<5)
        request=dict(payload,request_key=secrets.token_hex(16),lang='uk');wire=json.dumps(request).encode();parts=[wire[:7],wire[7:31],wire[31:]]
        chunked=b''.join((hex(len(part))[2:]+'\r\n').encode()+part+b'\r\n' for part in parts)+b'0\r\n\r\n'
        status,data,seconds=raw_request(chunked,'Transfer-Encoding: chunked\r\n');answer=json.loads(data)
        cases.append({'name':'complete chunked split JSON','status':status,'seconds':seconds})
        check('complete chunked saves exactly once',status==201 and answer['replayed'] is False and answer['charged_cents']==0)
        saved_id=answer['report_id']
        for label,body in [('length replay after chunked',wire),('length replay with JSON whitespace',wire+b' \r\n')]:
            status,data,seconds=raw_request(body,'Content-Length: '+str(len(body))+'\r\n');answer=json.loads(data)
            cases.append({'name':label,'status':status,'seconds':seconds})
            check(label,status==200 and answer['replayed'] is True and answer['report_id']==saved_id)
        check('framing matrix only two valid reports',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==2)
        check('health after framing matrix','WEB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
        framing_result={'cases':cases,'scope':'Authenticated local-reports only,own fresh keys,EOF and chunk terminator before save,valid chunked/length replay and JSON whitespace;other endpoints not covered'}
    if os.getenv('AIVISIORY_WEB_JOB_FRAMING')=='YES':
        cases=[];job='framing-'+secrets.token_hex(12)
        request={'csrf':config['csrf'],'project_id':project,'action':'create','job_id':job,'service':'metadata'}
        def financial_counts():return support('HttpFramingFixture20261116.php','counts')
        def no_funds(counts):return all(counts[k]==0 for k in ['wallet_accounts','billable_operations','wallet_ledger'])
        def send_json(request,endpoint,chunked=False,incomplete=False):
            wire=json.dumps(request).encode()
            if chunked:
                body=(hex(len(wire))[2:]+'\r\n').encode()+wire+b'\r\n'+(b'' if incomplete else b'0\r\n\r\n');extra='Transfer-Encoding: chunked\r\n'
            else:body=wire;extra='Content-Length: '+str(len(wire)+(100 if incomplete else 0))+'\r\n'
            return raw_request(body,extra,incomplete,endpoint)
        for chunked in [False,True]:
            status,data,seconds=send_json(request,'/api/offline-jobs',chunked,True);counts=financial_counts()
            cases.append({'endpoint':'offline-jobs','incomplete':True,'chunked':chunked,'status':status,'seconds':seconds,'counts':counts})
            check('incomplete offline create has no job '+str(chunked),status==422 and counts['jobs']==0 and no_funds(counts) and seconds<5)
        status,data,seconds=send_json(request,'/api/offline-jobs',True);answer=json.loads(data)
        check('complete chunked offline create succeeds',status==201 and answer['job']['status']=='CREATED' and answer['charged_cents']==0)
        for action in ['quote','confirm']:
            billing={'csrf':config['csrf'],'project_id':project,'job_id':job,'action':action,'confirmation_token':'not-a-real-confirmation'}
            for chunked in [False,True]:
                status,data,seconds=send_json(billing,'/api/job-billing',chunked,True);counts=financial_counts()
                cases.append({'endpoint':'job-billing','action':action,'incomplete':True,'chunked':chunked,'status':status,'seconds':seconds,'counts':counts})
                check('incomplete billing has no financial effect '+action+str(chunked),status==422 and counts['jobs']==1 and no_funds(counts) and seconds<5)
        quote={'csrf':config['csrf'],'project_id':project,'job_id':job,'action':'quote'}
        for chunked in [False,True]:
            status,data,seconds=send_json(quote,'/api/job-billing',chunked);answer=json.loads(data)
            cases.append({'endpoint':'job-billing','complete_quote':True,'chunked':chunked,'status':status,'seconds':seconds})
            check('complete quote remains disabled without verified prices '+str(chunked),status==409 and answer['error']=='QUOTE_OR_RESERVATION_UNAVAILABLE' and no_funds(financial_counts()))
        cancel={'csrf':config['csrf'],'project_id':project,'job_id':job,'action':'cancel'}
        status,data,seconds=send_json(cancel,'/api/offline-jobs');answer=json.loads(data)
        check('complete ordinary cancel still works',status==200 and answer['job']['status']=='REJECTED')
        check('job framing no wallet or ledger',no_funds(financial_counts()))
        job_framing_result={'cases':cases,'scope':'Own CREATED metadata job,malformed frames rejected before job/finance,complete quote fail-closed with empty verified prices,no funds/prices enabled'}
    if os.getenv('AIVISIORY_WEB_TMPFS_DRILL')=='YES':
        mounts=run(['exec',name,'sh','-c','grep " /tmp " /proc/mounts'])
        total=int(run(['exec',name,'php','-r','echo disk_total_space("/tmp");']))
        probe=subprocess.run(D+['exec','-w','/var/www/html','-e','AIVISIORY_WEB_TMPFS_DRILL=YES',name,'php','tests/fixtures/web_tmpfs_probe_20261116.php'],capture_output=True,text=True,timeout=30)
        tmpfs_result={'mount':mounts,'total_bytes':total,'probe_exit_code':probe.returncode,'probe_stderr':probe.stderr[-1000:]}
        if probe.returncode:raise RuntimeError('OWN_TMPFS_PROBE_REFUSED_OR_FAILED')
        tmpfs_result.update(json.loads(probe.stdout))
        check('tmpfs actual128MiB quota',tmpfs_result['total_bytes']==134217728)
        check('tmpfs stops writes at quota',tmpfs_result['write_stopped'] and 120*1048576<=tmpfs_result['written_bytes']<=134217728 and tmpfs_result['free_full_bytes']<=4096)
        check('tmpfs restored after own file removal',tmpfs_result['free_after_bytes']>=tmpfs_result['free_before_bytes']-1048576)
        mounts=run(['exec',name,'sh','-c','grep " /tmp " /proc/mounts']);check('tmpfs mount protection',all(option in mounts for option in ['tmpfs','nosuid','nodev','noexec']))
        inodes=int(run(['exec',name,'stat','-f','-c','%c','/tmp']));check('tmpfs actual inode cap',inodes==16384);tmpfs_result['inodes']=inodes
        check('health after quota probe','WEB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
        with opener.open(urllib.request.Request(base+'/api/local-reports?project_id='+str(project)+'&report_kind=service&report_id='+str(saved['report_id']),headers=headers),timeout=10) as response:
            check('authenticated saved report survives quota probe',response.status==200 and json.loads(response.read())['id']==saved['report_id'])
        status,answer=post();check('authenticated replay survives quota probe',status==200 and answer['replayed'] and answer['report_id']==saved['report_id'])

    if os.getenv('AIVISIORY_WEB_TMPFS_FULL')=='YES':
        hold=subprocess.Popen(D+['exec','-i','-w','/var/www/html','-e','AIVISIORY_WEB_TMPFS_DRILL=YES',name,'php','tests/fixtures/web_tmpfs_probe_20261116.php','--hold-full'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
        try:
            full=json.loads(hold.stdout.readline());check('held tmpfs actually full',full['stage']=='FULL' and full['free_full_bytes']==0)
            health=subprocess.run(D+['exec','-w','/var/www/html',name,'sh','-c',HEALTH],capture_output=True,text=True,timeout=10)
            legacy=subprocess.run(D+['exec','-w','/var/www/html',name,'sh','-c',LEGACY_HEALTH],capture_output=True,text=True,timeout=10)
            jar=http.cookiejar.CookieJar();anonymous=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(jar))
            try:anonymous.open(base+'/login?lang=en',timeout=5);raise AssertionError('FULL_STORAGE_LOGIN_NOT_REFUSED')
            except urllib.error.HTTPError as response:
                body=response.read().decode();status=response.code
                check('full tmpfs login refuses without form or session cookie',status==503 and '<form' not in body and 'role="alert"' in body and response.headers.get('Retry-After')=='60' and not response.headers.get('Set-Cookie'))
            full_storage_result={'health_exit_code_while_full':health.returncode,'health_stdout':health.stdout.strip(),'health_stderr':health.stderr.strip(),'legacy_health_exit_code':legacy.returncode,'login_status':status,'scope':'Pilot login full tmpfs refusal before session/credentials;not all routes ENOSPC UX'}
            check('health rejects full storage',health.returncode==1 and health.stdout=='' and health.stderr.strip()=='WEB_NOT_READY')
            check('quota remained full throughout readiness probe',int(run(['exec',name,'php','-r','echo disk_free_space("/tmp");']))==0)
        finally:
            try:
                hold.stdin.write('RELEASE\n');hold.stdin.flush();released=json.loads(hold.stdout.readline());hold.wait(timeout=10)
                if full_storage_result is not None:full_storage_result['own_file_removed']=released['own_file_removed'];full_storage_result['free_after_bytes']=released['free_after_bytes']
            finally:
                if hold.poll() is None:hold.kill();hold.wait(timeout=5)
                for pipe in [hold.stdin,hold.stdout,hold.stderr]:pipe.close()
        check('health recovers after held full storage','WEB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))
        import re
        recovered=[]
        for _ in range(2):
            with anonymous.open(base+'/login?lang=en',timeout=5) as response:
                match=re.search(r'name="csrf"[^>]*value="([a-f0-9]{64})"',response.read().decode());recovered.append(match.group(1) if match else None)
        full_storage_result['session_token_stable_after_recovery']=bool(recovered[0]) and recovered[0]==recovered[1]
        check('anonymous session persistence recovers',full_storage_result['session_token_stable_after_recovery'])
        # Keep stdin OPEN: communicate() would test EOF rather than the deadline.
        expiry=subprocess.Popen(D+['exec','-i','-w','/var/www/html','-e','AIVISIORY_WEB_TMPFS_DRILL=YES',name,'php','tests/fixtures/web_tmpfs_probe_20261116.php','--hold-full=1'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
        try:
            expiry.wait(timeout=5)
            lines=[json.loads(line) for line in expiry.stdout.read().splitlines()]
            check('hold deadline releases own allocation with controller silent',expiry.returncode==0 and len(lines)==2 and lines[0]['free_full_bytes']==0 and lines[1]['hold_release_reason']=='DEADLINE' and lines[1]['own_file_removed'] and lines[1]['free_after_bytes']>120*1048576)
            full_storage_result['silent_controller_deadline']=lines[1]
        finally:
            if expiry.poll() is None:expiry.kill();expiry.wait(timeout=5)
            for pipe in [expiry.stdin,expiry.stdout,expiry.stderr]:pipe.close()
        check('health after silent-controller cleanup','WEB_READY' in run(['exec','-w','/var/www/html',name,'sh','-c',HEALTH]))

    if os.getenv('AIVISIORY_WEB_STORAGE_LOW')=='YES':
        low_storage_result={'scope':'Early low bytes/inodes and pilot login localized refusal','profiles':[]}
        alerts_dir='/tmp/own-web-storage-alerts'
        if os.getenv('AIVISIORY_WEB_STORAGE_ALERTS')=='YES':
            run(['exec',name,'php','-r','mkdir("'+alerts_dir+'",0700);'])
            first=json.loads(run(['exec','-w','/var/www/html',name,'php','scripts/web_storage_health.php','--alerts='+alerts_dir]));check('initial private storage OK alert',first['alert']['emitted'])
        for mode in ['bytes','inodes']:
            controls=support('ImportStorageRecoveryFixture20261116.php','seed') if os.getenv('AIVISIORY_WEB_STORAGE_CONTROL')=='YES' else None
            low=subprocess.Popen(D+['exec','-i','-w','/var/www/html','-e','AIVISIORY_WEB_TMPFS_DRILL=YES',name,'php','tests/fixtures/web_storage_low_probe_20261116.php',mode],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
            profile={}
            try:
                held=json.loads(low.stdout.readline());profile['held']=held
                check(mode+' low allocation is bounded and not exhausted',held['stage']=='LOW' and held['sample']['state']=='LOW' and held['sample']['free_bytes']>0 and held['sample']['free_inodes']>0)
                check(mode+' independent low reason',held['sample']['bytes_low']==(mode=='bytes') and held['sample']['inodes_low']==(mode=='inodes'))
                signal=subprocess.run(D+['exec','-w','/var/www/html',name,'php','scripts/web_storage_health.php'],capture_output=True,text=True,timeout=5)
                sample=json.loads(signal.stdout);profile['signal']=sample
                check(mode+' CLI reports actionable low signal',signal.returncode==1 and sample['state']=='LOW' and sample['requires_attention'] and not signal.stderr)
                if os.getenv('AIVISIORY_WEB_STORAGE_ALERTS')=='YES':
                    emitted=[]
                    for _ in range(2):
                        alert=subprocess.run(D+['exec','-w','/var/www/html',name,'php','scripts/web_storage_health.php','--alerts='+alerts_dir],capture_output=True,text=True,timeout=5);data=json.loads(alert.stdout)
                        check(mode+' LOW alert command exit1',alert.returncode==1 and data['state']=='LOW' and not alert.stderr);emitted.append(data['alert']['emitted'])
                    check(mode+' repeated low alert deduplicated',emitted==[True,False]);profile['alert_emitted_then_deduplicated']=True

                health=subprocess.run(D+['exec','-w','/var/www/html',name,'php','scripts/web_ready.php'],capture_output=True,text=True,timeout=5)
                check(mode+' readiness refuses before exhaustion',health.returncode==1 and health.stdout=='' and health.stderr.strip()=='WEB_NOT_READY')
                if os.getenv('AIVISIORY_WEB_STORAGE_API')=='YES':
                    profile['api_refusals']=[]
                    count_before=support('SyncAdmissionHttpFixture20261115.php','count')['reports']
                    for endpoint,content,body in [('/api/local-reports','application/json',json.dumps(payload).encode()),('/api/batch-imports','application/vnd.aivisiory.source',b'invalid-header\nsource'),('/api/large-datasets','application/vnd.aivisiory.source',b'invalid-header\nsource')]:
                        for locale,language in [('en','en'),('ru','ru'),('ua','uk')]:
                            for authenticated in [False,True]:
                                request=urllib.request.Request(base+endpoint+'?lang='+locale,data=body,headers=dict(headers if authenticated else {},**{'Content-Type':content}))
                                try:opener.open(request,timeout=5);raise AssertionError('LOW_STORAGE_API_NOT_REFUSED')
                                except urllib.error.HTTPError as response:
                                    answer=json.loads(response.read())
                                    check(mode+endpoint+locale+str(authenticated)+' localized503 no cookie',response.code==503 and answer['error']=='SERVICE_UNAVAILABLE' and answer['language']==language and bool(answer['message']) and response.headers.get('Retry-After')=='60' and response.headers.get('Cache-Control')=='no-store' and not response.headers.get('Set-Cookie') and '/tmp' not in answer['message'])
                                    profile['api_refusals'].append({'endpoint':endpoint,'locale':locale,'authenticated':authenticated,'status':response.code})
                    check(mode+' refusals create no analysis reports',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==count_before)
                    with opener.open(urllib.request.Request(base+'/api/local-reports?project_id='+str(project)+'&report_kind=service&report_id='+str(saved['report_id']),headers=headers),timeout=5) as response:
                        check(mode+' existing authenticated report still readable',response.status==200 and json.loads(response.read())['id']==saved['report_id'])
                if os.getenv('AIVISIORY_WEB_STORAGE_ACCOUNT')=='YES':
                    profile['account_refusals']=[]
                    for route in ['register','forgot-password','verify-email','reset-password','resend-verification','ua/register']:
                        for locale,message,language in [('en','This action is temporarily unavailable. Please try again later.','en'),('ru','Действие временно недоступно. Повторите позже.','ru'),('ua','Дія тимчасово недоступна. Повторіть пізніше.','uk')]:
                            for method in ['GET','POST']:
                                request=urllib.request.Request(base+'/'+route+'?lang='+locale+'&token='+('a'*64),data=('lang='+locale+'&csrf=invalid&token='+('a'*64)).encode() if method=='POST' else None)
                                try:opener.open(request,timeout=5);raise AssertionError('LOW_STORAGE_ACCOUNT_NOT_REFUSED')
                                except urllib.error.HTTPError as response:
                                    html=response.read().decode()
                                    check(mode+route+locale+method+' localized503 no token/form/cookie',response.code==503 and message in html and '<html lang="'+language+'">' in html and 'role="alert"' in html and '<form' not in html and '<input' not in html and ('a'*64) not in html and response.headers.get('Retry-After')=='60' and response.headers.get('Cache-Control')=='no-store' and not response.headers.get('Set-Cookie'))
                                    profile['account_refusals'].append({'route':route,'locale':locale,'method':method,'status':response.code})
                if controls is not None:
                    profile['control_results']=[]
                    def control(endpoint,data,post=False,status=200):
                        data={'project_id':project,'lang':'ru',**data}
                        if post:request=urllib.request.Request(base+endpoint,data=json.dumps({**data,'csrf':payload['csrf']}).encode(),headers=dict(headers,**{'Content-Type':'application/json'}))
                        else:request=urllib.request.Request(base+endpoint+'?'+urllib.parse.urlencode(data),headers=headers)
                        try:response=opener.open(request,timeout=10)
                        except urllib.error.HTTPError as error:response=error
                        with response:answer=json.loads(response.read());actual=response.status
                        check(mode+endpoint+str(data.get('action'))+' control status'+str(status),actual==status)
                        profile['control_results'].append({'endpoint':endpoint,'action':data.get('action'),'status':actual})
                        return answer
                    for endpoint,key,action in [('/api/batch-imports','batch','status'),('/api/large-datasets','large','status')]:
                        answer=control(endpoint,{'id':controls[key],'action':action});check(mode+key+' own seeded rows preserved',answer['rows']==1)
                        control(endpoint,{'id':controls[key],'action':action,'project_id':state['projects'][1]},status=404)
                    denied=control('/api/batch-imports',{'id':controls['batch'],'action':'cancel','project_id':state['projects'][1]},True,404)
                    check(mode+' wrong project cannot cancel own other project',denied['error']=='NOT_FOUND')
                    answer=control('/api/batch-imports',{'id':controls['batch'],'action':'cancel'},True);check(mode+' batch cancel succeeds while low',answer['state']=='CANCELLED')
                    answer=control('/api/batch-imports',{'id':controls['batch'],'action':'cancel'},True);check(mode+' batch cancel replay stays cancelled',answer['state']=='CANCELLED')
                    control('/api/large-datasets',{'id':controls['large'],'action':'erase','confirmation':'WRONG'},True,422)
                    control('/api/large-datasets',{'id':controls['large'],'action':'erase','confirmation':'DELETE LARGE DATASET'},True)
                    control('/api/large-datasets',{'id':controls['large'],'action':'status'},status=404)
                profile['login_refusals']=[]
                for locale,message,language in [('en','This action is temporarily unavailable. Please try again later.','en'),('ru','Действие временно недоступно. Повторите позже.','ru'),('ua','Дія тимчасово недоступна. Повторіть пізніше.','uk'),('uk','Дія тимчасово недоступна. Повторіть пізніше.','uk')]:
                    for method in ['GET','POST']:
                        request=urllib.request.Request(base+'/login?lang='+locale,data=('lang='+locale+'&csrf=invalid&email=invalid').encode() if method=='POST' else None)
                        try:opener.open(request,timeout=5);raise AssertionError('LOW_STORAGE_LOGIN_NOT_REFUSED')
                        except urllib.error.HTTPError as response:
                            body=response.read().decode()
                            check(mode+' '+locale+' '+method+' localized503 no form/cookie',response.code==503 and '<html lang="'+language+'">' in body and message in body and 'role="alert"' in body and '<form' not in body and '<input' not in body and response.headers.get('Retry-After')=='60' and response.headers.get('Cache-Control')=='no-store' and not response.headers.get('Set-Cookie') and '/tmp' not in body and 'LOW' not in body)
                            profile['login_refusals'].append({'locale':locale,'method':method,'status':response.code,'no_form_or_cookie':True})

            finally:
                try:
                    low.stdin.write('RELEASE\n');low.stdin.flush();released=json.loads(low.stdout.readline());low.wait(timeout=5);profile['cleanup']=released
                    check(mode+' only own allocation removed and storage recovers',low.returncode==0 and released['own_directory_removed'] and released['recovered']['state']=='OK')
                finally:
                    if low.poll() is None:low.kill();low.wait(timeout=5)
                    for pipe in [low.stdin,low.stdout,low.stderr]:pipe.close()
            check(mode+' session readiness recovers','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
            if os.getenv('AIVISIORY_WEB_STORAGE_ALERTS')=='YES':
                recovery=json.loads(run(['exec','-w','/var/www/html',name,'php','scripts/web_storage_health.php','--alerts='+alerts_dir]));check(mode+' recovery creates alert',recovery['state']=='OK' and recovery['alert']['emitted'])
            low_storage_result['profiles'].append(profile)

    if os.getenv('AIVISIORY_WEB_STORAGE_ALERTS')=='YES':
        for expected_emitted in [True,False]:
            alert=subprocess.run(D+['exec','-w','/var/www/html',name,'php','-d','disable_functions=proc_open','scripts/web_storage_health.php','--alerts='+alerts_dir],capture_output=True,text=True,timeout=5);data=json.loads(alert.stdout)
            check('UNKNOWN signal alert and dedup',alert.returncode==1 and data['state']=='UNKNOWN' and data['alert']['emitted']==expected_emitted)
        recovery=json.loads(run(['exec','-w','/var/www/html',name,'php','scripts/web_storage_health.php','--alerts='+alerts_dir]));check('UNKNOWN recovery alert',recovery['alert']['emitted'] and recovery['state']=='OK')
        events=json.loads(run(['exec',name,'php','-r','$events=array_map(static fn($line)=>json_decode($line,true),file("'+alerts_dir+'/web-storage-alerts.jsonl",FILE_IGNORE_NEW_LINES));echo json_encode($events);']))
        check('bounded expected local alert transition sequence',[e['type'] for e in events]==['WEB_STORAGE_OK','WEB_STORAGE_LOW','WEB_STORAGE_RECOVERED','WEB_STORAGE_LOW','WEB_STORAGE_RECOVERED','WEB_STORAGE_UNKNOWN','WEB_STORAGE_RECOVERED'])
        low_storage_result['local_alert_events']=events
    if os.getenv('AIVISIORY_WEB_DB_READ_DRILL')=='YES':
        endpoint=base+'/logout'
        with opener.open(endpoint,timeout=5) as response:
            answer=json.loads(response.read());check('actual Apache read timeout10',answer=={'state':'READY','read_timeout':10})
        began=time.monotonic()
        try:opener.open(endpoint+'?mode=stall',timeout=16);raise AssertionError('DB_READ_NOT_BOUNDED')
        except urllib.error.HTTPError as response:
            answer=json.loads(response.read());elapsed=time.monotonic()-began
            check('read-only stalled SQL response bounded with sanitized503',response.code==503 and answer['state']=='DB_READ_UNAVAILABLE' and answer['read_timeout']==10 and 8<=elapsed<=13)
        with opener.open(endpoint,timeout=5) as response:check('fresh connection recovers after read timeout',response.status==200 and json.loads(response.read())['state']=='READY')
        db_read_timeout_result={'mode':'readonly SELECT SLEEP14,no writes or COMMIT','seconds':round(elapsed,3),'response':answer,'scope':'MySQL response inactivity limit in own Apache,not absolute HTTP deadline or COMMIT uncertainty'}
        check('health after DB read timeout','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
    if os.getenv('AIVISIORY_WEB_BROWSER_PENDING')=='YES':
        sys.path.insert(0,str(ROOT/'tests/support'))
        from browser_pending_recovery_20261116 import run_recovery
        browser_pending_result=run_recovery(base,state,lambda:support('SyncAdmissionHttpFixture20261115.php','count')['reports'],reload=os.getenv('AIVISIORY_WEB_BROWSER_RELOAD')=='YES',storage_only=os.getenv('AIVISIORY_WEB_BROWSER_STORAGE')=='YES',security_only=os.getenv('AIVISIORY_WEB_BROWSER_PENDING_SECURITY')=='YES')
        checks.extend(browser_pending_result['checks'])
    if os.getenv('AIVISIORY_WEB_HEALTH_SESSIONS')=='YES':
        def sessions():
            return json.loads(run(['exec','-w','/var/www/html',name,'php','-r','$state=json_decode(file_get_contents("'+private+'"),true);$dir=session_save_path()?:sys_get_temp_dir();echo json_encode(["count"=>count(glob($dir."/sess_*")?:[]),"own_user_hash"=>hash_file("sha256",$dir."/sess_".$state["session"])]);']))
        before=sessions()
        for _ in range(20):check('repeat health releases only own anonymous session','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
        after=sessions();check('health session files do not accumulate',before==after)
        response=opener.open(urllib.request.Request(base+'/analysis-workspace?project_id='+str(project),headers=headers),timeout=5);response.read();check('authenticated user survives health cleanup',response.status==200)
        response.close()
        request=urllib.request.Request(base+'/login',data=urllib.parse.urlencode({'action':'health_session_cleanup','csrf':payload['csrf']}).encode(),headers=headers)
        try:opener.open(request,timeout=5);raise AssertionError('AUTHENTICATED_SESSION_DELETED')
        except urllib.error.HTTPError as response:check('cleanup rejects authenticated session even with valid CSRF',response.code==403)
        health_session_result={'health_repetitions':20,'sessions_before':before['count'],'sessions_after':after['count'],'own_user_session_unchanged':before==after,'authenticated_cleanup_refused':True,'scope':'Healthy CLI health probes discard own pure-CSRF session;not general retention or cleanup after abrupt process kill'}
    if os.getenv('AIVISIORY_WEB_HEALTH_FAILURE_CLEANUP')=='YES':
        before_failure=sessions();run(['exec',name,'php','-r','touch("/tmp/own-health-corrupt-active");'])
        failed=subprocess.run(D+['exec','-w','/var/www/html',name,'php','scripts/web_ready.php'],capture_output=True,text=True,timeout=10)
        check('failed second GET retains failed readiness',failed.returncode==1 and failed.stdout=='' and failed.stderr.strip()=='WEB_NOT_READY')
        check('failed probe cleans own known anonymous session',sessions()==before_failure)
        run(['exec',name,'php','-r','unlink("/tmp/own-health-corrupt-active");unlink("/tmp/own-health-corrupt-counter");'])
        check('health recovers after corruption removed','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
        health_session_result['failed_second_get_cleanup']=True
    if os.getenv('AIVISIORY_WEB_WALL_POLICY')=='YES':
        wall_guards=json.loads(run(['exec','-w','/var/www/html',name,'php','tests/http_wall_deadline_guards_20261116.php']));check('watchdog rejects foreign PID/reused identity/unsafe file',wall_guards['status']=='PASS')
        diagnostics['watchdog_guards']=wall_guards
        endpoint=base+'/logout'
        with opener.open(endpoint+'?mode=ready&deadline=999999',timeout=5) as response:check('trusted30s policy cannot be overridden by request',json.loads(response.read())['limit_seconds']==30)
        for mode in ['invalid_policy','invalid_zero','invalid_large']:
            try:opener.open(endpoint+'?mode='+mode,timeout=5);raise AssertionError('INVALID_DEADLINE_POLICY_ACCEPTED')
            except urllib.error.HTTPError as response:check(mode+' fails closed',response.code==503 and json.loads(response.read())=={'error':'SERVICE_UNAVAILABLE'})
        with opener.open(endpoint+'?mode=ready',timeout=5) as response:check('valid policy restored for next request',json.loads(response.read())['limit_seconds']==30)
    if os.getenv('AIVISIORY_WEB_WALL_DEADLINE')=='YES':
        import http.client
        endpoint=base+'/logout';profiles=[]
        def live(pid):return run(['exec',name,'php','-r','echo is_file("/proc/'+str(pid)+'/stat")?"YES":"NO";'])=='YES'
        def marker(mode):return json.loads(run(['exec',name,'php','-r','echo file_get_contents("/run/aivisiory-http-deadlines/own-'+mode+'.json");']))
        for mode in ['cpu','sql','progress']:
            began=time.monotonic();finished=False;raw=b''
            try:
                with opener.open(endpoint+'?mode='+mode,timeout=6) as response:raw=response.read();finished=True
            except (OSError,http.client.HTTPException):pass
            elapsed=time.monotonic()-began;meta=marker(mode)
            check(mode+' application wallclock aborts active request',1.5<=elapsed<5 and (not finished or not raw.endswith(b'"state":"READY"}')))
            for _ in range(40):
                if not live(meta['pid']):break
                time.sleep(.05)
            check(mode+' only expired request worker stopped',not live(meta['pid']))
            if meta['connection']:
                for _ in range(40):
                    gone=run(['exec','-w','/var/www/html',name,'php','-r','require "src/Db.php";$db=AIVisiory\\Infrastructure\\Db::connect();$q=$db->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID=?");$q->execute(['+str(meta['connection'])+']);echo $q->fetchColumn();'])=='0'
                    if gone:break
                    time.sleep(.05)
                check('expired SQL connection cancelled by own watchdog',gone)
            profiles.append({'mode':mode,'seconds':round(elapsed,3),'request_process_stopped':True,'sql_connection_stopped':True if meta['connection'] else None})
            with opener.open(endpoint+'?mode=ready',timeout=5) as response:check(mode+' next request healthy',response.status==200 and json.loads(response.read())['state']=='READY')
        # Corrupted private control state must fail closed for the already verified own PID.
        with concurrent.futures.ThreadPoolExecutor(max_workers=1) as pool:
            def corrupt_request():
                try:
                    with opener.open(endpoint+'?mode=corrupt',timeout=5) as response:response.read()
                except (OSError,http.client.HTTPException):return
                raise AssertionError('CORRUPT_CONTROL_DID_NOT_STOP')
            future=pool.submit(corrupt_request)
            for _ in range(40):
                if run(['exec',name,'php','-r','echo is_file("/run/aivisiory-http-deadlines/own-corrupt.json")?"YES":"NO";'])=='YES':break
                time.sleep(.02)
            target=marker('corrupt')['pid']
            changed=run(['exec',name,'php','-r','$n=0;foreach(glob("/run/aivisiory-http-deadlines/request-*.json") as $f){$m=json_decode(file_get_contents($f),true);if(($m["pid"]??0)==='+str(target)+'){file_put_contents($f,"corrupt");$n++;}}echo $n;'])
            check('only own active request control corrupted',changed=='1');future.result(timeout=5)
            for _ in range(40):
                if not live(target):break
                time.sleep(.05)
            check('corrupt control cannot leave expired worker running',not live(target))
        with opener.open(endpoint+'?mode=ready',timeout=5) as response:check('corrupt control does not affect next request',response.status==200)
        # Actual protected API blocked before session/authentication,not a compute-only timer.
        holder=subprocess.Popen(D+['exec','-i','-w','/var/www/html','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_BROWSER_FIXTURE_PATH='+private,name,'php','tests/fixtures/http_session_holder_20261116.php'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
        prior=support('SyncAdmissionHttpFixture20261115.php','count')['reports'];payload['request_key']=secrets.token_hex(16)
        try:
            check('own user session lock acquired',holder.stdout.readline().strip()=='LOCKED')
            began=time.monotonic();failed=False
            try:post()
            except (OSError,http.client.HTTPException):failed=True
            check('actual API wallclock includes session wait',failed and 1.5<=time.monotonic()-began<5)
            check('deadline did not kill unrelated session holder',holder.poll() is None)
            check('request expired before authentication has no report write',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==prior)
        finally:
            try:holder.stdin.write('RELEASE\n');holder.stdin.flush();holder.wait(timeout=3)
            finally:
                if holder.poll() is None:holder.kill();holder.wait(timeout=3)
                for pipe in [holder.stdin,holder.stdout,holder.stderr]:pipe.close()
        code,saved=post();check('same-key retry after session deadline creates once',code==201 and not saved['replayed'] and saved['charged_cents']==0)
        check('one report after explicit session retry',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==prior+1)
        if wall_ack:
            before_ack=support('SyncAdmissionHttpFixture20261115.php','count')['reports'];payload['request_key']=commit_drop_key;began=time.monotonic();failed=False
            try:post()
            except (OSError,http.client.HTTPException):failed=True
            check('deadline bounds ambiguous COMMIT wait',failed and 1.5<=time.monotonic()-began<5)
            for _ in range(60):
                if run(['exec',name,'php','-r','echo count(glob("/run/aivisiory-http-deadlines/request-*.json")?:[]);'])=='0':break
                time.sleep(.05)
            check('deadline after COMMIT preserves committed single report',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==before_ack+1)
            events=[json.loads(line) for line in run(['logs',proxy_name]).splitlines()];check('real COMMIT OK lost during deadline test',sum(e.get('event')=='COMMIT_OK_ACK_DROPPED' for e in events)==1)
            code,saved=post();check('same-key retry reconciles timed-out COMMIT without duplicate',code==200 and saved['replayed'] and saved['charged_cents']==0)
            check('no duplicate after deadline COMMIT reconciliation',support('SyncAdmissionHttpFixture20261115.php','count')['reports']==before_ack+1)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            def expired():
                try:
                    with opener.open(endpoint+'?mode=cpu',timeout=5) as response:response.read()
                except (OSError,http.client.HTTPException):return
                raise AssertionError('CONCURRENT_CPU_NOT_ABORTED')
            future=pool.submit(expired);time.sleep(.1)
            with opener.open(endpoint+'?mode=near',timeout=5) as response:healthy=json.loads(response.read());check('concurrent healthy request completes',response.status==200 and healthy['state']=='READY')
            future.result(timeout=5);check('expired request has different worker than healthy request',marker('cpu')['pid']!=healthy['pid'])
        try:opener.open(endpoint+'?mode=invalid_policy',timeout=5);raise AssertionError('INVALID_DEADLINE_POLICY_ACCEPTED')
        except urllib.error.HTTPError as response:check('invalid policy fails closed before work',response.code==503 and json.loads(response.read())=={'error':'SERVICE_UNAVAILABLE'})
        with opener.open(endpoint+'?mode=ready',timeout=5) as response:check('invalid test policy does not leak into next request',response.status==200)
        # Reuse one keepalive connection: stopped old guardians must never kill a later request.
        conn=http.client.HTTPConnection(address,80,timeout=5)
        pids=[]
        for _ in range(4):
            conn.request('GET','/aivisiory/logout?mode=near');response=conn.getresponse();answer=json.loads(response.read());check('normal completion cancels watchdog',response.status==200 and answer['state']=='READY');pids.append(answer['pid'])
        conn.close();check('keepalive reuses request worker safely',len(set(pids))==1)
        # At the exact edge either completed response or confirmed request abort is safe.
        for _ in range(3):
            try:
                with opener.open(endpoint+'?mode=edge',timeout=5) as response:check('completion race returns complete JSON',json.loads(response.read())['state']=='READY')
            except (OSError,http.client.HTTPException):check('expiry race is bounded',True)
            with opener.open(endpoint+'?mode=ready',timeout=5) as response:check('race does not kill next request',response.status==200)
        time.sleep(.1)
        files=run(['exec',name,'php','-r','echo count(glob("/run/aivisiory-http-deadlines/request-*.json")?:[]);'])
        check('request deadline control files cleaned',files=='0')
        check('health after all wallclock faults','WEB_READY' in run(['exec','-w','/var/www/html',name,'php','scripts/web_ready.php']))
        wall_deadline_result={'profiles':profiles,'limit_seconds':2,'keepalive_same_pid':True,'completion_race_attempts':3,'real_api_session_wait_expiry':True,'commit_ack_deadline_reconciliation':wall_ack,'concurrent_request_isolation':True,'control_corruption_fail_closed':True,'control_files_remaining':int(files),'scope':'Own Apache PHP handler lifecycle including entry/session-independent CPU,SQL/progress and flush;network ingress/queue handled separately'}
    check('container survived real requests',json.loads(run(['inspect',name]))[0]['State']['Running'])
    completed=True
finally:
    if fixture:
        try:
            if os.getenv('AIVISIORY_WEB_JOB_FRAMING')=='YES':support('HttpFramingFixture20261116.php','cleanup')
            if os.getenv('AIVISIORY_WEB_STORAGE_CONTROL')=='YES':support('ImportStorageRecoveryFixture20261116.php','cleanup')
            support('SyncAdmissionHttpFixture20261115.php','cleanup');support('BrowserUploadFixture.php','cleanup');checks.append({'name':'own fixture cleanup','pass':True})
        except Exception:errors.append('OWN_FIXTURE_CLEANUP_FAILED')
    if created:
        try:run(['rm','-f',name]);checks.append({'name':'own temporary Apache removed','pass':True})
        except Exception:errors.append('OWN_CONTAINER_CLEANUP_FAILED')
    if proxy_created:
        try:run(['rm','-f',proxy_name]);checks.append({'name':'own temporary MySQL ack proxy removed','pass':True})
        except Exception:errors.append('OWN_PROXY_CLEANUP_FAILED')
    if envpath and os.path.exists(envpath):os.unlink(envpath)
    proof={'completed':completed,'additional_routes':additional_routes_result,'parallel_fresh_maximum':parallel_fresh_result,'fresh_maximum_endurance':fresh_result,'parallel_profile':load_result,'saturation_profile':saturation_result,'body_timeout_profile':body_result,'truncated_json_profile':truncated_result,'framing_matrix':framing_result,'job_framing_matrix':job_framing_result,'tmpfs_profile':tmpfs_result,'full_storage_profile':full_storage_result,'low_storage_profile':low_storage_result,'maximum_content_profile':max_content_result,'db_read_timeout_profile':db_read_timeout_result,'commit_ack_loss_profile':commit_ack_result,'browser_pending_profile':browser_pending_result,'health_session_profile':health_session_result,'wall_deadline_profile':wall_deadline_result,'diagnostics':diagnostics,'checks':checks,'cleanup_errors':errors,'provider_calls':0,'customer_charges':0,'existing_containers_restarted':False,'scope':'Own isolated Apache bounded parallel fresh maximum waves;not sustained concurrency or production SLA' if parallel_fresh_result is not None else 'Own isolated Apache sequential fresh maximum computation endurance;not production SLA or full service acceptance' if fresh_result is not None else 'Own isolated Apache bounded saved-read/replay concurrency profile;not fresh computation endurance or production SLA' if load_result is not None else 'Short isolated Apache real application smoke,cgroup readback,source read-only,no published ports,existing disposable MySQL;not sustained load/OOM/disk/production rollout'}
    if errors and state:proof['own_fixture_ids']={k:state[k] for k in ['tenant','user','projects']}
    (OUT/'apache.json').write_text(json.dumps(proof,indent=2)+'\n')
    if errors:raise RuntimeError('CLEANUP_REQUIRES_REVIEW')
print(json.dumps({'status':'PASS','checks':len(checks)}))
