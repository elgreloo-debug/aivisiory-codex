import json
import os
from pathlib import Path
import subprocess
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

directory = Path(os.environ['AIV_UI13_DIR'])
command = ['docker', 'exec', '-i']
for key in ('AIVISIORY_DSN', 'AIVISIORY_DB_USER', 'AIVISIORY_DB_PASSWORD', 'AIVISIORY_DISPOSABLE_DB'):
    command.extend(['-e', key])
fixture = subprocess.Popen(command + ['aivisiory-dec15-ui13-php', 'php', str(directory / 'fixture.php')], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
try:
    env = json.loads(fixture.stdout.readline())
    base = env['base']
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox', '--disable-background-networking', '--no-proxy-server'])
        for locale, offline_text in (
            ('en', 'No network connection. Reconnect and try again.'),
            ('ru', 'Нет подключения к сети. Восстановите соединение и повторите попытку.'),
            ('ua', 'Немає підключення до мережі. Відновіть з’єднання та повторіть спробу.'),
        ):
            context = browser.new_context(viewport={'width':390,'height':844})
            context.add_cookies([dict(name='PHPSESSID', value=env['sid'], url=base)])
            context.route('**/*', lambda route: route.continue_() if urlsplit(route.request.url).netloc == urlsplit(base).netloc else route.abort())
            page = context.new_page()
            workspace = f"{base}/aivisiory/analysis-workspace?project_id={env['project']}&lang={locale}"
            assert page.goto(workspace).status == 200
            config = page.locator('#workspace-config').evaluate('(e)=>JSON.parse(e.textContent)')
            expect(page.locator('#service-content')).to_have_text(config['service_text']['empty'])
            expect(page.locator('#service-pdf')).to_be_hidden()
            page.locator('#service-workbench > details').evaluate('(e)=>e.open=true')
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
            page.select_option('#service-select', 'decline_detection')
            page.select_option('#service-input-branch', '1')
            page.fill('#service-content-page_url', 'https://large.example/article')
            page.select_option('#service-content-metric', 'clicks')
            page.fill('#service-content-timezone', 'UTC')
            page.check('#service-content-complete')
            history = '[{"date":"2026-01-01","value":100},{"date":"2026-01-02","value":40}]'
            page.fill('#service-field-history', history)
            submits = []
            page.on('request', lambda request: submits.append(request) if request.method == 'POST' and '/api/local-reports' in request.url else None)
            context.set_offline(True)
            page.click('#service-run')
            message = page.locator('#service-message')
            expect(message).to_have_text(offline_text)
            expect(message).to_have_attribute('role','alert')
            expect(page.locator('#service-field-history')).to_have_value(history)
            expect(page.locator('#service-run')).to_be_enabled()
            assert not submits
            context.set_offline(False)
            state = []
            def capture(route):
                if route.request.method == 'POST':
                    state.append(page.locator('#service-form').get_attribute('aria-busy'))
                route.continue_()
            page.route('**/api/local-reports*', capture)
            with page.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as saved:
                page.click('#service-run')
            assert saved.value.status == 201
            expect(message).to_have_text(config['service_text']['saved'])
            assert state == ['true'] and len(submits) == 1
            expect(page.locator('#service-form')).to_have_attribute('aria-busy','false')
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
            context.clear_cookies()
            page.fill('#service-field-history', history.replace('40','41'))
            with page.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as denied:
                page.click('#service-run')
            assert denied.value.status == 401
            expect(message).to_have_attribute('role','alert')
            expect(page.locator('#service-run')).to_be_enabled()
            print(json.dumps({'locale':locale,'offline':'PASS','retry':'PASS','loading':'PASS','expired_session_response':'PASS','mobile':'PASS'}), flush=True)
            context.close()
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20) == 0
