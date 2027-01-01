"""GSC project tables in Chromium, loopback PHP and disposable MySQL."""
import io
import zipfile
from datetime import date, timedelta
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
            for lang, width, title in [('ru',1440,'Страницы'),('uk',390,'Сторінки'),('en',320,'Pages')]:
                p.set_viewport_size(dict(width=width,height=900))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path+'#gsc-table').ok
                form = p.locator('#gsc-table form')
                expect(form).to_be_visible()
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

                def upload(host):
                    buf = io.BytesIO()
                    with zipfile.ZipFile(buf,'w') as z:
                        z.writestr('Filters.csv','Filter,Value\nSearch type,Web\n')
                        for name in ['Date','Top pages','Top queries','Country','Device','Search appearance']:
                            data = name+',Clicks,Impressions,CTR,Position\n'
                            for i in range(43):
                                value = f'{name}-{i:02d}'
                                if name=='Date':
                                    value = str(date(2026,9,1)+timedelta(days=i))
                                if name=='Top pages':
                                    value = f'https://{host}/item-{i:02d}'
                                data += f'{value},{i%9},{100+i},{100*(i%9)/(100+i):.2f}%,{i+1}.25\n'
                            z.writestr(name+'.csv',data)
                    form.locator('[name=gsc_table]').set_input_files(dict(name='tables.zip',mimeType='application/zip',buffer=buf.getvalue()))

                n = runs()
                upload('outside.example')
                bad = popup('button')
                expect(bad.locator('p[role=alert]').first).to_be_visible()
                assert runs()==n
                bad.close()
                upload('large.example')
                tab = popup('button')
                assert tab.url.endswith('#detail_rows') and runs()==n+1
                area = tab.locator('#service-content [data-report-detail]')
                expect(area.locator('h4').first).to_have_text('Google Search Console')
                expect(tab.locator('.service-next a[href$="#gsc-table"]')).to_be_visible()
                duplicate=popup('button')
                assert duplicate.url==tab.url and runs()==n+1
                duplicate.close()
                grid = area.locator('[data-grid="detail_"]')
                expect(grid).to_have_attribute('data-ready','1')
                expect(grid.locator('[data-grid-set="pages"]')).to_contain_text(title)
                expect(grid.locator('tbody tr')).to_have_count(20)
                assert 'item-00' not in tab.content() and 'Top queries-01' not in tab.content()
                assert tab.evaluate('document.documentElement.scrollWidth<=innerWidth && innerWidth')==width
                if os.getenv('AIV_GRID_SCREENSHOTS'):
                    folder=Path(os.environ['AIV_GRID_SCREENSHOTS'])
                    folder.mkdir(exist_ok=True,parents=True)
                    area.evaluate('el=>window.scrollTo({top:el.getBoundingClientRect().top+scrollY-75,behavior:"instant"})')
                    tab.mouse.move(1,1)
                    tab.screenshot(path=str(folder/f'{lang}-search-tabs.png'),animations='disabled')
                search=grid.locator('input[type=search]')
                for key, needle in [('pages','item-00'),('countries','Country-00'),('devices','Device-00'),
                                    ('appearance','Search appearance-00'),('queries','Top queries-00'),('days','2026-09-01')]:
                    if key!='pages':
                        with tab.expect_response(lambda r:'detail_set='+key in r.url and 'detail_fragment=1' in r.url) as event:
                            grid.locator(f'[data-grid-set="{key}"]').click()
                        assert event.value.ok
                        expect(grid.locator(f'[data-grid-set="{key}"]')).to_have_attribute('aria-current','true')
                        expect(search).to_have_value('')
                    search.fill(needle)
                    expect(grid.locator('tbody tr')).to_have_count(1)
                    expect(grid.locator('tbody tr')).to_contain_text(needle)
                    zero=grid.locator('[data-grid-mode=zero]')
                    zero.click()
                    expect(zero).to_have_attribute('aria-current','true')
                    expect(grid.locator('tbody tr')).to_have_count(1)
                    search.fill('')
                    expect(grid.locator('tbody tr')).to_have_count(5)
                    if key=='queries':
                        grid.locator('[data-grid-mode=ranking]').click()
                        expect(grid.locator('tbody tr')).to_have_count(16)
                        grid.locator('[data-grid-mode=ctr]').click()
                        expect(grid.locator('tbody tr')).to_have_count(4)
                        grid.locator('[data-grid-mode=ctr]').click()
                    else:
                        zero.click()
                    expect(grid.locator('tbody tr')).to_have_count(20)
                    grid.locator('[data-grid-sort=position]').click()
                    expect(grid.locator('[data-grid-result]')).to_have_attribute('data-sort','position')
                    more=grid.locator('button[data-grid-more]')
                    for count in (40,43):
                        more.click()
                        expect(grid.locator('tbody tr')).to_have_count(count)
                    expect(more).to_have_count(0)
                    assert len(set(grid.locator('tbody tr').evaluate_all('els=>els.map(x=>x.dataset.rowId)')))==43
                    search.fill('not-present')
                # A pending text search must never overwrite a newer choice of tab.
                grid.locator('[data-grid-set="pages"]').click()
                expect(grid.locator('[data-grid-set="pages"]')).to_have_attribute('aria-current','true')
                expect(grid.locator('tbody tr')).to_have_count(20)
                expect(grid.locator('tbody tr').first).to_contain_text('item-42')
                raw=tab.request.get(base+tab.locator('#service-content a[data-full-report]').get_attribute('href')).json()['result']
                assert len(raw['detail']['rows'])==43 and len(raw['detail']['gsc_table']['sets'])==5
                assert not errors,errors
                assert tab.evaluate('document.documentElement.scrollWidth<=innerWidth && innerWidth')==width
                tab.close()
                print('PASS Search Console tabs',lang,width,'6 sets, late search, filters, sort, 20+20+3, retry, stale search, download',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30)==0
