"""Populated dashboard, scoped history controls and keyboard issue review on a disposable fixture."""
from datetime import datetime, timezone
import json
import os
import subprocess
from playwright.sync_api import sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable environment required')
engine=os.getenv('UI_ENGINE','chromium')
assert engine in ('chromium','webkit','firefox')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      env=dict(os.environ,AIV_GALLERY="1",AIV_SHOWCASE="1"),stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,other),project,report,url_id,*extra=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':360,'height':800})

            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r: r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(6000)
            errors=[]
            page.on('pageerror',lambda error: errors.append(str(error)))
            for key in ('dashboard','report'):
                route='dashboard' if key=='dashboard' else f'dashboard/pages/{report}'
                res=page.goto(f'{base}/aivisiory/{route}?lang=ru&project_id={project}')
                assert res.status==200
                for w in [1366,768,360,320]:
                    page.set_viewport_size({'width':w,'height':820})
                    page.wait_for_timeout(120)
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
                if key=='dashboard':
                    assert page.locator('.av-kpi').count()==5
                    if datetime.now(timezone.utc).date().isoformat()>='2026-12-21':
                        assert page.locator('.av-kpi').nth(2).locator('b').inner_text().startswith('518')
                        assert page.locator('.av-kpi').nth(3).locator('b').inner_text().startswith('11,4')
                    page.select_option('.av-history-select',index=1)
                    assert f'project_id={project}' in page.locator('.av-options-row a:not(.v-scope)').get_attribute('href')
                    page.select_option('.av-query','0')
                    assert page.locator('.av-output').inner_text()
                    page.locator('.av-presets summary').click()
                    first=page.locator('.av-presets input').first
                    first.uncheck()
                    assert page.locator('#recent-reports th').nth(1).is_hidden()
                    first.check()
                    page.locator('#recent-reports form + details summary').click()
                    page.get_by_role('button',name='Сохранить на вкладке').click()
                    assert page.locator('.av-restore').is_visible()
                    page.locator('#recent-reports th a').first.click()
                    page.wait_for_url('**report_sort=url**')
                    page.fill('[name=report_from]','2025-01-02')
                    page.fill('[name=report_to]','2025-01-01')
                    assert not page.locator('[name=report_to]').evaluate('e=>e.checkValidity()')
                    page.fill('[name=report_to]','2025-01-03')
                    assert page.locator('[name=report_to]').evaluate('e=>e.checkValidity()')
                    page.fill('[name=report_url]','no-matches-827')
                    assert 'no-matches-827' in page.locator('.av-presets a').first.get_attribute('href')
                    page.locator('#recent-reports form button[type=submit]').click()
                    page.wait_for_url('**report_url=no-matches-827**')
                    assert not page.locator('#recent-reports table').count()
                    page.locator('#recent-reports form + details summary').click()
                    page.locator('.av-restore').click()
                    page.locator('#recent-reports tbody tr').first.wait_for()
                    assert not page.input_value('[name=report_url]')
                    page.locator('#recent-reports form + details summary').click()
                    page.get_by_role('button',name='Забыть фильтры').click()
                    assert not page.locator('.av-restore').count()
                else:
                    page.locator('#v-tasks a').first.click()
                    modal=page.locator('.av-drawer')
                    assert modal.is_visible()
                    assert 'large.example' in modal.inner_text()
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
                    modal.locator('.av-model').locator('..').locator('summary').click()
                    for input_field,value in zip(modal.locator('input').all(),['1000','2','30','100']):
                        input_field.fill(value)
                    assert '500' in modal.locator('output').inner_text()
                    modal.locator('input').nth(1).fill('102')
                    assert '500' not in modal.locator('output').inner_text()
                    page.keyboard.press('Escape')
                    modal.wait_for(state='detached',timeout=3000)
            for kind in ('study=10','research=47'):
                page.goto(f'{base}/aivisiory/analysis-workspace?lang=ru&project_id={project}&{kind}')
                options=page.locator('.av-table-options,.study-columns')
                assert options.count()==1
                options.locator('summary').click(timeout=3000)
                options.locator('input').first.uncheck()
                hidden=page.locator('main table thead th[hidden]')
                assert hidden.count()==1
                page.reload()
                assert hidden.count()==1
                options.locator('summary').click()
                options.locator('button').click()
                assert not hidden.count()
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
            assert not errors,errors
            print('PASS dashboard and recommendation workflow')
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=10):
            raise RuntimeError('Route fixture failed')
