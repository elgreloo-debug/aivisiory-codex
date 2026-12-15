import json
import os
from pathlib import Path
import subprocess
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

directory = Path(os.environ['AIV_DASH_DIR'])
command = ['docker', 'exec', '-i']
for key in ('AIVISIORY_DSN', 'AIVISIORY_DB_USER', 'AIVISIORY_DB_PASSWORD', 'AIVISIORY_DISPOSABLE_DB'):
    command.extend(['-e', key])
fixture = subprocess.Popen(command + ['aivisiory-dec15-dashboard-local-php', 'php', str(directory / 'fixture.php')],
                           stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
try:
    env = json.loads(fixture.stdout.readline())
    base, project = env['base'], env['project']
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-background-networking','--no-proxy-server'])
        context = browser.new_context(viewport={'width':390,'height':844})
        context.add_cookies([dict(name='PHPSESSID', value=env['sid'], url=base)])
        context.route('**/*', lambda route: route.continue_() if urlsplit(route.request.url).netloc == urlsplit(base).netloc else route.abort())
        page = context.new_page()
        for locale, language, admin, google in (
            ('en','en','Account operations','Google Search Console and Analytics'),
            ('ru','ru','Управление аккаунтом','Google Search Console и Analytics'),
            ('ua','uk','Керування акаунтом','Google Search Console та Analytics'),
        ):
            response = page.goto(f'{base}/aivisiory/dashboard?project_id={project}&lang={locale}')
            assert response.status == 200
            expect(page.locator('html')).to_have_attribute('lang',language)
            expect(page.locator('#active-project')).to_have_value(str(project))
            expect(page.locator('a[href*="/account/admin"]')).to_have_attribute('href',f'/aivisiory/account/admin?lang={language}')
            link = page.locator(f'a[href="/aivisiory/google-resources?project_id={project}&lang={language}"]').first
            href = link.get_attribute('href')
            assert href and page.goto(base+href).status == 200
            expect(page.locator('html')).to_have_attribute('lang',language)
            expect(page.locator('h1')).to_have_text(google)
            expect(page.locator(f'.av-breadcrumbs a[href="/aivisiory/{locale}/"]')).to_be_visible()
            assert page.goto(f'{base}/aivisiory/account/admin?lang={locale}').status == 200
            expect(page.locator('html')).to_have_attribute('lang',language)
            expect(page.locator('h1')).to_have_text(admin)
            expect(page.locator(f'header nav a[href="/aivisiory/dashboard?lang={language}"]')).to_be_visible()
            demo_href = page.locator('a[href*="/demo-prices-admin"]').get_attribute('href')
            assert demo_href and page.goto(base+demo_href).status == 200
            expect(page.locator('html')).to_have_attribute('lang',language)
            expect(page.locator(f'a[href="/aivisiory/account/admin?lang={language}"]')).to_be_visible()
            expect(page.locator('input[name="cost_microusd"]')).to_have_count(5)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
            print(json.dumps({'locale':locale,'dashboard':'PASS','google_settings':'PASS','account_operations':'PASS','demo_prices':'PASS','mobile':'PASS'}),flush=True)
        anonymous = browser.new_context()
        response = anonymous.request.get(base+'/aivisiory/account/admin?lang=ua',max_redirects=0)
        assert response.status == 303
        set_member = r'''
        require 'src/Db.php';
        $db=AIVisiory\Infrastructure\Db::connect();
        $db->prepare("UPDATE tenant_memberships SET role='member' WHERE tenant_id=? AND user_id=?")->execute([(int)$argv[1],(int)$argv[2]]);
        '''
        subprocess.run(command+['aivisiory-dec15-dashboard-local-php','php','-r',set_member,str(env['tenant']),str(env['user'])],check=True)
        for route in ('/account/admin','/demo-prices-admin'):
            response=context.request.get(base+'/aivisiory'+route+'?lang=ua',max_redirects=0)
            assert response.status == 403 and response.text() == 'Доступ заборонено.'
        denied=context.request.post(base+'/aivisiory/demo-prices-admin?lang=ua',form={'service_id':'page_seo','cost_microusd':'1'},max_redirects=0)
        assert denied.status == 403
        print(json.dumps({'anonymous_operations':'PASS','member_operations_and_demo_denied':'PASS'}),flush=True)
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20) == 0
