"""Existing host Playwright/Chromium against an ephemeral PHP server in the test container."""
from pathlib import Path
import json, os, secrets, subprocess, time, urllib.request
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / os.getenv('AIVISIORY_SIGNED_PLAYWRIGHT_OUT', 'verification/attribution-signed-2026-11-09/playwright')
if not OUT.resolve().is_relative_to((ROOT/'verification').resolve()) or OUT.resolve()==(ROOT/'verification').resolve():
    raise SystemExit('INVALID_OUTPUT_PATH')
for parent in [OUT, *OUT.parents]:
    if parent == ROOT:
        break
    if parent.is_symlink() or (parent/'receipt.json').exists():
        raise SystemExit('REFUSE_SEALED_OR_SYMLINK_OUTPUT')
CONTAINER = 'aivisiory-audit-20261103-scheduler-1'
if OUT.exists():
    raise SystemExit('NEW_PROOF_REQUIRED')
OUT.mkdir(parents=True)
ENV = os.environ.copy()
for key in ['DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH']:
    ENV.pop(key, None)
ENV['AIVISIORY_SIGNED_BROWSER_PASSWORD'] = secrets.token_hex(24)
ENV['NO_PROXY'] = ENV.get('NO_PROXY', '') + ',127.0.0.1,localhost'
DOCKER = ['docker', '--host=unix:///var/run/docker.sock']
checks, ids, server_pid, browser = [], None, None, None
completed = False

def command(args, source=None):
    run = subprocess.run(DOCKER + args, input=source, text=True, capture_output=True,
                         env=ENV, timeout=40)
    if run.returncode:
        raise RuntimeError('LOCAL_DOCKER_COMMAND_FAILED: ' + run.stderr[-700:])
    return run.stdout.strip()

def php(code):
    prefix = r'''<?php
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
require 'src/Db.php';$db=AIVisiory\Infrastructure\Db::connect();
'''
    raw = command(['exec', '-i', '-e', 'AIVISIORY_DISPOSABLE_DB=YES', '-e',
                   'AIVISIORY_SIGNED_BROWSER_PASSWORD', CONTAINER, 'php'], prefix + code)
    return json.loads(raw or 'null')

def check(name, value):
    checks.append({'name': name, 'status': 'PASS' if value else 'FAIL'})
    if not value:
        raise AssertionError(name)

