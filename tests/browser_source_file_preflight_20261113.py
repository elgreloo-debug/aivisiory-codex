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
OUT=output_directory(ROOT,'verification/source-file-preflight-2026-11-13/browser-'+pilot.lower())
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
        browser=p.chromium.launch(**options);context=browser.new_context(viewport={'width':390,'height':844})
        context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);context.add_init_script('''for(const [name,method] of [['BatchImportReader','nativeInfo'],['LargeUploadReader','inspect']]){let reader;Object.defineProperty(window,name,{configurable:true,get(){return reader},set(value){reader={...value,[method]:async()=>{window.preflightReads=(window.preflightReads||0)+1;throw Error('PREFLIGHT_TEST_STOP')}}}})}''')
        page=context.new_page();page.set_default_timeout(15000)
        page.on('pageerror',lambda e:page_errors.append(str(e)));posts=[]
        page.on('request',lambda request:posts.append(request.url) if request.method=='POST' else None)
        for lang in ['en','ru','uk','ua']:
            for kind in ['batch','large']:
                route='batch-imports' if kind=='batch' else 'large-datasets'
                response=page.goto(base+'/'+route+'?project_id='+str(project)+'&lang='+lang)
                check('page HTTP200 '+kind+lang,response.status==200)
                config_id='batch-config' if kind=='batch' else 'large-dataset-config'
                config=page.locator('#'+config_id).evaluate('(e)=>JSON.parse(e.textContent)')
                expected=(16 if pilot=='YES' else (64 if kind=='batch' else 256))*1024*1024
                check('server active source limit '+kind+lang,config['source_file_bytes']==expected)
                check('preflight script loaded '+kind+lang,page.evaluate('typeof globalThis.SourceFilePreflight?.validate')=='function')
                file_id='import-file' if kind=='batch' else 'upload-file'
                prefix='import' if kind=='batch' else 'upload'
                page.locator('#'+prefix+'-start').fill('2026-01-01');page.locator('#'+prefix+'-end').fill('2026-01-02')
                # Native browser File objects; reader spies stop before parsing/import creation.
                page.evaluate('window.preflightReads=0')
                button=page.locator('#import-new' if kind=='batch' else '#upload-begin')
                for size,allowed in [(0,False),(expected+1,False),(expected,True),(expected-1,True)]:
                    count=len(posts)
                    page.evaluate("([id,size])=>{window.preflightReads=0;const t=new DataTransfer();const block=new Blob([new Uint8Array(1048576)]);const parts=Array(Math.floor(size/1048576)).fill(block);if(size%1048576)parts.push(block.slice(0,size%1048576));t.items.add(new File(parts,'synthetic.csv',{type:'text/csv'}));document.getElementById(id).files=t.files}",[file_id,size])
                    button.click();page.wait_for_timeout(80)
                    check('read gate '+kind+lang+str(size),page.evaluate('window.preflightReads')==(1 if allowed else 0))
                    check('no POST before reader '+kind+lang+str(size),len(posts)==count)
                    if not allowed:
                        expected_text=config['source_file_error'] if kind=='batch' else config['upload']['source_size']
                        actual=page.locator('#import-progress' if kind=='batch' else '#upload-error').text_content()
                        check('localized source error '+kind+lang+str(size),expected_text in actual)
                    check('controls restored '+kind+lang+str(size),button.is_enabled())
                check('mobile no page overflow '+kind+lang,page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
        check('no browser exceptions',not page_errors)
        context.close();browser.close();browser=None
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
        'scope': 'Real browser File.size and HTTP page policy; reader spies stop parsing; not import semantics or server original-byte verification'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
