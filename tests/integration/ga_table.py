"""GA4 table import in Chromium, loopback PHP and disposable MySQL."""
import json
import os
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
with subprocess.Popen([os.environ['PHP_BIN'], '-r', fixture], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, _, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = browser.new_page()
            p.set_default_timeout(8500)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda route: route.continue_() if route.request.url.startswith(base+'/') else route.abort())
            errors = []
            p.on('pageerror', lambda err: errors.append(str(err)))
            for lang, width, title in [('ru',1440,'Заголовки страниц'),('uk',390,'Заголовки сторінок'),('en',320,'Page titles')]:
                p.set_viewport_size(dict(width=width,height=900))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path+'#ga4-table').ok
                form = p.locator('#ga4-table form')
                expect(form).to_be_visible()
                header = '# Property: large.example\n# Start date: 20261201\n# End date: 20261231\n'
                titles = 'Page title and screen class,Views,Event count,Key events\n'
                landing = 'Landing page,Sessions,Key events,Session key event rate\n'
                for i in range(43):
                    titles += f'Item-{i:02d},{i+1},{i},0.25\n'
                    landing += f'/Item-{i:02d},{(i+1)*2},{i+1},0.5\n'
                landing=landing.replace('/Item-00,2,1,0.5','/Item-01x,100,0,0').replace('/Item-01,4,2,0.5','/Item-00,4,1,0.5')
                def popup(selector):
                    with p.context.expect_page() as event:
                        form.locator(selector).click()
                    tab = event.value
                    tab.set_viewport_size(dict(width=width,height=900))
                    tab.set_default_timeout(8000)
                    tab.on('pageerror', lambda err:errors.append(str(err)))
                    tab.wait_for_load_state()
                    return tab

                def runs():
                    proc.stdin.write('count\n')
                    proc.stdin.flush()
                    return json.loads(proc.stdout.readline())[2]

                def upload(body):
                    form.locator('input[type=file]').set_input_files(dict(name='ga4.csv',mimeType='text/csv',buffer=(header+body).encode()))

                n = runs()
                upload('No valid report\n')
                bad = popup('button')
                expect(bad.locator('p[role=alert]').first).to_be_visible()
                assert runs()==n
                bad.close()
                for kind, body in [('landing',landing), ('ga4',titles)]:
                    upload(body.splitlines()[0]+'\n')
                    empty = popup('button')
                    alert = empty.locator(f'[data-empty-ga="{kind}"]')
                    expect(alert).to_be_visible()
                    expect(alert).to_contain_text({'ru':'нет строк данных','uk':'немає рядків даних','en':'no data rows'}[lang])
                    assert alert.locator('time').evaluate_all('(xs)=>xs.map(x=>x.dateTime)')==['2026-12-01','2026-12-31']
                    assert runs()==n
                    empty.close()
                for kind, label, body, key in [('titles',title,titles,'title'),('landing',
                        {'ru':'Страницы входа','uk':'Сторінки входу','en':'Landing pages'}[lang],landing,'path')]:
                    upload(body)
                    tab = popup('button')
                    area = tab.locator('#service-content [data-report-detail]')
                    expect(area.locator('h4').first).to_have_text(label)
                    expect(tab.locator('.service-next a[href$="#ga4-table"]')).to_be_visible()
                    assert tab.url.endswith('#detail_rows') and runs()==n+1
                    n += 1
                    replay = popup('button')
                    assert replay.url==tab.url and runs()==n
                    replay.close()
                    grid = area.locator('[data-grid="detail_"]')
                    expect(grid).to_have_attribute('data-ready','1')
                    expect(grid.locator('tbody tr')).to_have_count(20)
                    assert 'Item-00' not in tab.content()
                    assert tab.evaluate('document.documentElement.scrollWidth<=innerWidth && innerWidth')==width
                    if os.getenv('AIV_GRID_SCREENSHOTS'):
                        folder=Path(os.environ['AIV_GRID_SCREENSHOTS'])
                        folder.mkdir(exist_ok=True,parents=True)
                        area.evaluate('el=>window.scrollTo({top:el.getBoundingClientRect().top+scrollY-75,behavior:"instant"})')
                        tab.mouse.move(1,1)
                        tab.screenshot(path=str(folder/f'{lang}-ga-{kind}.png'),animations='disabled')
                    if kind=='landing':
                        chips=grid.locator('a[data-grid-preset]')
                        for index, count, token in [(1,1,'Item-01x'),(2,1,'Item-00'),(0,20,'Item-42')]:
                            chips.nth(index).click()
                            expect(chips.nth(index)).to_have_attribute('aria-current','true')
                            expect(grid.locator('tbody tr')).to_have_count(count)
                            expect(grid.locator('tbody')).to_contain_text(token)
                    search=grid.locator('input[type=search]')
                    with tab.expect_response(lambda r:'detail_q=Item-00' in r.url) as event:
                        search.fill('Item-00')
                    assert event.value.ok
                    expect(grid.locator('tbody tr')).to_have_count(1)
                    expect(grid.locator('tbody tr')).to_contain_text('Item-00')
                    search.fill('')
                    expect(grid.locator('tbody tr')).to_have_count(20)
                    grid.locator('[data-grid-sort='+key+']').click()
                    expect(grid.locator('[data-grid-result]')).to_have_attribute('data-sort',key)
                    expect(grid.locator('tbody tr').first).to_contain_text('Item-00')
                    more = grid.locator('button[data-grid-more]')
                    for count in (40,43):
                        more.click()
                        expect(grid.locator('tbody tr')).to_have_count(count)
                    expect(more).to_have_count(0)
                    assert len(set(grid.locator('tbody tr').evaluate_all('els=>els.map(x=>x.dataset.rowId)')))==43
                    raw = tab.request.get(base+tab.locator('#service-content a[data-full-report]').get_attribute('href')).json()['result']
                    assert len(raw['detail']['ga_table']['rows'])==43
                    assert not errors,errors
                    tab.close()
                    print('PASS GA4 table browser',lang,width,kind,'saved, replay, 43 rows, late search, sort, more, JSON',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30)==0
