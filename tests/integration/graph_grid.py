"""Authentic technical SEO forms against loopback PHP and disposable MySQL."""
import re
import json
import os
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
root = 'https://large.example/'
addresses = [root]+[root+f'path-{i:02d}' for i in range(1,43)]
pages = [dict(url=url,content_sha256=f'{i//3:064x}') for i,url in enumerate(addresses)]
payload = dict(site_graph=dict(root=root,observed_at='2026-12-15T10:00:00Z',inventory_complete=True,
                               pages=pages,edges=[dict(to=url,**{'from':root}) for url in addresses[1:41]]))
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
            panel = p.locator('#service-content')
            grid = panel.locator('[data-grid="detail_"]')
            rows = grid.locator('tbody tr')
            for lang, width, title in [('ru', 1440, 'Внутренние связи страниц'), ('uk', 390, 'Внутрішні зв’язки сторінок'), ('en', 320, 'Internal page links')]:
                p.set_viewport_size(dict(width=width, height=900))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path + '&focus_service=technical_seo').ok
                p.select_option('#service-input-branch', '2')
                field = p.locator('#service-data-file')
                field.set_input_files(dict(name='graph.json', mimeType='application/json',buffer=json.dumps(payload).encode()))
                expect(p.locator('#service-data')).to_have_value(re.compile('.*path-42.*', re.S))
                with p.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as req:
                    p.click('#service-run')
                res = req.value
                assert res.status == 201, (res.status, res.text()[:145])
                saved = res.json()['saved']
                assert saved['detail_grid'] == dict(key='graph_pages', count=43)
                assert 'path-42' not in res.text() and 'path-41' not in res.text()
                rid = res.json()['report_id']
                for mode in ['inline','saved']:
                    if mode == 'saved':
                        doc = p.goto(path + '&service_report_id=' + str(rid))
                        assert doc.ok and '/path-39' not in doc.text()
                    expect(grid).to_have_attribute('data-ready','1')
                    expect(rows).to_have_count(20)
                    expect(panel.locator('[data-report-detail] > h4')).to_have_text(title)
                    expect(panel.locator('a[download$=".json"]')).to_have_count(1)
                    expect(rows.first.locator('a')).to_have_attribute('href',root+'path-41')
                    expect(rows.first.locator('td').nth(1)).to_have_text('0')
                    assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                if os.getenv('AIV_GRID_SCREENSHOTS'):
                    folder = Path(os.environ['AIV_GRID_SCREENSHOTS'])
                    folder.mkdir(exist_ok=True, parents=True)
                    p.evaluate('window.scrollTo({top:document.querySelector("[data-report-detail]").getBoundingClientRect().top+scrollY-(innerWidth<640?70:50),behavior:"instant"})')
                    p.mouse.move(1,1)
                    p.screenshot(path=str(folder/f'{lang}-graph.png'),animations='disabled')
                more = grid.locator('button[data-grid-more]')
                for count in (40,43):
                    more.click()
                    expect(rows).to_have_count(count)
                expect(more).to_have_count(0)
                assert len(set(rows.evaluate_all('els=>els.map(el=>el.dataset.rowId)'))) == 43
                search = grid.locator('input[type=search]')
                search.fill('path-33')
                expect(rows).to_have_count(1)
                expect(rows.first.locator('a')).to_have_attribute('href',root+'path-33')
                search.fill('#1')
                expect(rows).to_have_count(3)
                search.fill('#99')
                expect(grid.locator('.aiv-grid-empty')).to_be_visible()
                search.fill('')
                expect(rows).to_have_count(20)
                sort = grid.locator('[data-grid-sort=depth]')
                sort.click()
                expect(rows.first.locator('a')).to_have_attribute('href',root)
                raw = p.request.get(base + panel.locator('a[data-full-report]').get_attribute('href')).json()['result']
                assert len(raw['detail']['graph_pages'])==43 and raw['metrics']['unreachable_pages']==2
                assert len(raw['detail']['site_graph_factor_observations']['E10']['evidence']['link_distribution'])==43
                assert not errors,errors
                print('PASS graph browser',lang,width,'compact, saved, 20+20+3, depth, hash group, full JSON')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30)==0
