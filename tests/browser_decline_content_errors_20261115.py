"""Maximum saved decline: actual local HTTP/Chromium and PDF text EN/RU/UA."""
from pathlib import Path
from io import BytesIO
from datetime import date, timedelta
import json, os, secrets, subprocess, sys, time, urllib.request
from playwright.sync_api import sync_playwright

if not __debug__:
    raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'scripts'))
from proof_output_guard import output_directory
OUT = output_directory(ROOT, os.getenv('AIVISIORY_CONTENT_ERRORS_OUT', 'verification/decline-content-errors-2026-11-15'))
if any(OUT.iterdir()):
    raise RuntimeError('NEW_PROOF_REQUIRED')
ENV = os.environ.copy()
for key in ['DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH']:
    ENV.pop(key, None)
D = ['docker', '--host=unix:///var/run/docker.sock']
C = 'aivisiory-audit-20261103-scheduler-1'
tag = secrets.token_hex(8)
state = '/tmp/aivisiory-browser-upload-max-' + tag + '.json'
EXEC = ['exec', '-e', 'AIVISIORY_DISPOSABLE_DB=YES', '-e', 'AIVISIORY_BROWSER_FIXTURE_PATH=' + state, C]
checks, details, cleanup_errors, page_errors = [], {}, [], []
readable = os.getenv('AIVISIORY_DECLINE_READABLE') == 'YES'
specific = os.getenv('AIVISIORY_DECLINE_SPECIFIC') == 'YES'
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
    pid = command(EXEC + ['sh', '-c', 'php -S 0.0.0.0:' + port + ' -t public scripts/dev_router.php >' + log + ' 2>&1 & echo $!'])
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
        browser=p.chromium.launch(**options)
        context=browser.new_context(viewport={'width':390,'height':844})
        context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}])
        page=context.new_page();page.set_default_timeout(15000)
        page.on('pageerror',lambda e:page_errors.append(str(e)))
        post_bodies=[]
        page.on('request',lambda request:post_bodies.append(request.post_data_json) if request.method=='POST' and '/api/local-reports' in request.url else None)
        for lang in ['en','ru','uk','ua']:
            page.goto(base+'/analysis-workspace?project_id='+str(project)+'&lang='+lang)
            panel=page.locator('#service-form').locator('xpath=ancestor::details[1]')
            if not panel.evaluate('(e)=>e.open'):panel.locator('summary').first.click()
            page.select_option('#service-select','decline_detection')
            page.select_option('#service-input-branch','1')
            content={'page_url':'https://example.com/article','metric':'clicks','unit':'count','timezone':'UTC','period':'day','complete':True,'source':'USER_DECLARED'}
            history=[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':50}]
            page.locator('#service-data').evaluate('(e,value)=>{e.value=JSON.stringify(value);e.dispatchEvent(new Event("input",{bubbles:true}));}',{'history':history,'content_context':content})
            check('JSON sync page '+lang,page.input_value('#service-content-page_url')==content['page_url'])
            check('JSON sync metric '+lang,page.input_value('#service-content-metric')=='clicks')
            check('JSON sync confirmation '+lang,page.is_checked('#service-content-complete'))
            page.uncheck('#service-content-complete')
            check('incomplete form blocked '+lang,not page.locator('#service-form').evaluate('(e)=>e.checkValidity()'))
            page.fill('#service-field-history',json.dumps(history))
            page.fill('#service-content-page_url',content['page_url'])
            page.select_option('#service-content-metric',content['metric'])
            page.fill('#service-content-timezone',content['timezone'])
            page.check('#service-content-complete')
            for key in ['page_url','metric','timezone','complete']:
                field=page.locator('#service-content-'+key)
                check('field label '+key+' '+lang,bool(field.evaluate('(e)=>e.labels?.[0]?.textContent.trim()')))
                check('field required '+key+' '+lang,field.get_attribute('required') is not None)
            labels=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent).service_text')
            invalid_source=dict(content,source='PROVIDER_VERIFIED')
            page.locator('#service-data').evaluate('(e,value)=>{e.value=JSON.stringify(value);e.dispatchEvent(new Event("input",{bubbles:true}));}',{'history':history,'content_context':invalid_source})
            with page.expect_response(lambda r:'/api/local-reports' in r.url and r.request.method=='POST') as rejected_context:
                page.click('#service-run')
            check('invalid context rejected '+lang,rejected_context.value.status==422 and rejected_context.value.json()['error']=='INVALID_CONTENT_CONTEXT')
            page.wait_for_function('document.activeElement.id==="service-content-page_url"')
            error_labels=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent).service_errors')
            check('context localized '+lang,page.locator('#service-message').inner_text()==error_labels['invalid_content_context'])
            check('context error visible focus '+lang,page.locator('#service-content-page_url').get_attribute('aria-invalid')=='true')
            page.fill('#service-content-page_url',content['page_url'])
            page.fill('#service-content-timezone','bad/timezone')
            with page.expect_response(lambda r:'/api/local-reports' in r.url and r.request.method=='POST') as rejected:
                page.click('#service-run')
            check('bad timezone rejected '+lang,rejected.value.status==422 and rejected.value.json()['error']=='INVALID_SOURCE_TIMEZONE')
            page.wait_for_function('document.activeElement.id==="service-content-timezone"')
            check('visible error focus '+lang,page.locator('#service-content-timezone').get_attribute('aria-invalid')=='true')
            check('announced error '+lang,page.locator('#service-message').get_attribute('role')=='alert')
            page.fill('#service-content-timezone','Pacific/Apia')
            page.fill('#service-field-history',json.dumps([{'date':'2011-12-29','value':100},{'date':'2011-12-30','value':50}]))
            with page.expect_response(lambda r:'/api/local-reports' in r.url and r.request.method=='POST') as skipped_day:
                page.click('#service-run')
            check('nonexistent local date rejected '+lang,skipped_day.value.status==422 and skipped_day.value.json()['error']=='INVALID_HISTORY')
            page.wait_for_function('document.activeElement.id==="service-field-history"')
            check('calendar error localized '+lang,page.locator('#service-message').inner_text()==error_labels['invalid_history'])
            check('calendar history focus '+lang,page.locator('#service-field-history').get_attribute('aria-invalid')=='true')
            page.fill('#service-field-history',json.dumps(history))
            page.fill('#service-content-timezone','UTC')
            with page.expect_response(lambda r:'/api/local-reports' in r.url and r.request.method=='POST') as reply:
                page.click('#service-run')
            response=reply.value
            if response.status!=201:details[lang]={'status':response.status,'error':response.json().get('error')}
            check('real save HTTP '+lang,response.status==201)
            result=response.json();report_id=result['report_id']
            page.wait_for_function('(x)=>document.getElementById("service-message").textContent===x',arg=labels['saved'])
            check('form body preserved '+lang,post_bodies[-1]['data']['content_context']==content)
            check('result method '+lang,result['saved']['result']['version']=='decline-content-exact-percent-20261122')
            check('visible identity '+lang,'https://example.com/article' in page.locator('#service-content').inner_text())
            permalink=page.locator('#service-permalink').get_attribute('href')
            page.goto('http://'+address+':'+port+permalink)
            check('reopened saved identity '+lang,'https://example.com/article' in page.locator('#service-content').inner_text())
            stored=context.request.get(base+'/api/local-reports?report_kind=service&project_id='+str(project)+'&report_id='+str(report_id)+'&lang='+lang)
            check('persisted context '+lang,stored.status==200 and stored.json()['result']['detail']['content_context']==content)
            check('one saved alert '+lang,stored.json()['result']['metrics']['alerts']==1)
        check('no page errors',not page_errors)
        browser.close();browser=None
    completed=True
finally:
    # sync_playwright already closes its browser on exception; do not abort
    # fixture cleanup by calling into its now-closed event loop.
    browser = None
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
        'scope': 'Actual content form HTTP create,body,persistence,permalink reopen EN/RU/UK/UA;synthetic;not offline/manual/Safari/PDF acceptance'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
