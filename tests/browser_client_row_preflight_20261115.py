"""Source-file byte preflight on real HTTP pages and browser Files; readers are spied, no import semantics claim."""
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
pilot=os.getenv('AIVISIORY_PREFLIGHT_PILOT','YES')
if pilot not in ['YES','NO']:raise RuntimeError('INVALID_TEST_FLAG')
OUT=output_directory(ROOT,'verification/client-row-preflight-2026-11-15/browser-r4')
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
        native=json.loads((ROOT/'tests/fixtures/p1_input_modes_20261106/extra.json').read_text())['cases']['gsc/native_envelope']['input']
        native['response']['rows']=[native['response']['rows'][0]]*10001;native['response']['rowCount']=10001
        row={'date':'2026-10-20','query':'q','url':'https://example.org/a','clicks':1,'impressions':2,'position':3}
        csv=('Date,Query,Page,Clicks,Impressions,Position\n'+('2026-10-20,"q\nline",https://example.org/a,1,2,3\n')*10001).encode()
        for lang in ['en','ru','uk','ua']:
            for kind in ['batch','large']:
                context=browser.new_context(viewport={'width':390,'height':844});context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);page=context.new_page();page.set_default_timeout(15000)
                page.on('pageerror',lambda e:page_errors.append(str(e)));posts=[]
                def intercept(route):
                    if route.request.method=='POST':
                        posts.append(json.loads(route.request.post_data));route.fulfill(status=503,content_type='application/json',body=json.dumps({'error':'SERVICE_UNAVAILABLE','message':'Test transport stop after preflight'}))
                    else:route.continue_()
                page.route('**/api/**',intercept)
                route='batch-imports' if kind=='batch' else 'large-datasets';response=page.goto(base+'/'+route+'?project_id='+str(project)+'&lang='+lang);check('HTTP200 '+kind+lang,response.status==200)
                cid='batch-config' if kind=='batch' else 'large-dataset-config';config=page.locator('#'+cid).evaluate('(e)=>JSON.parse(e.textContent)');check('server row policy '+kind+lang,config['row_limit']==10000)
                prefix='import' if kind=='batch' else 'upload';page.locator('#'+prefix+'-start').fill('2026-10-01');page.locator('#'+prefix+'-end').fill('2026-10-31');button=page.locator('#import-new' if kind=='batch' else '#upload-begin')
                for name,data in [('over.csv',csv),('native.json',json.dumps(native).encode())]:
                    page.locator('#'+prefix+'-file').set_input_files({'name':name,'mimeType':'text/csv' if name.endswith('.csv') else 'application/json','buffer':data});count=len(posts);button.click()
                    target=page.locator('#import-progress' if kind=='batch' else '#upload-error');page.wait_for_function("id=>!document.getElementById(id).matches(':disabled')",arg='import-new' if kind=='batch' else 'upload-begin');details[kind+lang+name]={'post_actions':[p.get('action') for p in posts],'message':target.text_content()};target.filter(has_text=config['row_limit_error']).wait_for()
                    check('no POST for overrows '+kind+lang+name,len(posts)==count);check('controls restored '+kind+lang+name,button.is_enabled())
                    if kind=='large':check('file error focus '+lang+name,page.locator('#upload-file').get_attribute('aria-invalid')=='true' and page.locator('#upload-file').evaluate('(e)=>e===document.activeElement'))
                content=json.dumps({'start':'2026-10-01','end':'2026-10-31','rows':[row]*10000} if kind=='batch' else [row]*10000).encode();page.locator('#'+prefix+'-file').set_input_files({'name':'valid.json','mimeType':'application/json','buffer':content});count=len(posts);button.click();page.wait_for_function("id=>!document.getElementById(id).matches(':disabled')",arg='import-new' if kind=='batch' else 'upload-begin')
                check('exact10000 reaches create '+kind+lang,len(posts)==count+1 and posts[-1]['action']=='create');context.close()
        check('no browser exceptions',not page_errors);browser.close();browser=None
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
        'scope': 'Real HTTP pages/Chromium parsing:localized overrows/no POST,exact10000 reaches create;create mocked503,no server import or original-byte guarantee'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'cleanup_errors': cleanup_errors}))
