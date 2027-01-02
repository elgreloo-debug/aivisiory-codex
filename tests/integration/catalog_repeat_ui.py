"""Повтор анализа из формы клиента без платных операций на одноразовой базе."""
import json
import os
from pathlib import Path
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable environment required')
engine = os.environ['UI_ENGINE']
assert engine in ('chromium', 'firefox', 'webkit')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
inputs = json.loads(Path('tests/fixtures/service_inputs_v276.json').read_text())['inputs']
services = [item['id'] for item in json.loads(Path('config/services.json').read_text())]
assert len(services) == len(set(services)) == 35


def run(page, project, service, record, lang, data):
    target = f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}&focus_service={service}'
    assert page.goto(target).status == 200
    expect(page.locator('#service-select')).to_have_value(service)
    url_id = int(page.input_value('#selected-url-id'))
    assert url_id > 0
    field = page.locator('#service-data')
    for _ in range(5):
        if field.is_visible():
            break
        summary = field.locator('xpath=ancestor::details[not(@open)]/summary').first
        summary.click()
    branch = page.locator('#service-input-branch')
    if branch.count():
        branches = json.loads(page.text_content('#workspace-config'))['service_form_schemas'][service]['branches']
        index = max(range(len(branches)), key=lambda i: len(set(branches[i]['properties']).intersection(data)))
        if branch.input_value() != str(index):
            branch.select_option(str(index))
    field.fill(json.dumps(data, ensure_ascii=False))
    posts = []
    def observe(request):
        if request.method == 'POST' and request.url.endswith('/api/local-reports'):
            posts.append(request.post_data_json)
    page.on('request', observe)
    try:
        for index, button in enumerate(('#service-run', '#service-repeat')):
            with page.expect_response(lambda r: r.request.method == 'POST' and r.url.endswith('/api/local-reports')) as event:
                page.locator(button).click()
            response = event.value
            assert response.status == 201, (service, response.status, response.text()[:100])
            row = response.json()
            assert len(posts) == index + 1
            assert int(posts[index]['project_id']) == project and int(posts[index]['url_id']) == url_id
            assert posts[index]['service'] == service
            assert row['billing_status'] == 'NOT_BILLABLE' and row['charged_cents'] == 0
            assert row['replayed'] is False and row['saved']['result']['status'] == 'PARTIAL'
            rid = str(row['report_id'])
            title = page.locator('#service-content h3').first
            expect(title).to_contain_text('#' + rid)
            expect(title).to_contain_text(record[lang])
            expect(page.locator('#service-repeat')).to_be_enabled()
            for key in ('permalink', 'pdf', 'csv'):
                href = page.locator('#service-' + key).evaluate('a=>a.href')
                params = parse_qs(urlsplit(href).query)
                assert params['project_id'] == [str(project)]
                assert params['service_report_id' if key == 'permalink' else 'report_id'] == [rid]
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
            # POST may return a compact grid. Compare full stored snapshots on both sides of the repeat.
            if index == 0:
                first = row
                link = f"{base}/aivisiory/api/local-reports?project_id={project}&report_kind=service&report_id={rid}"
                archive = page.request.get(link)
                assert archive.status == 200
                snapshot = archive.json()['result']
                archive.dispose()
                assert snapshot['service'] == service
                assert snapshot['metrics'] == row['saved']['result']['metrics']
            else:
                assert posts[0]['request_key'] != posts[1]['request_key']
                assert first['report_id'] != row['report_id']
                old = page.request.get(link)
                assert old.status == 200 and old.json()['result'] == snapshot
                old.dispose()
    finally:
        page.remove_listener('request', observe)


with sync_playwright() as pw:
    browser = getattr(pw, engine).launch(**({'executable_path': os.environ['CHROME_BIN']} if engine == 'chromium' else {}))
    for lang in ('ru', 'ua', 'en'):
        for width, height in ((360, 800), (1366, 768)):
            for start in range(0, 35, 10):
                with subprocess.Popen([os.environ['PHP_BIN'], '-d', 'session.save_path=' + os.environ['REPEAT_SESSION_DIR'], 'tests/integration/catalog_saved.php'],
                                      stdout=subprocess.PIPE, stdin=subprocess.PIPE, text=True) as fixture:
                    try:
                        (sid, _), project, records = json.loads(fixture.stdout.readline())
                        page = browser.new_page(viewport=dict(width=width, height=height))
                        page.set_default_timeout(12000)
                        page.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
                        page.context.route('**/*', lambda route: route.continue_() if route.request.url.startswith(base+'/') else route.abort())
                        errors = []
                        page.on('pageerror', lambda err: errors.append(str(err)))
                        for service in services[start:start+10]:
                            data = inputs[service].copy()
                            if service in ('reports', 'seo_copilot', 'fix_verification'):
                                data['report_id'] = records['page_seo']['id']
                            try:
                                run(page, project, service, records[service], lang, data)
                                assert not errors, errors
                            except Exception:
                                print('FAIL', engine, lang, width, service, page.locator('#service-message').all_inner_texts(), page.locator('#service-form :invalid').evaluate_all('els=>els.map(el=>el.id)'),page.locator('#service-input-branch option:checked').all_inner_texts(), flush=True)
                                raise
                            print('PASS', engine, lang, width, service, '201 201 200', flush=True)
                        page.context.close()
                    finally:
                        fixture.stdin.close()
                        assert fixture.wait(timeout=15) == 0
    browser.close()
