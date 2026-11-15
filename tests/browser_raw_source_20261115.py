"""Source-file byte preflight on real HTTP pages and browser Files; readers are spied, no import semantics claim."""
from pathlib import Path
from io import BytesIO
from datetime import date, timedelta
import hashlib, json, os, secrets, subprocess, sys, time, urllib.request
from playwright.sync_api import sync_playwright

if not __debug__:
    raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'scripts'))
from proof_output_guard import output_directory
pilot=os.getenv('AIVISIORY_PREFLIGHT_PILOT','YES')
if pilot not in ['YES','NO']:raise RuntimeError('INVALID_TEST_FLAG')
OUT=output_directory(ROOT,'verification/raw-source-import-2026-11-15/browser-r2')
if any(OUT.iterdir()):
    raise RuntimeError('NEW_PROOF_REQUIRED')
ENV = os.environ.copy()
for key in ['DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH']:
    ENV.pop(key, None)
D = ['docker', '--host=unix:///var/run/docker.sock']
C = 'aivisiory-audit-20261103-scheduler-1'
tag = secrets.token_hex(8)
state = '/tmp/aivisiory-browser-upload-max-' + tag + '.json'
EXEC = ['exec','-e','AIVISIORY_PILOT_LIMITS='+pilot,'-e','AIVISIORY_LARGE_DATASET_ENABLED=YES', '-e', 'AIVISIORY_DISPOSABLE_DB=YES', '-e', 'AIVISIORY_BROWSER_FIXTURE_PATH=' + state, C]
checks, details, cleanup_errors, page_errors = [], {}, [], []
ids = pid = browser = None
completed = False
log = '/tmp/decline-max-' + tag + '.log'

def command(args):
    r = subprocess.run(D + args, cwd=ROOT, env=ENV, text=True, capture_output=True, timeout=60)
    if r.returncode:
        raise RuntimeError('LOCAL_COMMAND_FAILED: ' + r.stderr[-700:])
    return r.stdout.strip()

def check(name, ok):
    checks.append({'name': name, 'status': 'PASS' if ok else 'FAIL'})
    assert ok, name

def fixture(action):
    return json.loads(command(EXEC + ['php', 'tests/support/BrowserUploadFixture.php', action]))

