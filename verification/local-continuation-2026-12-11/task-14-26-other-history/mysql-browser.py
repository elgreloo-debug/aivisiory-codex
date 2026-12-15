import json
import os
from pathlib import Path
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

directory = Path(os.environ['AIV_HISTORY_DIR'])
command = ['docker', 'exec', '-i']
for key in ('AIVISIORY_DSN', 'AIVISIORY_DB_USER', 'AIVISIORY_DB_PASSWORD', 'AIVISIORY_DISPOSABLE_DB'):
    command.extend(['-e', key])
fixture = subprocess.Popen(command + ['aivisiory-dec15-history-db-php', 'php', str(directory / 'fixture.php')], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
try:
    env = json.loads(fixture.stdout.readline())
    base, project = env['base'], env['project']
    prefix = os.environ['HISTORY_KIND']
    ids = [str(i) for i in env['reports'][prefix]]
    kind = 'network' if prefix == 'network' else 'page_set'
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path='/usr/bin/chromium', args=['--no-sandbox', '--disable-background-networking', '--no-proxy-server'])
        for locale, unavailable, expired in [
            ('en','Could not load report history. Try again.','Your session has expired. Sign in again.'),
            ('ru','Не удалось загрузить историю отчётов. Повторите попытку.','Сеанс завершён. Войдите снова.'),
            ('ua','Не вдалося завантажити історію звітів. Повторіть спробу.','Сеанс завершено. Увійдіть знову.'),
        ]:
            context = browser.new_context(viewport={'width':390,'height':844})
            context.add_cookies([dict(name='PHPSESSID', value=env['sid'], url=base)])
            context.route('**/*', lambda route: route.continue_() if urlsplit(route.request.url).netloc == urlsplit(base).netloc else route.abort())
            page = context.new_page()
            assert page.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={locale}').status == 200
            form=page.locator(f'#{prefix}-filter')
            form.evaluate("e => {for(let p=e.parentElement;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}")
            rows=page.locator(f'#{prefix}-report-list [data-row]')
            status=page.locator(f'#{prefix}-history-message')
            history=lambda response: '/api/local-reports?' in response.url and f'report_kind={kind}' in response.url
            expect(rows).to_have_count(20)
            form.locator('select[name=sort]').select_option('oldest')
            form.locator('input[name=q]').fill('pending-edit')
            with page.expect_response(history) as result:
                page.locator(f'#{prefix}-pages button[data-append="1"]').click()
            query=parse_qs(urlsplit(result.value.url).query,keep_blank_values=True)
            assert query['q']==[''] and query['sort']==['newest']
            expect(rows).to_have_count(21)
            assert rows.evaluate_all('a => a.map(x => x.dataset.row)') == ids[::-1]
            with page.expect_response(history) as result:
                form.locator('button').click()
            assert result.value.status == 200
            expect(page.locator(f'#{prefix}-report-list .empty')).to_be_visible()
            form.locator('input[name=q]').fill('')
            with page.expect_response(history):
                form.locator('button').click()
            expect(rows).to_have_count(20)
            expect(rows.first).to_have_attribute('data-row',ids[0])
            page.route('**/api/local-reports?*',lambda route: route.fulfill(status=503,json={'error':'SERVICE_UNAVAILABLE'}))
            before=page.locator('#service-message').inner_text()
            with page.expect_response(history):
                form.locator('button').click()
            expect(status).not_to_be_empty()
            expect(status).to_have_attribute('role','alert')
            expect(rows).to_have_count(20)
            expect(page.locator('#service-message')).to_have_text(before)
            page.unroute('**/api/local-reports?*')
            context.clear_cookies()
            with page.expect_response(history) as result:
                form.locator('button').click()
            assert result.value.status==401
            expect(status).not_to_be_empty()
            context.add_cookies([dict(name='PHPSESSID', value=env['sid'], url=base)])
            with page.expect_response(history) as result:
                form.locator('button').click()
            assert result.value.status==200
            expect(status).to_be_empty()
            expect(rows).to_have_count(20)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
            print(json.dumps({'history':prefix,'locale':locale,'draft_filters':'PASS','pagination':'PASS','empty':'PASS','history_errors':'PASS','retry':'PASS','mobile':'PASS'}),flush=True)
            context.close()
finally:
    fixture.stdin.close()
    assert fixture.wait(timeout=20)==0
