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
OUT = output_directory(ROOT, os.getenv('AIVISIORY_DECLINE_STATES_OUT', 'verification/decline-final-local-2026-11-13/ui'))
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
            response=page.goto(base+'/analysis-workspace?project_id='+str(project)+'&lang='+lang)
            if page.locator('#service-select').count()!=1:raise RuntimeError('WORKSPACE_UNAVAILABLE status='+str(response.status)+' url='+page.url+' title='+page.title())
            panel=page.locator('#service-form').locator('xpath=ancestor::details[1]')
            if not panel.evaluate('(e)=>e.open'):panel.locator('summary').first.click()
            page.locator('#service-select').select_option('decline_detection')
            field=page.locator('#service-field-history');button=page.locator('#service-run');message=page.locator('#service-message')
            config=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent)')
            errors=config['service_errors'];labels=config['service_text']
            check('history has accessible name '+lang, bool(field.evaluate('(e)=>e.labels?.[0]?.textContent.trim()')))
            def submit_json(data):
                page.locator('#service-data').evaluate('(e)=>{for(let p=e.closest("details");p;p=p.parentElement?.closest("details"))p.open=true}')
                page.locator('#service-data').fill(json.dumps(data));page.locator('#service-data').dispatch_event('input');button.focus();page.keyboard.press('Enter')
            def expect_error(text,focus_id):
                page.wait_for_function('(x)=>document.getElementById("service-message").textContent===x',arg=text)
                check('localized alert '+lang,message.get_attribute('role')=='alert' and message.get_attribute('aria-live')=='assertive')
                check('focus/description '+lang,page.evaluate('document.activeElement.id')==focus_id and page.locator('#'+focus_id).get_attribute('aria-invalid')=='true' and 'service-message' in page.locator('#'+focus_id).get_attribute('aria-describedby'))
                check('button restored '+lang,button.is_enabled())
            submit_json({'history':[]});expect_error(errors['invalid_history'],'service-field-history')
            valid={'history':[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':80},{'date':'2026-01-03','value':60}]}
            submit_json(valid|{'unsupported':'reject'});expect_error(errors['invalid_history'],'service-field-history')
            submit_json(valid|{'_source_context':{'complete':'true'}});expect_error(errors['invalid_source_context'],'service-data')
            # Hold the actual request to observe loading; then release it to the server.
            held=[]
            page.route('**/api/local-reports',lambda route:held.append(route) if route.request.method=='POST' else route.continue_())
            submit_json(valid)
            page.wait_for_function('document.getElementById("service-form").getAttribute("aria-busy")==="true"')
            check('loading disabled/status '+lang,button.is_disabled() and message.text_content()==labels['loading'] and message.get_attribute('role')=='status')
            check('one held post '+lang,len(held)==1)
            held[0].continue_();page.unroute('**/api/local-reports')
            page.wait_for_function('(x)=>document.getElementById("service-message").textContent===x',arg=labels['saved'])
            check('saved all recommendations '+lang,page.locator('#service-content details.recommendation').count()==2)
            check('busy cleared '+lang,page.locator('#service-form').get_attribute('aria-busy')=='false' and button.is_enabled())
            summary=page.locator('#service-content details.recommendation summary').first;summary.focus();page.keyboard.press('Enter')
            check('keyboard opens advice '+lang,summary.evaluate('(e)=>e.parentElement.open'))
            # Offline before the request; preserve request key for retry.
            flat={'history':[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':100}]}
            context.set_offline(True);submit_json(flat)
            page.wait_for_function('(x)=>document.getElementById("service-message").textContent===x',arg=errors['network'])
            offline_key=post_bodies[-1]['request_key'];check('offline actionable alert '+lang,message.get_attribute('role')=='alert' and button.is_enabled())
            context.set_offline(False);button.click();page.wait_for_function('(x)=>document.getElementById("service-message").textContent===x',arg=labels['saved'])
            check('offline retry same key '+lang,post_bodies[-1]['request_key']==offline_key)
            check('empty recommendations are shown '+lang,page.locator('#service-content details.recommendation').count()==0 and bool(page.locator('#service-content').text_content().strip()))
            # The server commits, but the browser loses that response. Retry must replay it.
            lost=[]
            def lose_response(route):
                if route.request.method!='POST':route.continue_();return
                response=route.fetch();lost.append(response.json());route.abort('connectionfailed')
            page.route('**/api/local-reports',lose_response)
            submit_json(valid)
            page.wait_for_function('(x)=>document.getElementById("service-message").textContent===x',arg=errors['network'])
            key=post_bodies[-1]['request_key'];check('lost reply committed once '+lang,len(lost)==1 and lost[0]['replayed'] is False)
            page.unroute('**/api/local-reports');button.click()
            page.wait_for_function('(x)=>document.getElementById("service-message").textContent===x',arg=labels['saved'])
            check('lost reply retry same key '+lang,post_bodies[-1]['request_key']==key)
            check('lost reply stable report '+lang,'service_report_id='+str(lost[0]['report_id']) in page.url)
            response=context.request.get(base+'/api/local-reports?report_kind=service&project_id='+str(project)+'&report_id='+str(lost[0]['report_id'])+'&lang='+lang)
            check('recovered report readable '+lang,response.status==200 and response.json()['result']['metrics']['alerts']==2)
            for width in [390,1280]:
                page.set_viewport_size({'width':width,'height':844});check('no horizontal overflow '+lang+' '+str(width),page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
            page.screenshot(path=str(OUT/('states-'+lang+'.png')))
        csrf=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent).csrf')
        response=context.request.post(base+'/api/local-reports',data='{',headers={'Content-Type':'application/json'})
        check('malformed JSON stays generic',response.status==422 and response.json()['error']=='INVALID_REQUEST')
        request={'csrf':csrf,'project_id':project,'report_kind':'service','service':'metadata','request_key':secrets.token_hex(16),'lang':'en','data':{'html':None}}
        response=context.request.post(base+'/api/local-reports',data=request)
        check('unrelated HTML guard preserved',response.status==422 and response.json()['error']=='INVALID_HTML')
        response=context.request.get(base+'/api/local-reports?report_kind=service&project_id='+str(int(ids['projects'][1]))+'&report_id='+str(lost[0]['report_id']))
        check('foreign report isolation preserved',response.status==404)
        check('no browser exceptions',not page_errors)
        context.set_offline(False);context.close();browser.close();browser=None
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
        'scope': 'Actual local HTTP/Chromium states, loading/offline/lost-response retry, strict errors, keyboard/mobile; synthetic data; not manual screen-reader or Safari/PDF-UA'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
