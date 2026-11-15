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
OUT = output_directory(ROOT, os.getenv('AIVISIORY_REPORT_A11Y_OUT', 'verification/seo-report-list-2026-11-15/a11y'))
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
        def luminance(rgb):
            values=[int(x)/255 for x in rgb.removeprefix('rgb(').removesuffix(')').split(',')]
            return sum(w*(v/12.92 if v<=.04045 else ((v+.055)/1.055)**2.4) for w,v in zip([.2126,.7152,.0722],values))
        def ratio(a,b):
            lo,hi=sorted([luminance(a),luminance(b)]);return (hi+.05)/(lo+.05)
        for lang in ['en','ru','uk','ua']:
            page.goto(base+'/seo-reports?project_id='+str(project)+'&lang='+lang)
            check('one main '+lang,page.locator('main').count()==1)
            check('one heading '+lang,page.locator('h1').count()==1 and bool(page.locator('h1').inner_text()))
            check('document language '+lang,page.locator('html').get_attribute('lang')==('uk' if lang=='ua' else lang))
            links=page.locator('main a')
            check('named links '+lang,links.count()==2 and all(links.nth(i).inner_text().strip() for i in range(links.count())))
            colors=page.locator('main a').first.evaluate('(e)=>({fg:getComputedStyle(e).color,bg:getComputedStyle(document.body).backgroundColor,text:getComputedStyle(document.body).color})')
            contrast=ratio(colors['fg'],colors['bg']);check('link contrast '+lang,contrast>=4.5);check('body contrast '+lang,ratio(colors['text'],colors['bg'])>=4.5)
            page.keyboard.press('Tab');check('first link keyboard '+lang,links.first.evaluate('(e)=>document.activeElement===e'))
            focus=links.first.evaluate('(e)=>({style:getComputedStyle(e).outlineStyle,width:parseFloat(getComputedStyle(e).outlineWidth),color:getComputedStyle(e).outlineColor})')
            check('visible focus '+lang,focus['style']=='solid' and focus['width']>=2 and ratio(focus['color'],colors['bg'])>=3)
            page.keyboard.press('Tab');check('second link keyboard '+lang,links.nth(1).evaluate('(e)=>document.activeElement===e'))
            for width in [390,1280]:
                page.set_viewport_size({'width':width,'height':844});check('no horizontal overflow '+lang+' '+str(width),page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
            details[lang]={'link_contrast':round(contrast,3)}
        check('no JS errors',not page_errors)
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
        'scope': 'Real Chromium report-list landmarks,link names,Tab/focus,computed contrast,mobile overflow;not manual screen-reader/Firefox/Safari'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
