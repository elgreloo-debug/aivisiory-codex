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
OUT = output_directory(ROOT, os.getenv('AIVISIORY_REPORT_LIST_OUT', 'verification/seo-report-list-2026-11-15/http'))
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
unavailable_pid=None
unavailable_log="/tmp/report-list-unavailable-"+tag+".log"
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
    import urllib.error,html
    def dbcode(code):return command(EXEC+['php','-r',"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();"+code])
    def request(lang,project_value=project,method='GET'):
        req=urllib.request.Request(base+'/seo-reports?project_id='+str(project_value)+'&lang='+lang,headers={'Cookie':'PHPSESSID='+ids['session']},method=method)
        try:
            response=opener.open(req,timeout=10);return response.status,response.read().decode()
        except urllib.error.HTTPError as e:return e.code,e.read().decode()
    labels={'en':('Recent SEO reports','No saved SEO reports yet.','Check the selected project.','You do not have access to this project.'),'ru':('Последние SEO-отчёты','Сохранённых SEO-отчётов пока нет.','Проверьте выбранный проект.','Нет доступа к этому проекту.'),'uk':('Останні SEO-звіти','Збережених SEO-звітів поки немає.','Перевірте вибраний проєкт.','Немає доступу до цього проєкту.')}
    for lang in ['en','ru','uk','ua']:
        key='uk' if lang=='ua' else lang;status,text=request(lang)
        check('title '+lang,status==200 and labels[key][0] in text)
        check('empty '+lang,labels[key][1] in text)
        check('html language '+lang,'<html lang="'+key+'">' in text)
        check('dashboard locale '+lang,'/aivisiory/dashboard?lang='+key in html.unescape(text))
        status,text=request(lang,0);check('invalid localized '+lang,status==422 and text==labels[key][2])
    seed="$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([%d,%d,'https://example.com/report-list',hash('sha256','https://example.com/report-list',true)]);$url=(int)$db->lastInsertId();$db->prepare(\"INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,http_status,issues,passed,report_json) VALUES(?,?,?,?,200,1,2,'{}')\")->execute([%d,%d,$url,%d]);" % (t,project,t,project,u)
    seed+="$db->prepare(\"INSERT INTO local_page_reports(tenant_id,project_id,url_id,user_id,request_key,input_sha256,analyzer_version,issues,report_json) VALUES(?,?,?,?,?,?,'SYNTHETIC_NAVIGATION_FIXTURE',0,'{}')\")->execute([%d,%d,$url,%d,bin2hex(random_bytes(16)),hash('sha256','synthetic',true)]);echo (int)$db->lastInsertId();" % (t,project,u)
    report_id=int(dbcode(seed))
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self,*args,**kwargs):return None
    report_opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect())
    def report_request(lang,rid=report_id):
        req=urllib.request.Request(base+'/dashboard/pages/'+str(rid)+'?lang='+lang,headers={'Cookie':'PHPSESSID='+ids['session']})
        try:
            response=report_opener.open(req,timeout=10);return response.status,response.read().decode(),response.headers.get('Location','')
        except urllib.error.HTTPError as e:return e.code,e.read().decode(),e.headers.get('Location','')
    missing={'en':'Report not found or unavailable.','ru':'Отчёт не найден или недоступен.','uk':'Звіт не знайдено або він недоступний.'}
    for lang in ['en','ru','uk','ua']:
        key='uk' if lang=='ua' else lang
        status,text,location=report_request(lang);check('permalink redirect locale '+lang,status==303 and 'report_id='+str(report_id) in location and 'lang='+key in location)
        status,text,location=report_request(lang,report_id+1000000);check('missing permalink localized '+lang,status==404 and text==missing[key])

    for lang in ['en','ru','uk','ua']:
        key='uk' if lang=='ua' else lang;status,text=request(lang)
        check('saved report '+lang,status==200 and 'https://example.com/report-list' in text and labels[key][1] not in text)
        check('action link locale '+lang,'&lang='+key in html.unescape(text))
    # Dedicated failing server; the live scheduler/MySQL and normal fixture connection remain unchanged.
    unavailable_port=command(EXEC+['php','-r','$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);'])
    unavailable_pid=command(EXEC+['env','AIVISIORY_DSN=mysql:host=127.0.0.1;port=1;dbname=aivisiory_integration_test;charset=utf8mb4','sh','-c','php -S 0.0.0.0:'+unavailable_port+' -t public scripts/dev_router.php >'+unavailable_log+' 2>&1 & echo $!'])
    import socket
    for _ in range(40):
        try:
            with socket.create_connection((address,int(unavailable_port)),timeout=.2):break
        except OSError:time.sleep(.1)
    else:raise RuntimeError('UNAVAILABLE_TEST_SERVER_NOT_STARTED')
    unavailable={'en':'Reports are temporarily unavailable. Try again later.','ru':'Отчёты временно недоступны. Повторите попытку позже.','uk':'Звіти тимчасово недоступні. Спробуйте пізніше.'}
    for lang in ['en','ru','uk','ua']:
        req=urllib.request.Request('http://'+address+':'+unavailable_port+'/aivisiory/seo-reports?project_id='+str(project)+'&lang='+lang,headers={'Cookie':'PHPSESSID='+ids['session']})
        try:opener.open(req,timeout=10);raise AssertionError('DB outage accepted')
        except urllib.error.HTTPError as e:check('unavailable localized '+lang,e.code==503 and e.read().decode()==unavailable['uk' if lang=='ua' else lang])
        report_unavailable={'en':'Report is temporarily unavailable. Try again later.','ru':'Отчёт временно недоступен. Повторите попытку позже.','uk':'Звіт тимчасово недоступний. Спробуйте пізніше.'}
        req=urllib.request.Request('http://'+address+':'+unavailable_port+'/aivisiory/dashboard/pages/'+str(report_id)+'?lang='+lang,headers={'Cookie':'PHPSESSID='+ids['session']})
        try:opener.open(req,timeout=10);raise AssertionError('permalink DB outage accepted')
        except urllib.error.HTTPError as e:check('permalink unavailable localized '+lang,e.code==503 and e.read().decode()==report_unavailable['uk' if lang=='ua' else lang])
    dbcode("$db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([%d,%d]);" % (project,u))
    for lang in ['en','ru','uk','ua']:
        key='uk' if lang=='ua' else lang;status,text=request(lang);check('denied localized '+lang,status==403 and text==labels[key][3])
    for lang in ['en','ru','uk','ua']:
        status,text,location=report_request(lang);check('revoked permalink hidden '+lang,status==404 and text==missing['uk' if lang=='ua' else lang])
    dbcode("$db->prepare('UPDATE tenant_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND user_id=?')->execute([%d,%d]);" % (t,u))
    expired={'en':'Your session expired. Sign in again.','ru':'Сеанс завершён. Войдите снова.','uk':'Сеанс завершено. Увійдіть знову.'}
    for lang in ['en','ru','uk','ua']:
        status,text=request(lang);check('session localized '+lang,status==401 and text==expired['uk' if lang=='ua' else lang])
    for lang in ['en','ru','uk','ua']:
        status,text,location=report_request(lang);check('permalink session localized '+lang,status==401 and text==expired['uk' if lang=='ua' else lang])
    status,text=request('en',method='POST');check('unsupported method',status==405)
    completed=True
