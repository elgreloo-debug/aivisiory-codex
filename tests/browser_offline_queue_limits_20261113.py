"""Offline project queue: actual local HTTP/Chromium admission error and retry EN/RU/UA."""
from pathlib import Path
from io import BytesIO
from datetime import date, timedelta
import json, os, secrets, subprocess, sys, time, urllib.request
from playwright.sync_api import sync_playwright
from pypdf import PdfReader

if not __debug__:
    raise RuntimeError('ASSERTIONS_REQUIRED')
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'scripts'))
from proof_output_guard import output_directory
OUT = output_directory(ROOT, os.getenv('AIVISIORY_PROJECT_QUEUE_UI_OUT', 'verification/project-queues-resources-2026-11-13/browser'))
if any(OUT.iterdir()):
    raise RuntimeError('NEW_PROOF_REQUIRED')
ENV = os.environ.copy()
for key in ['DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH']:
    ENV.pop(key, None)
D = ['docker', '--host=unix:///var/run/docker.sock']
C = 'aivisiory-audit-20261103-scheduler-1'
tag = secrets.token_hex(8)
state = '/tmp/aivisiory-browser-upload-max-' + tag + '.json'
EXEC = ['exec','-e','AIVISIORY_PILOT_LIMITS=YES', '-e', 'AIVISIORY_DISPOSABLE_DB=YES', '-e', 'AIVISIORY_BROWSER_FIXTURE_PATH=' + state, C]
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
    data=json.loads((ROOT/'tests/fixtures/service_inputs_v276.json').read_text())['inputs']['keyword_research']
    with sync_playwright() as p:
        options={'executable_path':'/usr/bin/chromium','headless':True,'args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
        if ENV.get('HTTP_PROXY'):options['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
        browser=p.chromium.launch(**options);context=browser.new_context();context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}]);page=context.new_page();page.set_default_timeout(15000)
        for lang in ['en','ru','uk','ua']:
            page.goto(base+'/analysis-workspace?project_id='+str(project)+'&lang='+lang);config=page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent)')
            def post(path,**fields):return context.request.post(base+'/api/'+path,data={'csrf':config['csrf'],'project_id':project,**fields})
            reports=[];queued=[]
            for i in range(3):
                r=post('local-reports',report_kind='service',service='keyword_research',data=data,lang=lang,request_key=secrets.token_hex(16));check('save fixture '+lang+str(i),r.status==201);reports.append(r.json()['report_id'])
                if i<2:
                    r=post('offline-jobs',action='from_report',report_id=reports[-1],data=data,lang=lang);check('two queued '+lang+str(i),r.status==200);queued.append(r.json()['job']['job_id'])
            page.evaluate('(d)=>document.dispatchEvent(new CustomEvent("workbench-saved",{detail:d}))',{'report_id':reports[-1],'data':data,'lang':lang})
            button=page.locator('#billing-prepare');button.evaluate('(e)=>{for(let p=e.closest("details");p;p=p.parentElement?.closest("details"))p.open=true}')
            with page.expect_response(lambda r:'/api/offline-jobs' in r.url and r.request.method=='POST') as waited:button.click()
            r=waited.value;check('offline admission HTTP429 '+lang,r.status==429 and r.json()['error']=='PROJECT_QUEUE_LIMIT')
            phrase={'en':'The shared project queue is full or busy.','ru':'Общая очередь проекта заполнена или занята.','uk':'Спільна черга проєкту заповнена або зайнята.','ua':'Спільна черга проєкту заповнена або зайнята.'}[lang]
            page.wait_for_function('s=>document.getElementById("billing-status").textContent.includes(s)',arg=phrase);check('quota localized '+lang,phrase in page.locator('#billing-status').text_content() and button.is_enabled())
            check('cancel frees capacity '+lang,post('offline-jobs',action='cancel',job_id=queued[0]).status==200)
            button.click();page.wait_for_function('s=>document.getElementById("billing-job-id").value===s',arg='report-'+str(reports[-1]));check('retry same report succeeds '+lang,page.input_value('#billing-job-id')=='report-'+str(reports[-1]))
            for job in [queued[1],'report-'+str(reports[-1])]:check('cancel own queued job '+lang,post('offline-jobs',action='cancel',job_id=job).status==200)
        context.close();browser.close();browser=None
    completed=True
finally:
    # sync_playwright already closes its browser on exception; do not abort
    # fixture cleanup by calling into its now-closed event loop.
    browser = None
    if ids:
        try:
            command(EXEC + ['php', '-r', "require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([" + str(project) + "]);$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([" + str(int(ids['tenant'])) + ']);'])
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
        'scope': 'Actual offline project admission HTTP429/EN-RU-UA UI and cancel/retry on synthetic reports; no providers or customer funds'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