try:
    networks = json.loads(command(['inspect', '--format', '{{json .NetworkSettings.Networks}}', C]))
    addresses = [x['IPAddress'] for x in networks.values() if x.get('IPAddress')]
    if len(addresses) != 1:
        raise RuntimeError('ONE_LOCAL_ADDRESS_REQUIRED')
    address = addresses[0]
    port = command(EXEC + ['php', '-r', '$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);'])
    if not port.isdigit():
        raise RuntimeError('INVALID_PORT')
    pid = command(EXEC + ['sh', '-c', 'php -d post_max_size=17M -S 0.0.0.0:' + port + ' -t public scripts/dev_router.php >' + log + ' 2>&1 & echo $!'])
    if not pid.isdigit() or int(pid) < 2:
        raise RuntimeError('INVALID_OWN_PID')
    base = 'http://' + address + ':' + port + '/aivisiory'
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    for _ in range(40):
        try:
            opener.open(base + '/login?lang=en', timeout=1).close()
            break
        except OSError:
            time.sleep(.1)
    else:
        raise RuntimeError('LOCAL_SERVER_UNAVAILABLE')
    ids = fixture('create')
    t, u, project = (int(ids['tenant']), int(ids['user']), int(ids['projects'][0]))
    with sync_playwright() as p:
        options={'executable_path':'/usr/bin/chromium','headless':True,'args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
        if ENV.get('HTTP_PROXY'):options['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
        browser=p.chromium.launch(**options);context=browser.new_context();context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);context.add_init_script("let rawClient;Object.defineProperty(globalThis,'RawSourceUpload',{configurable:true,get(){return rawClient},set(value){rawClient={...value,send:async(url,header,file)=>{globalThis.lastRawHeader={url,header};return value.send(url,header,file)}}}})");page=context.new_page();page.set_default_timeout(20000);page.on('pageerror',lambda e:page_errors.append(str(e)))
        csv=b'\xef\xbb\xbfDate,Query,Page,Clicks,Impressions,Position\r\n2026-10-20,q,https://example.org/a,1,2,3\r\n'
        captured=[]
        page.on('request',lambda r:captured.append((r.url,r.post_data_buffer)) if r.method=='POST' and r.headers.get('content-type')=='application/vnd.aivisiory.source' else None)
        def remove(kind,result,config):
            payload={'project_id':project,'csrf':config['csrf'],'lang':'en','id':result['id'],'action':'delete_completed' if kind=='batch' else 'erase'}
            if kind=='large':payload['confirmation']='DELETE LARGE DATASET'
            r=context.request.post(base+'/api/'+('batch-imports' if kind=='batch' else 'large-datasets'),data=payload);check('remove own '+kind+result['id'],r.status==200)
        for lang in ['en','ru','uk','ua']:
            for kind in ['batch','large']:
                route='batch-imports' if kind=='batch' else 'large-datasets';page.goto(base+'/'+route+'?project_id='+str(project)+'&lang='+lang)
                config=page.locator('#'+('batch-config' if kind=='batch' else 'large-dataset-config')).evaluate('(e)=>JSON.parse(e.textContent)');check('raw enabled '+kind+lang,config['raw_source'] is True)
                prefix='import' if kind=='batch' else 'upload';page.locator('#'+prefix+'-start').fill('2026-10-01');page.locator('#'+prefix+'-end').fill('2026-10-31');page.locator('#'+prefix+'-file').set_input_files({'name':'data.csv','mimeType':'text/csv','buffer':csv})
                with page.expect_response(lambda r:r.request.method=='POST' and r.request.headers.get('content-type')=='application/vnd.aivisiory.source') as event:page.locator('#import-new' if kind=='batch' else '#upload-begin').click()
                response=event.value;body=response.json();details[kind+lang]={'http':response.status,'error':body.get('error')};check('raw HTTP200 '+kind+lang,response.status==200)
                result=body['result'];check('complete source '+kind+lang,result['state']=='COMPLETED' and result['rows']==1);check('independent raw receipt '+kind+lang,body['source_file']['sha256']==hashlib.sha256(csv).hexdigest() and body['source_file']['bytes']==len(csv))
                page.wait_for_function("id=>!document.getElementById(id).matches(':disabled')",arg='import-new' if kind=='batch' else 'upload-begin')
                sent=page.evaluate('globalThis.lastRawHeader');url=base+'/api/'+('batch-imports' if kind=='batch' else 'large-datasets');raw=json.dumps(sent['header']).encode()+b'\n'+csv;check('client original digest '+kind+lang,sent['header']['sha256']==hashlib.sha256(csv).hexdigest())
                replay=context.request.post(url,data=raw,headers={'Content-Type':'application/vnd.aivisiory.source'});check('lost-response retry same id '+kind+lang,replay.status==200 and replay.json()['result']['id']==result['id']);remove(kind,result,config)
        # Direct bypass and protocol errors, not browser-preflight dependent.
        endpoint=base+'/api/large-datasets';row={'date':'2026-10-20','query':'q','url':'https://example.org/a','clicks':1,'impressions':2,'position':3};source=json.dumps([row]).encode();h={'csrf':config['csrf'],'project_id':project,'service':'gsc','metadata':{'start':'2026-10-01','end':'2026-10-31'},'request_key':secrets.token_hex(16),'format':'json','lang':'ru','sha256':hashlib.sha256(source).hexdigest()}
        def send(header,data):return context.request.post(endpoint,data=json.dumps(header).encode()+b'\n'+data,headers={'Content-Type':'application/vnd.aivisiory.source'})
        response=context.request.post(endpoint,data={'csrf':config['csrf'],'project_id':project,'action':'create','service':'gsc','metadata':h['metadata'],'source_sha256':h['sha256'],'request_key':h['request_key']});check('normalized bypass blocked',response.status==409 and response.json()['error']=='RAW_SOURCE_REQUIRED')
        bad={**h,'csrf':'wrong'};response=send(bad,source);check('csrf rejected',response.status==403)
        response=send({**h,'sha256':'0'*64},source);check('wrong source hash rejected',response.status==409)
        response=send(h,b' '*(16777217));check('actual over16MiB rejected',response.status==422 and response.json()['error']=='PILOT_SOURCE_FILE_LIMIT')
        over=json.dumps([row]*10001).encode();response=send({**h,'sha256':hashlib.sha256(over).hexdigest()},over);check('direct overrows rejected before import',response.status==422 and response.json()['error']=='PILOT_ROW_LIMIT')
        exact=source+b' '*(16777216-len(source));response=send({**h,'sha256':hashlib.sha256(exact).hexdigest()},exact);details['exact16']={'http':response.status,'error':response.json().get('error')};check('exact16MiB HTTP accepted',response.status==200 and response.json()['source_file']['bytes']==16777216);remove('large',response.json()['result'],config)
        check('no browser exceptions',not page_errors);context.close();browser.close();browser=None
    completed=True
finally:
    # sync_playwright already closes its browser on exception; do not abort
    # fixture cleanup by calling into its now-closed event loop.
    browser = None
    if ids:
        try:
            cleanup_php="require 'src/Db.php';require 'src/ServiceWorkbench/LargeDataset.php';$db=AIVisiory\\Infrastructure\\Db::connect();$u="+str(int(ids['user']))+";$t="+str(int(ids['tenant']))+";foreach(['service_import_row_keys','service_import_chunks'] as $tb)$db->exec('DELETE c FROM '.$tb.' c JOIN service_import_sessions s ON s.id=c.session_id WHERE s.user_id='.$u);$db->exec('DELETE FROM service_import_sessions WHERE user_id='.$u);$q=$db->query('SELECT id,project_id FROM large_datasets WHERE user_id='.$u);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $d)AIVisiory\\ServiceWorkbench\\LargeDataset::erase($db,$t,$u,(int)$d['project_id'],$d['id']);"
            command(EXEC+['php','-r',cleanup_php])
        except Exception as e:
            cleanup_errors.append('raw-'+type(e).__name__)
    if ids:
        try:
            command(EXEC + ['php', '-r', "require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([" + str(int(ids['tenant'])) + ']);'])
            fixture('cleanup')
        except Exception as e:
            cleanup_errors.append(type(e).__name__)
    if pid and pid.isdigit():
        try:
            command(['exec', C, 'kill', pid])
            command(['exec', C, 'rm', '-f', log])
        except Exception as e:
            cleanup_errors.append(type(e).__name__)
    (OUT / 'browser.json').write_text(json.dumps({'completed': completed, 'checks': checks, 'details': details, 'cleanup_errors': cleanup_errors,
        'scope': 'Actual Chromium forms to real raw-byte HTTP/PDO persistence;byte receipt,replay,bypass,CSRF,raw/row limits;synthetic sources only'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'cleanup_errors': cleanup_errors}))
