"""Local browser and MySQL exercise for saved GSC and GA4 metric tables."""
import json
import os
import subprocess
from pathlib import Path
from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
setup = fixture.replace('$sid,$csrf,$f->projects[0]', '$sid,$f->projects[1],$f->projects[0]')


def data(service):
    items = []
    for n in range(1, 24):
        row = dict(date=f'2026-01-{n:02d}', url=f'https://large.example/catalog/{n:02d}')
        if service == 'ga4':
            row.update(channel='Organic', sessions=n*2, conversions=n/2,
                       converted_sessions=n if n != 10 else None, revenue_cents=(n-10)*100)
        else:
            row.update(query=f'coffee {n:02d}', device='mobile', country='ua', clicks=0 if n == 10 else n,
                       impressions=0 if n == 10 else 40, position=None if n == 10 else n/2+1)
        items.append(row)
    payload = dict(start='2026-01-01', end='2026-01-23', rows=items)
    if service == 'ga4':
        payload['currency'] = 'UAH'
    return payload


def post(page, service):
    if not page.locator('#service-data').is_visible():
        page.locator('#service-data-label').press('Enter')
    page.fill('#service-data', json.dumps(data(service)))
    with page.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as pending:
        page.click('#service-run')
    result = pending.value.json()
    assert pending.value.status == 201, (pending.value.status, result.get('error'))
    assert result['saved']['detail_grid'] == dict(key='rows', count=23)
    assert 'rows' not in result['saved']['result']['detail']
    assert not result['charged_cents']
    return result['report_id']


with subprocess.Popen([os.environ['PHP_BIN'], '-r', setup], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, other, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = browser.new_page()
            p.set_default_timeout(8000)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            errors = []
            p.on('pageerror', lambda err: errors.append(str(err)))
            grid = p.locator('#service-content [data-grid="detail_"]')
            rows = grid.locator('tbody tr')
            for service, lang, width in [('gsc', 'ru', 1440), ('ga4', 'uk', 390), ('gsc_queries', 'en', 320)]:
                p.set_viewport_size(dict(width=width, height=900))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path + '&focus_service=' + service).ok
                ident = post(p, service)
                expect(grid).to_have_attribute('data-ready', '1')
                expect(rows).to_have_count(20)
                expect(rows.first).to_contain_text('2026-01-23')
                expect(p.locator('#service-content a[download$=".json"]')).to_have_count(1)
                grid.locator('button[data-grid-more]').click()
                expect(rows).to_have_count(23)
                assert len(set(rows.all_inner_texts())) == 23
                formatted = p.locator('#service-content [data-google-metrics] dd')
                summaries = formatted.all_inner_texts()
                assert summaries
                if service == 'gsc':
                    assert any('30,23%' in value for value in summaries), summaries
                    assert any('7,05' in value for value in summaries), summaries
                url = path + f'&service_report_id={ident}'
                loaded = p.goto(url)
                assert [t.splitlines()[0] for t in formatted.all_inner_texts()] == [t.splitlines()[0] for t in summaries]
                assert loaded.ok and '/catalog/01' not in loaded.text()
                expect(grid).to_have_attribute('data-ready', '1')
                expect(rows).to_have_count(20)
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                columns = grid.locator('th [data-grid-sort]').evaluate_all('a=>a.map(k=>k.dataset.gridSort)')
                assert len(columns) == (7 if service == 'ga4' else 9), columns
                numeric = 'revenue_cents' if service == 'ga4' else 'ctr'
                for key in columns:
                    for direction in ('asc', 'desc'):
                        uri = url + f'&detail_fragment=1&detail_sort={key}&detail_dir={direction}'
                        response = p.request.get(uri)
                        assert response.ok, (key, response.status)
                        html = response.text()
                        assert html.count('<tr data-row-id=') == 20
                        if key == numeric:
                            first = html.split('<tr data-row-id="')[1].split('"')[0]
                            assert first == ('1' if direction == 'asc' else '23'), (key, direction, first)
                        if key in ('converted_sessions', 'position', 'ctr'):
                            assert '<tr data-row-id="10">' not in html
                search = grid.locator('input[type=search]')
                search.fill('/catalog/01')
                expect(rows).to_have_count(1)
                expect(rows.first).to_contain_text('2026-01-01')
                search.fill('—')
                expect(rows.first).to_contain_text('2026-01-10')
                if service == 'ga4':
                    search.fill('-9,00 UAH')
                    expect(rows.first).to_contain_text('2026-01-01')
                    expect(rows.first).to_contain_text('-9,00 UAH')
                if service == 'gsc':
                    search.fill('Телефон')
                    expect(rows).to_have_count(20)
                search.fill('100%_')
                expect(grid.locator('.aiv-grid-empty')).to_be_visible()
                search.fill('')
                expect(rows).to_have_count(20)
                assert not errors, errors
                foreign = url.replace(f'project_id={project}', f'project_id={other}') + '&detail_fragment=1'
                foreign_page = p.request.get(foreign)
                assert not foreign_page.ok and '/catalog/' not in foreign_page.text()
                if os.getenv('AIV_GRID_SCREENSHOTS') and lang != 'en':
                    folder = Path(os.environ['AIV_GRID_SCREENSHOTS'])
                    folder.mkdir(exist_ok=True, parents=True)
                    p.evaluate('document.activeElement.blur()')
                    p.evaluate('window.scrollTo({top:document.querySelector("[data-report-detail]").getBoundingClientRect().top+scrollY-(innerWidth<640?70:190),behavior:"instant"})')
                    p.mouse.move(1, 1)
                    p.screenshot(path=str(folder/f'{lang}-metric-table.png'), animations='disabled')
                print('PASS', service, lang, width, 'compact POST, authenticated GET, MySQL 20+3, literal search,',
                      len(columns)*2, 'orders, nulls last and project isolation')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
