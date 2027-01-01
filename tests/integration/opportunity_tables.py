"""Search, sort and expand saved CTR and position opportunities with authentic local MySQL."""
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


def queries():
    # Neither order nor query is a key. Two different segments share the same query.
    rows = [dict(query='excluded', clicks=4, impressions=5, position=1)]
    samples = {
        'ru': ['кофе в зернах', 'кофе & чай', 'кофе & чай', 'кофе оптом', 'набор для эспрессо',
               'арабика', 'кофе для турки', 'кофе из Эфиопии', 'кофе для офиса', 'кофе без кофеина'],
        'uk': ['кава в зернах', 'кава & чай', 'кава & чай', 'кава гуртом', 'набір для еспресо',
               'арабіка', 'кава для турки', 'кава з Ефіопії', 'кава для офісу', 'кава без кофеїну'],
        'en': ['coffee beans', 'coffee & tea', 'coffee & tea', 'wholesale coffee', 'espresso set',
               'arabica', 'Turkish coffee', 'Ethiopian coffee', 'office coffee', 'decaf'],
    }
    for i in range(1, 24):
        query = samples[lang][23-i] if i >= 14 else f'coffee-{i:03d}'
        if i == 2:
            query += ' <img src=x>'
        rows.append(dict(query=query, clicks=1, impressions=200+i, position=7.5,
                         url=f'https://large.example/coffee/{i}'))
    return rows


def check_advice(grid, count, label):
    expect(grid.locator('tbody tr')).to_have_count(count)
    expect(grid.locator('details.query-advice')).to_have_count(count)
    expected = queries()
    seen = set()
    for entry in grid.locator('tbody tr').evaluate_all("""rows=>rows.map(row=>{
      const d=row.querySelector('.query-advice');
      return [row.querySelector('td').firstChild.nodeValue,d.dataset.sourceIndex,
        d.querySelector('summary').textContent,d.querySelector('strong').textContent,
        d.querySelector('pre').textContent,d.querySelector('a[href*="from_report"]').href]
    })"""):
        name, key, text, title, raw, link = entry
        i = int(key)
        assert i not in seen and i != 0 and text == label and name == expected[i]['query'] and name in title
        assert json.loads(raw)['observations']['url'] == expected[i]['url']
        assert 'from_report=' + str(ident) + '#' in link
        seen.add(i)
    assert grid.locator('img').count() == 0


def create(page, service, limited=False, small=False):
    if not page.locator('#service-data').is_visible():
        page.locator('#service-data-label').press('Enter')
    payload = dict(gsc_metrics=queries()[-1:] if small else queries())
    if limited:
        payload['_source_context'] = dict(sampled=True)
    page.fill('#service-data', json.dumps(payload))
    with page.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as req:
        page.click('#service-run')
    response = req.value
    assert response.status == 201, (response.status, response.text()[:160])
    body = response.json()
    saved = body['saved']
    assert body['charged_cents'] == 0
    if limited:
        assert not saved['result']['recommendations'] and saved['journey']['needs_data']
        assert saved['suppressed_count'] == 23 and 'coffee-001' not in response.text()
        return body['report_id']
    meta = saved['detail_grid']
    size = 1 if small else 23
    assert meta == dict(key='opportunities', count=size, recommendations_count=size, checks_count=size+1), meta
    assert 'opportunities' not in saved['result']['detail'] and 'coffee-001' not in response.text()
    assert not saved['result']['recommendations']
    return body['report_id']


