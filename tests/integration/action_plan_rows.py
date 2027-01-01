"""Exercise both workbench entry points and real, authenticated MySQL fragments."""
import json
import os
import subprocess
from pathlib import Path
from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
items = [dict(code=['MISSING_TITLE', 'NOINDEX_META', 'MISSING_DESCRIPTION'][n % 3],
              severity=['high', 'medium', 'critical', 'low'][n % 4]) for n in range(43)]
items[39]['code'] = 'UNIQUE_CODE'


def inspect(grid, count):
    expect(grid.locator('details.query-advice')).to_have_count(count)
    found = grid.locator('tbody tr').evaluate_all("""rows=>rows.map(tr=>{
        const a=tr.querySelector('.query-advice');
        const t=tr.querySelectorAll('td');
        return [Number(a.dataset.sourceIndex),t[0].querySelector(".plan-row-code").textContent,t[1].textContent,Number(t[3].textContent),
            JSON.parse(a.querySelector('.advice-source pre').textContent).observations]
    })""")
    assert len({v[0] for v in found}) == count
    for i, code, priority, number, obs in found:
        assert number == i+1 and obs['source_index'] == i
        assert items[i]['code'] == code == obs['finding_code']
        assert priority == obs['priority'] and obs['severity'] == items[i]['severity']


with subprocess.Popen([os.environ['PHP_BIN'], '-r', fixture], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, _, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            b = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = b.new_page()
            p.set_default_timeout(9000)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            errors = []
            p.on('pageerror', lambda err: errors.append(str(err)))
            panel = p.locator('#service-content')
            grid = panel.locator('[data-grid="detail_"]')
            rows = grid.locator('tbody tr')
            for lang, width, word in [('ru', 1440, 'Критическая'), ('uk', 390, 'Критична'), ('en', 320, 'Critical')]:
                p.set_viewport_size(dict(width=width, height=900))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path + '&focus_service=action_plan').ok
                if not p.locator('#service-data').is_visible():
                    p.locator('#service-data-label').press('Enter')
                p.fill('#service-data', json.dumps(dict(findings=items)))
                with p.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as req:
                    p.click('#service-run')
                res = req.value
                assert res.status == 201, (res.status, res.text()[:140])
                result = res.json()
                rid = result['report_id']
                assert result['saved']['detail_grid'] == dict(key='actions', count=43, checks_count=43, recommendations_count=43)
                assert 'UNIQUE_CODE' not in res.text()
                for mode in ('inline', 'saved'):
                    if mode == 'saved':
                        response = p.goto(path + f'&service_report_id={rid}')
                        assert response.ok and 'UNIQUE_CODE' not in response.text()
                    expect(grid).to_have_attribute('data-ready', '1')
                    expect(panel.locator('a.service-opportunity-link')).to_contain_text('43')
                    expect(panel.locator('a[download$=".json"]')).to_have_count(1)
                    inspect(grid, 20)
                    expect(rows.first).to_contain_text('P0')
                    expect(rows.first).to_contain_text(word)
                    rows.first.locator('summary').first.press('Enter')
                    expect(rows.first.locator('ol').first).to_be_visible()
                    assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                    rows.first.locator('summary').first.press('Enter')
                if os.getenv('AIV_GRID_SCREENSHOTS'):
                    folder = Path(os.environ['AIV_GRID_SCREENSHOTS'])
                    folder.mkdir(exist_ok=True, parents=True)
                    p.evaluate('document.activeElement.blur()')
                    p.evaluate('window.scrollTo({top:document.querySelector("[data-report-detail]").getBoundingClientRect().top+scrollY-(innerWidth<640?70:50),behavior:"instant"})')
                    p.mouse.move(1, 1)
                    p.screenshot(path=str(folder/f'{lang}-actions.png'), animations='disabled')
                for count in [40, 43]:
                    grid.locator('button[data-grid-more]').click()
                    inspect(grid, count)
                expect(grid.locator('button[data-grid-more]')).to_have_count(0)
                q = grid.locator('input[type=search]')
                q.fill('unique_code')
                inspect(grid, 1)
                expect(rows.first).to_contain_text('40')
                q.fill(word)
                inspect(grid, 11)
                q.fill(dict(ru='Нет метаописания', uk='Немає метаопису', en='Missing description')[lang])
                inspect(grid, 14)
                q.fill('absent')
                expect(grid.locator('.aiv-grid-empty')).to_be_visible()
                q.fill('')
                inspect(grid, 20)
                grid.locator('[data-grid-sort=priority]').click()
                expect(rows.first).to_contain_text('P3')
                raw = p.request.get(base + panel.locator('a[data-full-report]').get_attribute('href')).json()['result']
                assert len(raw['detail']['actions']) == len(raw['recommendations']) == len(raw['checks']) == 43
                assert not errors, errors
                print('PASS action plan', lang, width, 'compact, saved, 20+20+3, duplicate codes, filters, advice and JSON')
            b.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
