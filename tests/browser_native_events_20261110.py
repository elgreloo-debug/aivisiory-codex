"""Local Playwright acceptance of native GSC/GA4 JSON upload, resume and errors; no external API."""
from pathlib import Path
import hashlib, json, os, secrets, subprocess, tempfile, time, urllib.request
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/os.getenv('AIVISIORY_BROWSER_EVENTS_OUT','verification/native-event-metrics-2026-11-10/browser')
if not OUT.resolve().is_relative_to((ROOT/'verification').resolve()) or OUT.exists():
    raise SystemExit('NEW_PROOF_REQUIRED')
for parent in OUT.parents:
    if parent==ROOT: break
    if parent.is_symlink() or (parent/'receipt.json').exists(): raise SystemExit('REFUSE_SEALED_OUTPUT')
OUT.mkdir(parents=True)
ENV=os.environ.copy()
for key in ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']: ENV.pop(key,None)
DOCKER=['docker','--host=unix:///var/run/docker.sock']
CONTAINER='aivisiory-audit-20261103-scheduler-1'
fixture_path='/tmp/aivisiory-browser-upload-native-'+secrets.token_hex(8)+'.json'
EXEC=['exec','-e','AIVISIORY_DISPOSABLE_DB=YES','-e','AIVISIORY_LARGE_DATASET_ENABLED=YES','-e','AIVISIORY_ENV=test','-e','AIVISIORY_BROWSER_FIXTURE_PATH='+fixture_path,CONTAINER]
texts=json.loads((ROOT/'config/large_dataset_text_20261106.json').read_text())
checks=[];ids=None;pid=None;browser=None;completed=False;lost=False;lose_next=False;pause_next=False;writes=0
small_regression=os.getenv('AIVISIORY_BROWSER_NATIVE_SMALL')=='YES';source_rows=1001 if small_regression else 7000
temporary=tempfile.TemporaryDirectory(prefix='aivisiory-browser-native-')
temp=Path(temporary.name);details={};cleanup_errors=[]

def command(args):
    run=subprocess.run(DOCKER+args,env=ENV,text=True,capture_output=True,timeout=45)
    if run.returncode: raise RuntimeError('LOCAL_TEST_COMMAND_FAILED: '+run.stderr[-600:])
    return run.stdout.strip()
def fixture(action): return json.loads(command(EXEC+['php','tests/support/BrowserUploadFixture.php',action]))
def check(name,ok):
    checks.append({'name':name,'status':'PASS' if ok else 'FAIL'})
    if not ok: raise AssertionError(name)