try:
    networks = json.loads(command(['inspect', '--format', '{{json .NetworkSettings.Networks}}', CONTAINER]))
    addresses = [value['IPAddress'] for value in networks.values() if value.get('IPAddress')]
    if len(addresses) != 1:
        raise RuntimeError('ONE_LOCAL_CONTAINER_ADDRESS_REQUIRED')
    address = addresses[0]
    ENV['NO_PROXY'] += ',' + address
    ENV['no_proxy'] = ENV['NO_PROXY']
    port = command(['exec', CONTAINER, 'php', '-r',
                    '$s=stream_socket_server("tcp://0.0.0.0:0");echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);'])
    if not port.isdigit():
        raise RuntimeError('INVALID_LOCAL_SERVER_PORT')
    log = '/tmp/aivisiory-signed-browser-' + secrets.token_hex(8) + '.log'
    server_pid = command(['exec', CONTAINER, 'sh', '-c',
                          'php -S 0.0.0.0:' + port + ' -t public scripts/dev_router.php >' + log + ' 2>&1 & echo $!'])
    if not server_pid.isdigit() or int(server_pid) < 2:
        raise RuntimeError('INVALID_OWN_SERVER_PID')
    base = 'http://' + address + ':' + port + '/aivisiory'
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    for attempt in range(40):
        try:
            opener.open(base + '/login?lang=en', timeout=1).close()
            break
        except OSError:
            time.sleep(.1)
    else:
        raise RuntimeError('LOCAL_PHP_SERVER_UNAVAILABLE')
    ids = php('''
$tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Signed browser '.$tag]);$t=(int)$db->lastInsertId();
$email=$tag.'@example.invalid';$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)')->execute([$email,password_hash(getenv('AIVISIORY_SIGNED_BROWSER_PASSWORD'),PASSWORD_DEFAULT)]);$u=(int)$db->lastInsertId();
$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();
$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,'https://example.org/item',hash('sha256','https://example.org/item',true)]);
echo json_encode(['tenant'=>$t,'user'=>$u,'project'=>$p,'email'=>$email]);
''')
    fixture = json.loads((ROOT / 'tests/fixtures/attribution_mentions_20261104/cases.json').read_text())['cases']
    with sync_playwright() as playwright:
        launch = {'executable_path': '/usr/bin/chromium', 'args': ['--no-sandbox', '--disable-dev-shm-usage']}
        if ENV.get('HTTP_PROXY'):
            launch['proxy'] = {'server': ENV['HTTP_PROXY'], 'bypass': 'localhost,127.0.0.1,' + address}
        browser = playwright.chromium.launch(**launch)
        page = browser.new_page(viewport={'width': 1280, 'height': 900})
        page.goto(base + '/login?lang=en')
        if page.locator('[name=email]').count() == 0:
            (OUT/'login-diagnostic.json').write_text(json.dumps({'title': page.title(), 'url': page.url, 'visible_text': page.locator('body').inner_text()[:1500]}))
            raise RuntimeError('LOGIN_FORM_UNAVAILABLE_SEE_DIAGNOSTIC')
        page.locator('[name=email]').fill(ids['email'])
        page.locator('[name=password]').fill(ENV['AIVISIORY_SIGNED_BROWSER_PASSWORD'])
        page.locator('form:has(input[name=password]) button[type=submit]').click()
        page.wait_for_url('**/dashboard**')
        for lang in ['en', 'ru', 'uk']:
            for model, allocation in [('first_touch', {'a': -101}), ('last_touch', {'c': -101}),
                                       ('linear', {'a': -34, 'b': -34, 'c': -33})]:
                data = json.loads(json.dumps(fixture[model]['input']))
                data['orders'][0]['revenue_cents'] = -101
                page.goto(base + '/analysis-workspace?project_id=' + str(ids['project']) + '&lang=' + lang)
                page.evaluate('''() => {for(const d of document.querySelectorAll('details'))d.open=true;
const select=document.getElementById('service-select');select.value='revenue_attribution';select.dispatchEvent(new Event('change'));}''')
                page.locator('#service-data-file').set_input_files({'name': model + '.json',
                    'mimeType': 'application/json', 'buffer': json.dumps(data).encode()})
                page.wait_for_function("JSON.parse(document.getElementById('service-data').value).orders?.[0]?.revenue_cents===-101")
                with page.expect_response(lambda response: 'local-reports' in response.url and response.request.method == 'POST') as pending:
                    page.locator('#service-run').click()
                response = pending.value
                check(model + ' saved ' + lang, response.status in [200, 201])
                body = response.json(); report = body['saved']['result']; rid = body['report_id']
                check(model + ' total ' + lang, report['metrics']['revenue_cents'] == -101)
                page.wait_for_function("id=>document.querySelector('#service-content h3')?.textContent.includes(String(id))", arg=rid)
                cells = page.locator('.allocation-evidence tbody tr').all_text_contents()
                check(model + ' dynamic rows ' + lang, len(cells) == len(allocation))
                for text, (channel, amount) in zip(cells, allocation.items()):
                    check(model + ' allocation ' + channel + ' ' + lang,
                          'https://example.org/' + channel in text and str(amount) in text and 'USD' in text)
                check(model + ' table headers ' + lang,
                      page.locator('.allocation-evidence th:not([scope=col])').count() == 0)
                page.goto(base + '/analysis-workspace?project_id=' + str(ids['project']) + '&service_report_id=' + str(rid) + '&lang=' + lang)
                check(model + ' persisted rows ' + lang,
                      page.locator('.allocation-evidence tbody tr').count() == len(allocation))
                for width in [390, 1280]:
                    page.set_viewport_size({'width': width, 'height': 900})
                    check(model + ' width ' + str(width) + ' ' + lang,
                          page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'))
                if model == 'linear':
                    page.locator('.allocation-evidence').screenshot(path=str(OUT / ('linear-' + lang + '.png')))
        browser.close(); browser = None
    completed = True
finally:
    if browser:
        try:
            browser.close()
        except Exception:
            pass
    if ids:
        tenant, user, project = ids['tenant'], ids['user'], ids['project']
        php(f"""foreach(['service_alerts','service_monitor_rules','service_runs','project_urls','project_memberships'] as $table)$db->exec('DELETE FROM '.$table.' WHERE project_id={project}');$db->exec('DELETE FROM projects WHERE id={project}');$db->exec('DELETE FROM tenant_memberships WHERE tenant_id={tenant}');$db->exec('DELETE FROM users WHERE id={user}');$db->exec('DELETE FROM tenants WHERE id={tenant}');echo 'null';""")
    if server_pid and server_pid.isdigit():
        command(['exec', CONTAINER, 'kill', server_pid])
        command(['exec', CONTAINER, 'rm', '-f', log])
    (OUT / 'browser.json').write_text(json.dumps({'completed': completed, 'checks': checks,
        'scope': 'Local Chromium JSON upload→Store→dynamic/SSR signed allocation tables, EN/RU/UK,390/1280 widths. No real provider orfull accessibility acceptance.'}, ensure_ascii=False, indent=2) + '\n')
print('PASS', len(checks), 'signed-attribution Chromium checks')
