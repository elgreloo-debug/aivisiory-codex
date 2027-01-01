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
addresses = ['parts/filter', 'brand', 'shipping', 'offers', 'contacts', 'locations', 'returns', 'help']
addresses += ['catalog/parts-' + str(n) for n in range(32)]
source = [dict(url=root + name + suffix) for name in addresses for suffix in ['', '#old']]
source.extend([dict(url=root + 'parts/filter#special')] * 3)
payload = dict(url_inventory=dict(root=root, observed_at='2026-12-15T10:00:00Z',
                                  inventory_complete=False, records=source))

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
            for lang, width, title in [('ru', 1440, 'Повторы адресов'), ('uk', 390, 'Повтори адрес'), ('en', 320, 'Repeated addresses')]:
                p.set_viewport_size(dict(width=width, height=900))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path + '&focus_service=technical_seo').ok
                p.select_option('#service-input-branch', '1')
                field = p.locator('#service-data-file')
                expect(p.locator('#service-csv-template')).to_be_visible()
                if lang == 'en':
                    field.set_input_files(dict(name='inventory.json', mimeType='application/json',
                                               buffer=json.dumps(payload).encode()))
                else:
                    with p.expect_download() as download:
                        p.locator('#service-csv-template').click()
                    header = download.value.path().read_text(encoding='utf-8-sig').strip()
                    assert header == 'url,observed_at,inventory_complete'
                    csv = '\n'.join([header] + [
                        entry['url'] + (',2026-12-15T10:00:00Z,false' if i == 0 else ',,')
                        for i, entry in enumerate(source)])
                    field.set_input_files(dict(name='inventory.csv', mimeType='text/csv',buffer=csv.encode()))
                expect(p.locator('#service-data')).to_have_value(re.compile('.*parts/filter.*', re.S))
                with p.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as req:
                    p.click('#service-run')
                res = req.value
                assert res.status == 201, (res.status, res.text()[:145])
                saved = res.json()['saved']
                assert saved['detail_grid'] == dict(key='duplicate_addresses', count=43)
                assert 'catalog/parts-' not in res.text() and 'parts/filter' not in res.text()
                rid = res.json()['report_id']
                for mode in ['inline','saved']:
                    if mode == 'saved':
                        doc = p.goto(path + '&service_report_id=' + str(rid))
                        assert doc.ok and '/shipping' not in doc.text()
                    expect(grid).to_have_attribute('data-ready','1')
                    expect(rows).to_have_count(20)
                    expect(panel.locator('[data-report-detail] > h4')).to_have_text(title)
                    expect(panel.locator('a[download$=".json"]')).to_have_count(1)
                    expect(rows.first.locator('a')).to_have_attribute('href',root+'parts/filter')
                    expect(rows.first.locator('td').nth(1)).to_have_text('5')
                    assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                if os.getenv('AIV_GRID_SCREENSHOTS'):
                    folder = Path(os.environ['AIV_GRID_SCREENSHOTS'])
                    folder.mkdir(exist_ok=True, parents=True)
                    p.evaluate('window.scrollTo({top:document.querySelector("[data-report-detail]").getBoundingClientRect().top+scrollY-(innerWidth<640?70:50),behavior:"instant"})')
                    p.mouse.move(1,1)
                    p.screenshot(path=str(folder/f'{lang}-inventory.png'),animations='disabled')
                more = grid.locator('button[data-grid-more]')
                for count in (40,43):
                    more.click()
                    expect(rows).to_have_count(count)
                expect(more).to_have_count(0)
                assert len(set(rows.evaluate_all('els=>els.map(el=>el.dataset.rowId)'))) == 43
                search = grid.locator('input[type=search]')
                search.fill('shipping')
                expect(rows).to_have_count(1)
                expect(rows.first.locator('a')).to_have_attribute('href',root+'shipping')
                search.fill('#83')
                expect(rows.first.locator('td').last).to_have_text('83')
                search.fill('#1')
                expect(rows).to_have_count(4)
                search.fill('#99')
                expect(grid.locator('.aiv-grid-empty')).to_be_visible()
                search.fill('')
                expect(rows).to_have_count(20)
                sort = grid.locator('[data-grid-sort=repeat_record]')
                sort.click()
                expect(grid.locator('[data-grid-result]')).to_have_attribute('data-sort','repeat_record')
                sort.click()
                expect(rows.first.locator('td').last).to_have_text('83')
                raw = p.request.get(base + panel.locator('a[data-full-report]').get_attribute('href')).json()['result']
                assert len(raw['detail']['duplicate_addresses']) == 40 and len(raw['checks'][0]['evidence']['examples'])==25
                assert raw['metrics']['observed_duplicate_occurrences'] == 43
                assert not errors, errors
                print('PASS A14 inventory',lang,width,'file, compact, saved, 20+20+3, sort, exact row, full JSON')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30)==0