with subprocess.Popen([os.environ['PHP_BIN'], '-r', setup], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, other, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = browser.new_page()
            p.set_default_timeout(8500)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            errors = []
            p.on('pageerror', lambda err: errors.append(str(err)))
            grid = p.locator('#service-content [data-grid="detail_"]')
            panel = p.locator('#service-content')
            rows = grid.locator('tbody tr')
            for lang, width, label in [('ru', 1440, 'Что исправить'), ('uk', 390, 'Що виправити'), ('en', 320, 'What to fix')]:
                p.set_viewport_size(dict(width=width, height=900))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                for service in ('ctr_opportunities', 'ranking_opportunities'):
                    assert p.goto(path + '&focus_service=' + service).ok
                    ident = create(p, service)
                    url = path + f'&service_report_id={ident}'
                    for mode in ('immediate', 'saved'):
                        if mode == 'saved':
                            opened = p.goto(url)
                            assert opened.ok and 'coffee-001' not in opened.text()
                        expect(grid).to_have_attribute('data-ready', '1')
                        expect(panel.locator('a.service-opportunity-link')).to_have_attribute('href', '#detail_rows')
                        expect(panel.locator('a.service-opportunity-link')).to_contain_text('23')
                        expect(panel.locator('section.service-evidence:not([data-report-detail]) > h4')).to_contain_text('24')
                        expect(panel.locator('.service-conclusion > p')).to_contain_text('23')
                        expect(panel.locator('a[download$=".json"]')).to_have_count(1)
                        expect(rows.first).to_contain_text(queries()[23]['query'])
                        check_advice(grid, 20, label)
                        rows.first.locator('summary').first.click()
                        expect(rows.first.locator('ol').first).to_be_visible()
                        expect(rows.first.locator('ol > li')).to_have_count(3)
                        expect(rows.first.locator('.advice-source pre')).not_to_be_visible()
                        rows.first.locator('.advice-source > summary').click()
                        expect(rows.first.locator('.advice-source pre')).to_be_visible()
                        assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                        rows.first.locator('summary').first.click()
                    raw = p.request.get(base + panel.locator('a[data-full-report]').get_attribute('href')).json()
                    assert len(raw['result']['recommendations']) == 23 and len(raw['result']['checks']) == 24
                    assert len(raw['result']['detail']['opportunities']) == 23
                    grid.locator('button[data-grid-more]').click()
                    check_advice(grid, 23, label)
                    search = grid.locator('input[type=search]')
                    search.fill('coffee-001')
                    check_advice(grid, 1, label)
                    search.fill(queries()[22]['query'])
                    check_advice(grid, 2, label)
                    search.fill('not-present')
                    expect(grid.locator('.aiv-grid-empty')).to_be_visible()
                    search.fill('')
                    expect(rows).to_have_count(20)
                    grid.locator('[data-grid-sort=priority_score]').click()
                    expect(rows.first).to_contain_text('coffee-001')
                    grid.locator('[data-grid-sort=priority_score]').click()
                    expect(rows.first).to_contain_text(queries()[23]['query'])
                    if os.getenv('AIV_GRID_SCREENSHOTS') and lang != 'en' and service == 'ctr_opportunities':
                        folder = Path(os.environ['AIV_GRID_SCREENSHOTS'])
                        folder.mkdir(exist_ok=True, parents=True)
                        p.evaluate('document.activeElement.blur()')
                        p.evaluate('window.scrollTo({top:document.querySelector("[data-report-detail]").getBoundingClientRect().top+scrollY-(innerWidth<640?70:50),behavior:"instant"})')
                        p.mouse.move(1, 1)
                        p.screenshot(path=str(folder/f'{lang}-opportunities.png'), animations='disabled')
                        rows.first.locator('.query-advice > summary').click()
                        p.screenshot(path=str(folder/f'{lang}-advice.png'), animations='disabled')
                    assert not errors, errors
                    print('PASS', service, lang, width, '23 matches, identical queries, advice, counts, compact POST, saved HTML, original JSON')
                if lang == 'ru':
                    assert p.goto(path + '&focus_service=ctr_opportunities').ok
                    limited_id = create(p, 'ctr_opportunities', True)
                    opened = p.goto(path + f'&service_report_id={limited_id}')
                    assert opened.ok and 'coffee-001' not in opened.text()
                    expect(panel.locator('a[data-full-report]')).to_have_count(1)
                    expect(grid).to_have_count(0)
                    expect(panel.locator('.query-advice, .service-opportunity-link')).to_have_count(0)
                    assert p.goto(path + '&focus_service=ctr_opportunities').ok
                    small_id = create(p, 'ctr_opportunities', small=True)
                    for mode in ('immediate', 'saved'):
                        if mode == 'saved':
                            assert p.goto(path + f'&service_report_id={small_id}').ok
                        expect(grid.locator('.query-advice')).to_have_count(1)
                        expect(panel.locator('details.recommendation')).to_have_count(0)
                        expect(panel.locator('a.service-opportunity-link')).to_contain_text('1')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
