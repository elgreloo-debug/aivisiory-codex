import json
import os
from pathlib import Path
import subprocess
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

directory = Path(os.environ['AIV_IMPORT08_DIR'])
command = ['docker', 'exec', '-i']
for key in ('AIVISIORY_DSN', 'AIVISIORY_DB_USER', 'AIVISIORY_DB_PASSWORD', 'AIVISIORY_DISPOSABLE_DB'):
    command.extend(['-e', key])
fixture = subprocess.Popen(command + ['aivisiory-dec15-import08-php', 'php', str(directory / 'fixture.php')], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
try:
    env = json.loads(fixture.stdout.readline())
    base = env['base']
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox', '--disable-background-networking', '--no-proxy-server'])
        for locale, guidance in [('en','Reconcile the aggregate'),('ru','Сверьте агрегат'),('ua','Звірте агрегат')]:
            context = browser.new_context(viewport={'width':390,'height':844})
            context.add_cookies([dict(name='PHPSESSID', value=env['sid'], url=base)])
            context.route('**/*', lambda route: route.continue_() if urlsplit(route.request.url).netloc == urlsplit(base).netloc else route.abort())
            page = context.new_page()
            response = page.goto(f"{base}/aivisiory/analysis-workspace?project_id={env['project']}&lang={locale}&service_report_id={env['reports'][locale]}")
            assert response.status == 200
            page.locator('#service-workbench > details').evaluate('(e)=>e.open=true')
            expect(page.locator('#service-content .supplemental-evidence').get_by_text(guidance, exact=False)).to_be_visible()
            pdf = page.locator('#service-pdf').get_attribute('href')
            assert pdf and context.request.get(base+pdf).body().startswith(b'%PDF-')
            print(json.dumps({'locale':locale,'cabinet':'PASS','pdf_http':'PASS'}),flush=True)
            context.close()
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20) == 0
