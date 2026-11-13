"""Maximum saved decline: actual local HTTP/Chromium and PDF text EN/RU/UA."""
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
OUT = output_directory(ROOT, os.getenv('AIVISIORY_DECLINE_MAX_OUT', 'verification/decline-max-presentation-2026-11-13'))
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
    seed = '''require 'src/Db.php';require 'src/ServiceWorkbench/Store.php';
$db=AIVisiory\\Infrastructure\\Db::connect();$h=[];$d=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));$v=100.0;
for($i=0;$i<365;$i++){$h[]=['date'=>$d->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$v];$v*=0.5;}
$ids=[];foreach(['en','ru','uk','ua'] as $lang)$ids[$lang]=AIVisiory\\ServiceWorkbench\\Store::save($db,''' + f'{t},{u},{project}' + ''','decline_detection',['history'=>$h],bin2hex(random_bytes(16)),$lang)['report_id'];echo json_encode($ids);'''
    reports = json.loads(command(EXEC + ['php', '-r', seed]))
    expected_dates = [(date(2024, 1, 1) + timedelta(days=i)).isoformat() for i in range(1, 365)]
    with sync_playwright() as p:
        options = {'executable_path': '/usr/bin/chromium', 'headless': True, 'args': ['--no-sandbox', '--disable-dev-shm-usage', '--disable-background-networking']}
        if ENV.get('HTTP_PROXY'):
            options['proxy'] = {'server': ENV['HTTP_PROXY'], 'bypass': 'localhost,127.0.0.1,' + address}
        browser = p.chromium.launch(**options)
        context = browser.new_context(viewport={'width': 1280, 'height': 900})
        context.add_cookies([{'name': 'PHPSESSID', 'value': ids['session'], 'url': base, 'httpOnly': True, 'sameSite': 'Lax'}])
        page = context.new_page()
        page.on('pageerror', lambda e: page_errors.append(str(e)))
        page.set_default_timeout(20000)
        for lang, report_id in reports.items():
            api = base + '/api/local-reports?report_kind=service&project_id=' + str(project) + '&report_id=' + str(report_id) + '&lang=' + lang
            response = context.request.get(api)
            check('saved JSON HTTP200 ' + lang, response.status == 200)
            report = response.json()['result']
            before = json.dumps(report, sort_keys=True)
            check('all API observations ' + lang, report['metrics']['points_checked'] == 365 and report['metrics']['alerts'] == 364)
            check('all API recommendation identities ' + lang, len(report['recommendations']) == 364 and len({r['recommendation_id'] for r in report['recommendations']}) == 364)
            check('all API alert dates ' + lang, [r['date'] for r in report['detail']['alerts']] == expected_dates)
            if specific:
                check('all advice problems specific ' + lang, len({r['problem'] for r in report['recommendations']}) == 364)
                check('all advice has endpoint evidence ' + lang, all(r['evidence']['observations']['previous_date'] < r['evidence']['observations']['date'] and r['evidence']['observations']['comparison_days'] == 1 for r in report['recommendations']))
            response = page.goto(base + '/analysis-workspace?project_id=' + str(project) + '&service_report_id=' + str(report_id) + '&lang=' + lang)
            check('saved UI HTTP200 ' + lang, response.status == 200)
            check('all UI recommendations ' + lang, page.locator('details.recommendation').count() == 364)
            if specific:
                cards = page.locator('details.recommendation').all_text_contents()
                check('each UI advice has its own endpoints ' + lang, all(r['evidence']['observations']['date'] in text and r['evidence']['observations']['previous_date'] in text for r, text in zip(report['recommendations'], cards)))
            evidence = page.locator('.service-evidence .evidence-item')
            check('all UI findings ' + lang, evidence.count() == 364)
            texts = evidence.all_text_contents()
            check('each UI finding retains its date ' + lang, all(d in text for d, text in zip(expected_dates, texts)))
            expected_cost = {'en': 'Cost is unknown; this does not mean zero cost.', 'ru': 'Стоимость неизвестна; это не означает нулевую стоимость.', 'uk': 'Вартість невідома; це не означає нульову вартість.', 'ua': 'Вартість невідома; це не означає нульову вартість.'}[lang]
            if readable:
                contract = page.locator('details.recommendation .recommendation-contract').first.text_content()
                check('localized contract cost ' + lang, expected_cost in contract)
                check('known contract avoids technical JSON ' + lang, all(code not in contract for code in ['{', 'UNKNOWN_NOT_ZERO', 'NOT_ASSESSED', 'USER_SUPPLIED_DATA', 'CAPTURE_OBSERVATION_ONLY']))
            for index in [0, 363]:
                summary = page.locator('details.recommendation > summary').nth(index)
                summary.focus()
                page.keyboard.press('Enter')
                check('keyboard opens recommendation ' + lang + ' ' + str(index), summary.evaluate('(e)=>e.parentElement.open'))
            for width in [1280, 390]:
                page.set_viewport_size({'width': width, 'height': 900})
                check('no horizontal page overflow ' + lang + ' ' + str(width), page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
            if lang in ['en', 'ru']:
                page.locator('details.recommendation').last.scroll_into_view_if_needed()
                page.screenshot(path=str(OUT / ('ui-last-' + lang + '.png')))
            response = context.request.get(api + '&format=pdf', timeout=60000)
            check('PDF HTTP200 ' + lang, response.status == 200 and 'application/pdf' in response.headers.get('content-type', ''))
            pdf = response.body()
            (OUT / ('decline-max-' + lang + '.pdf')).write_bytes(pdf)
            reader = PdfReader(BytesIO(pdf))
            text = '\n'.join(x.extract_text() or '' for x in reader.pages)
            (OUT / ('decline-max-' + lang + '.txt')).write_text(text)
            check('PDF nonempty pages ' + lang, len(reader.pages) > 1 and all((x.extract_text() or '').strip() for x in reader.pages))
            check('all 364 PDF dates retained ' + lang, all(d in text for d in expected_dates))
            check('PDF method retained ' + lang, 'decline-evidence-advice-20261113' in text)
            check('PDF numeric decline retained ' + lang, '-50' in text)
            if readable:
                normalized = ' '.join(text.split())
                check('localized PDF cost ' + lang, expected_cost in normalized)
                check('PDF removes known contract JSON codes ' + lang, all(code not in text for code in ['UNKNOWN_NOT_ZERO', 'NOT_ASSESSED', 'CAPTURE_OBSERVATION_ONLY', 'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED']))
                after = context.request.get(api).json()['result']
                check('HTML/PDF leave saved report unchanged ' + lang, json.dumps(after, sort_keys=True) == before)
            details[lang] = {'pages': len(reader.pages), 'pdf_bytes': len(pdf), 'text_characters': len(text)}
        check('no browser exceptions', not page_errors)
        context.close()
        browser.close()
        browser = None
    completed = True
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
        'scope': 'Actual saved maximum report/local HTTP/Chromium/PDF text; synthetic data; not full manual accessibility or PDF-UA'}, ensure_ascii=False, indent=2) + '\n')
    if cleanup_errors:
        raise RuntimeError('OWN_FIXTURE_CLEANUP_FAILED')
print(json.dumps({'status': 'PASS', 'checks': len(checks), 'details': details}))