finally:
    # sync_playwright already closes its browser on exception; do not abort
    # fixture cleanup by calling into its now-closed event loop.
    browser = None
    if ids:
        try:
            command(EXEC + ['php', '-r', "require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([" + str(int(ids['tenant'])) + ']);'])
            command(EXEC+['php','-r',"require 'src/Db.php';$db=AIVisiory\\Infrastructure\\Db::connect();$db->prepare('DELETE FROM seo_page_checks WHERE tenant_id=?')->execute(["+str(int(ids['tenant']))+"]);$db->prepare('DELETE FROM seo_jobs WHERE tenant_id=?')->execute(["+str(int(ids['tenant']))+"]);$db->prepare('DELETE FROM local_page_reports WHERE tenant_id=?')->execute(["+str(int(ids['tenant']))+"]);$db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute(["+str(int(ids['tenant']))+"]); "])
            fixture('cleanup')
        except Exception as e:
            cleanup_errors.append(type(e).__name__)
    if unavailable_pid and unavailable_pid.isdigit():
        try:
            command(['exec',C,'kill',unavailable_pid]);command(['exec',C,'rm','-f',unavailable_log])
        except Exception as e:cleanup_errors.append(type(e).__name__)
    if pid and pid.isdigit():
        try:
            command(['exec', C, 'kill', pid])
            command(['exec', C, 'rm', '-f', log])
        except Exception as e:
            cleanup_errors.append(type(e).__name__)
    (OUT / 'browser.json').write_text(json.dumps({'completed': completed, 'checks': checks, 'details': details, 'cleanup_errors': cleanup_errors,
        'scope': 'Actual report-list HTTP EN/RU/UK/UA,empty/saved/invalid/revoked states and locale links;synthetic own fixtures'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
