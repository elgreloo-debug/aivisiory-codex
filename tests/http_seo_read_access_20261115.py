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
OUT = output_directory(ROOT, os.getenv('AIVISIORY_SEO_ACCESS_OUT', 'verification/seo-read-access-2026-11-15/http'))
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
    import urllib.error
    def dbcode(code):return command(EXEC+['php','-r',"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();"+code])
    seed="$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([%d,%d,'https://example.com/job-access',hash('sha256','https://example.com/job-access',true)]);$url=(int)$db->lastInsertId();$db->prepare('INSERT INTO seo_jobs(tenant_id,project_id,url_id,user_id) VALUES(?,?,?,?)')->execute([%d,%d,$url,%d]);echo json_encode(['url'=>$url,'job'=>(int)$db->lastInsertId()]);" % (t,project,t,project,u)
    record=json.loads(dbcode(seed));job=record['job']
    def request(route,p=project,method='GET'):
        query='?project_id='+str(p)+('&job_id='+str(job) if route=='page-check-job' else '')
        req=urllib.request.Request(base+'/'+route+query,headers={'Cookie':'PHPSESSID='+ids['session']},method=method)
        try:
            response=opener.open(req,timeout=10);return response.status,json.load(response)
        except urllib.error.HTTPError as e:return e.code,json.load(e)
    status,value=request('page-check-job');check('active status HTTP',status==200 and int(value['job']['id'])==job)
    status,value=request('seo-queue-summary');check('active aggregate HTTP',status==200 and value['summary']['queued']==1)
    status,value=request('page-check-job',int(ids['projects'][1]));check('other project job hidden',status==404)
    dbcode("$db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([%d,%d]);" % (project,u))
    for route in ['page-check-job','seo-queue-summary']:
        status,value=request(route);check('project revoke '+route,status==403 and value['error']=='FORBIDDEN')
    dbcode("$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([%d,%d]);$db->prepare('UPDATE tenant_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND user_id=?')->execute([%d,%d]);" % (project,u,t,u))
    for route in ['page-check-job','seo-queue-summary']:
        status,value=request(route);check('tenant revoke '+route,status==401 and value['error']=='UNAUTHENTICATED')
    dbcode("$db->prepare('UPDATE tenant_memberships SET revoked_at=NULL WHERE tenant_id=? AND user_id=?')->execute([%d,%d]);" % (t,u))
    status,value=request('page-check-job');check('restored membership HTTP',status==200)
    status,value=request('page-check-job',method='POST');check('write method rejected',status==405)
    completed=True
finally:
    # sync_playwright already closes its browser on exception; do not abort
    # fixture cleanup by calling into its now-closed event loop.
    browser = None
    if ids:
        try:
            command(EXEC + ['php', '-r', "require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([" + str(int(ids['tenant'])) + ']);'])
            command(EXEC+['php','-r',"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('DELETE FROM seo_jobs WHERE tenant_id=?')->execute(["+str(int(ids['tenant']))+"]);$db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute(["+str(int(ids['tenant']))+"]); "])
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
        'scope': 'Actual local HTTP SEO status/summary,project and tenant revocation,restore,wrong-project hiding;synthetic own fixtures'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
