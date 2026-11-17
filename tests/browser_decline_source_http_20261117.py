"""Actual source builder→HTTP Store→comparison UI;own local disposable fixture."""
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
OUT = output_directory(ROOT, os.getenv('AIVISIORY_SOURCE_HTTP_OUT', 'verification/decline-source-http-2026-11-17'))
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
        options={'executable_path':'/usr/bin/chromium','args':['--no-sandbox','--disable-dev-shm-usage','--disable-background-networking']}
        if ENV.get('HTTP_PROXY'):options['proxy']={'server':ENV['HTTP_PROXY'],'bypass':'localhost,127.0.0.1,'+address}
        browser=p.chromium.launch(**options)
        context=browser.new_context(viewport={'width':1280,'height':900})
        context.add_cookies([{'name':'PHPSESSID','value':ids['session'],'url':base,'httpOnly':True,'sameSite':'Lax'}])
        page=context.new_page();page.set_default_timeout(15000)
        page.on('pageerror',lambda e:page_errors.append(str(e)))
        requests=[]
        page.on('request',lambda req:requests.append(req.post_data_json) if req.method=='POST' and '/api/local-reports' in req.url else None)
        for lang in ['en','ru','ua']:
            reports=[]
            for profile in (['baseline','same','different','missing','sampled'] if ENV.get('AIVISIORY_OBSERVATIONS_HTTP')=='YES' else ['baseline','same','different','missing']):
                nav=page.goto(base+'/analysis-workspace?project_id='+str(project)+'&lang='+lang)
                details['navigation']={'status':nav.status,'title':page.title(),'workspace_forms':page.locator('#service-form').count()}
                check('workspace HTTP200 '+lang+'/'+profile,nav.status==200 and page.locator('#service-form').count()==1)
                page.locator('#service-workbench > details').evaluate('(e)=>e.open=true')
                page.select_option('#service-select','decline_detection');page.select_option('#service-input-branch','1')
                page.fill('#service-field-history','[{"date":"2026-01-01","value":100},{"date":"2026-01-02","value":50}]')
                page.fill('#service-content-page_url','https://example.com/article')
                page.select_option('#service-content-metric','clicks');page.fill('#service-content-timezone','UTC');page.check('#service-content-complete')
                if profile!='missing':
                    page.fill('#service-source-property','example.com');page.fill('#service-source-timezone','UTC')
                    page.fill('#service-source-filters','device='+('desktop' if profile=='different' else 'mobile'))
                    page.check('#service-source-complete');page.select_option('#service-source-sampled','true' if profile=='sampled' else 'false');page.click('#service-source-apply')
                with page.expect_response(lambda r:r.request.method=='POST' and '/api/local-reports' in r.url) as reply:page.click('#service-run')
                response=reply.value;check('HTTP create '+lang+'/'+profile,response.status==201)
                record=response.json();reports.append(record['report_id'])
                page.wait_for_function('()=>document.getElementById("service-run").disabled===false')
                check('request scope '+lang+'/'+profile,('_source_context' in requests[-1]['data'])==(profile!='missing'))
                if ENV.get('AIVISIORY_OBSERVATIONS_HTTP')=='YES':
                    table=page.locator('#service-content .decline-observations table')
                    check('visible observations '+lang+'/'+profile,table.count()==1 and table.is_visible())
                    check('literal observation cells '+lang+'/'+profile,table.locator('tbody td').all_inner_texts()==['2026-01-01','2026-01-02','100','50','-50','1'])
                    check('table column semantics '+lang+'/'+profile,table.locator('th[scope="col"]').count()==6)
                    if profile=='sampled':
                        check('sampled observations without advice '+lang,record['saved']['result']['metrics']['alerts']==1 and record['saved']['result']['recommendations']==[] and page.locator('#service-content details.recommendation').count()==0)

                if profile=='baseline':
                    request=requests[-1]
                    replay=context.request.post(base+'/api/local-reports',data=request)
                    check('same key replay '+lang,replay.status==200 and replay.json()['replayed'] and replay.json()['report_id']==record['report_id'])
                    changed=json.loads(json.dumps(request));changed['data']['history'][1]['value']=40
                    conflict=context.request.post(base+'/api/local-reports',data=changed)
                    check('same key changed data rejected '+lang,conflict.status==409)
                    denied=json.loads(json.dumps(request));denied['csrf']='incorrect'
                    check('wrong csrf rejected '+lang,context.request.post(base+'/api/local-reports',data=denied).status==403)
                    other=context.request.get(base+'/api/local-reports?report_kind=service&project_id='+str(ids['projects'][1])+'&report_id='+str(record['report_id']))
                    check('other project report hidden '+lang,other.status==404)
            form=page.locator('#dataset-comparison-form')
            form.locator('[name=compare_baseline]').fill(str(reports[0]));form.locator('[name=group_by]').select_option('__metrics')
            for index,expected,reason in [(1,'COMPARABLE',None),(2,'INCOMPARABLE','SAMPLE_SCOPE_MISMATCH'),(3,'INCOMPARABLE','MISSING_SOURCE_CONTEXT')]:
                form.locator('[name=compare_current]').fill(str(reports[index]))
                with page.expect_response(lambda r:r.request.method=='GET' and '/api/local-reports?' in r.url and 'compare_baseline=' in r.url) as reply:form.locator('button[type=submit]').click()
                response=reply.value;check('comparison HTTP200 '+lang+'/'+str(index),response.status==200)
                record=response.json();check('comparison status '+lang+'/'+str(index),record['comparison']['status']==expected)
                page.locator('#dataset-comparison-result:not([aria-busy])').wait_for()
                check('comparison result focused '+lang+'/'+str(index),page.locator('#dataset-comparison-result').evaluate('(e)=>e===document.activeElement'))
                interpretation={'en':'does not establish a cause','ru':'не устанавливает причину','ua':'не встановлює причину'}[lang]
                check('visible interpretation limit '+lang+'/'+str(index),interpretation in page.locator('#dataset-comparison-result').inner_text())
                if reason:
                    check('no false changes '+lang+'/'+str(index),record['display']['changes']==[])
                    check('precise source reason '+lang+'/'+str(index),all(r['reason']==reason for r in record['comparison']['groups']))
                    text=page.locator('#dataset-comparison-result').inner_text();check('localized visible reason '+lang+'/'+str(index),reason not in text)
            stored=context.request.get(base+'/api/local-reports?report_kind=service&project_id='+str(project)+'&report_id='+str(reports[0]))
            check('baseline scope preserved '+lang,stored.status==200 and stored.json()['result']['metric_provenance']['alerts']['sample_scope']['source_context']['filters']=={'device':'mobile'})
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
        'scope': 'Actual source builder→HTTP save/replay/conflict/CSRF/project ACL→comparison UI EN/RU/UA;own synthetic fixtures;not Apache/production/manual/provider acceptance'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