try:
    networks=json.loads(command(['inspect','--format','{{json .NetworkSettings.Networks}}',CONTAINER]))
    addresses=[item['IPAddress'] for item in networks.values() if item.get('IPAddress')]
    if len(addresses)!=1: raise RuntimeError('ONE_LOCAL_CONTAINER_ADDRESS_REQUIRED')
    address=addresses[0]
    port=command(EXEC+['php','-r','$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);'])
    if not port.isdigit(): raise RuntimeError('INVALID_LOCAL_PORT')
    log='/tmp/aivisiory-browser-native-'+secrets.token_hex(8)+'.log'
    pid=command(EXEC+['sh','-c','php -S 0.0.0.0:'+port+' -t public scripts/dev_router.php >'+log+' 2>&1 & echo $!'])
    if not pid.isdigit() or int(pid)<2: raise RuntimeError('INVALID_OWN_SERVER_PID')
    base='http://'+address+':'+port+'/aivisiory'
    opener=urllib.request.build_opener(urllib.request.ProxyHandler({}))
    for _ in range(40):
        try: opener.open(base+'/login?lang=en',timeout=1).close();break
        except OSError: time.sleep(.1)
    else: raise RuntimeError('LOCAL_SERVER_UNAVAILABLE')
    ids=fixture('create')
    uid=command(EXEC+['php','-r',"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute(["+str(ids['tenant'])+","+str(ids['projects'][0])+",'https://example.org/article',hash('sha256','https://example.org/article',true)]);echo $db->lastInsertId();"])
    if not uid.isdigit(): raise RuntimeError('OWN_URL_REQUIRED')
    import copy
    data=json.loads((ROOT/'tests/fixtures/p1_input_modes_20261106/extra.json').read_text())['cases']['ga4/native_envelope']['input'];data['response']['metricHeaders'].append({'name':'conversions'});data['response']['rows'][0]['metricValues'].append({'value':'3.000000'})
    good=temp/'good.json';good.write_text(json.dumps(data));bad_data=copy.deepcopy(data);bad_data['response']['rows'][0]['metricValues'][-1]['value']='4';bad=temp/'bad.json';bad.write_text(json.dumps(bad_data))
    with sync_playwright() as playwright:
        launch={'executable_path':'/usr/bin/chromium','args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
        if ENV.get('HTTP_PROXY'): launch['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
        browser=playwright.chromium.launch(**launch);context=browser.new_context(viewport={'width':1280,'height':900})
        context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);page=context.new_page();page.set_default_timeout(20000)
        def wait(predicate):
            deadline=time.monotonic()+30
            while time.monotonic()<deadline:
                if page.evaluate(predicate):return
                page.wait_for_timeout(80)
            raise RuntimeError('BROWSER_STATE_TIMEOUT')
        def api(action,extra=None):
            return page.evaluate("async a=>{const c=JSON.parse(document.getElementById('large-dataset-config').textContent);const r=await fetch('/aivisiory/api/large-datasets?'+new URLSearchParams({project_id:c.project_id,lang:c.lang,action:a.action,...a.extra}));return r.json();}",{'action':action,'extra':extra or {}})
        for lang in ['en','ru','uk']:
            expected=texts[lang]['errors']['native_event_conflict']
            page.goto(base+'/analysis-workspace?project_id='+str(ids['projects'][0])+'&lang='+lang);page.locator('#service-workbench > details').evaluate('e=>e.open=true');page.locator('#service-select').select_option('ga4')
            page.locator('#service-data-file').set_input_files(str(bad));wait("()=>document.getElementById('service-data').value.includes('google_ga4')")
            with page.expect_response(lambda r:r.request.method=='POST' and '/api/local-reports' in r.url) as response:page.locator('#service-run').click()
            reply=response.value;check('workbench422 '+lang,reply.status==422 and reply.json()=={'error':'NATIVE_EVENT_METRIC_CONFLICT'});wait("()=>!document.getElementById('service-run').disabled")
            check('workbench localized '+lang,page.locator('#service-message').inner_text()==expected);check('workbench focus '+lang,page.locator('#service-data').evaluate("e=>e===document.activeElement&&e.getAttribute('aria-invalid')==='true'"))
            page.locator('#service-data-file').set_input_files(str(good));wait("()=>document.getElementById('service-data').value.includes('3.000000')")
            with page.expect_response(lambda r:r.request.method=='POST' and '/api/local-reports' in r.url) as response:page.locator('#service-run').click()
            reply=response.value;check('workbench corrected accepted '+lang,reply.status==201);metrics=reply.json()['saved']['result']['metrics'];check('workbench no summing '+lang,metrics['conversions']==3 and metrics['sessions']==100 and metrics['revenue_cents']==1234)
            page.goto(base+'/large-datasets?project_id='+str(ids['projects'][0])+'&lang='+lang);page.locator('#upload-service').select_option('ga4');page.locator('#upload-start').fill('2026-10-01');page.locator('#upload-end').fill('2026-10-31');page.locator('#upload-currency').fill('KWD');page.locator('#upload-file').set_input_files(str(bad));page.locator('#upload-begin').click();wait("()=>document.getElementById('dataset-upload').getAttribute('aria-busy')==='false'")
            check('large localized '+lang,page.locator('#upload-error').inner_text()==expected);items=api('list')['items'];check('large conflict retains empty OPEN '+lang,len(items)==1 and items[0]['state']=='OPEN' and items[0]['rows']==0)
            page.locator('#upload-confirm').check();page.locator('#upload-discard').click();wait("()=>document.getElementById('dataset-upload').getAttribute('aria-busy')==='false'");check('explicit discard '+lang,not api('list')['items'])
            page.locator('#upload-file').set_input_files(str(good));page.locator('#upload-begin').click();wait("()=>document.getElementById('dataset-upload').getAttribute('aria-busy')==='false'");items=api('list')['items'];check('large corrected completed '+lang,len(items)==1 and items[0]['state']=='COMPLETED');dataset=items[0]['id'];summary=api('summary',{'id':dataset});check('large no summing '+lang,summary['metrics']['conversions']==3 and summary['metrics']['revenue_cents']==1234 and summary['source_context']['event_metric_contract']=='native-ga4-events-20261110')
            page.locator('#dataset-select').select_option(dataset);page.locator('#dataset-confirm').check();page.locator('#dataset-erase').click();wait("()=>document.getElementById('dataset-results').getAttribute('aria-busy')==='false'");check('own complete cleanup '+lang,not api('list')['items'])
        browser.close();browser=None
    completed=True

finally:
    if browser:
        try: browser.close()
        except Exception: pass
    if ids:
        try:
            command(EXEC+['php','-r',"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();foreach(['service_runs','project_urls'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute(["+str(ids['projects'][0])+"]);"])
            fixture('cleanup')
        except Exception as error: cleanup_errors.append(type(error).__name__)
    if pid and pid.isdigit():
        try: command(['exec',CONTAINER,'kill',pid]);command(['exec',CONTAINER,'rm','-f',log])
        except Exception as error: cleanup_errors.append(type(error).__name__)
    temporary.cleanup()
    (OUT/'browser.json').write_text(json.dumps({'completed':completed,'checks':checks,'details':details,'cleanup_errors':cleanup_errors,'profile':'native event conflicts','scope':'Native dual-event conflicts and correction in real local Workbench/LargeDataset forms EN/RU/UK;not live API or full accessibility.'},ensure_ascii=False,indent=2)+'\n')
    if cleanup_errors: raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print('PASS',len(checks),'native event browser checks')
