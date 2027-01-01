"""Check two independently navigable cannibalization tables on saved local data."""
import json
import os
import subprocess
from pathlib import Path
from urllib.parse import parse_qs, urljoin, urlsplit

from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture


if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable test database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
api = base + '/aivisiory/api/local-reports'
workspace = base + '/aivisiory/analysis-workspace'
target = 'https://large.example/coffee'
marker = 'single-lot-23'
seed = r"""
 $insert=$f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
 foreach(['home','coffee','guides'] as $slug){
     $url='https://large.example/'.$slug;
     $insert->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);
     if($slug==='coffee')$selected=(int)$f->db->lastInsertId();
 }
"""
setup = fixture.replace('// CLI_FIXTURE_SETUP', seed).replace('$sid,$csrf,$f->projects[0]', '$sid,$selected,$f->projects[0]')
setup = setup.replace("foreach(['service_import_sessions','service_runs']",
                      "foreach(['service_import_sessions','service_runs','project_urls']")
labels = {
    'ru': ('Страницы по запросам', 'Совпадения за день', 'Да', 'Нет'),
    'uk': ('Сторінки за запитами', 'Збіги за день', 'Так', 'Ні'),
    'en': ('Pages by query', 'Same-day matches', 'Yes', 'No')
}
queries = {
    'ru': ['кофе в зёрнах', 'арабика', 'кофе для эспрессо', 'кофе из Эфиопии', 'кофе для офиса',
           'кофе без кофеина', 'молотый кофе', 'свежая обжарка', 'кофе для турки', 'кофе оптом', 'редкий сорт'],
    'uk': ['кава в зернах', 'арабіка', 'кава для еспресо', 'кава з Ефіопії', 'кава для офісу',
           'кава без кофеїну', 'мелена кава', 'свіже обсмаження', 'кава для турки', 'кава гуртом', 'рідкісний сорт'],
    'en': ['coffee beans', 'arabica', 'espresso beans', 'Ethiopian coffee', 'office coffee',
           'decaf', 'ground coffee', 'fresh roast', 'Turkish coffee', 'wholesale coffee', 'rare variety']
}
columns = {
    'detail_': ['query', 'url', 'impressions', 'clicks', 'weighted_average_position', 'observed_days',
                'impression_share_percent', 'same_context_overlap'],
    'overlap_': ['query', 'date', 'device', 'country', 'url', 'impressions', 'clicks', 'position']
}


def payload(lang, matches):
    # Ten pairs and one triple in the same daily contexts, or two pages on separate days.
    rows = []
    for i in range(23 if matches else 2):
        query = queries[lang][min(i // 2, 10)]
        url = target if not i else target + '/' + (marker if i == 22 else f'blend-{i+1:02}')
        rows.append(dict(query=query, url=url, date='2026-10-01' if matches or not i else '2026-10-02',
                         device='mobile', country='ukr', clicks=48-i, impressions=900-10*i, position=3+i/4))
    if matches:
        # One extra observation affects the summary but has no same-day overlap.
        rows.append(dict(rows[0], date='2026-10-02', clicks=4, impressions=100, position=8))
    return dict(start='2026-10-01', end='2026-10-02', rows=rows)


def submit(p, data, matches):
    if not p.locator('#service-data').is_visible():
        p.locator('#service-data-label').press('Enter')
    p.fill('#service-data', json.dumps(data, ensure_ascii=False))
    with p.expect_response(lambda r: r.request.method == 'POST' and r.url == api) as req:
        p.click('#service-run')
    response = req.value
    assert response.status == 201, response.status
    assert response.request.headers.get('x-aiv-report-details') == 'compact'
    body = response.json()
    assert body['charged_cents'] == 0 and body['billing_status'] == 'NOT_BILLABLE' and not body['replayed']
    saved = body['saved']
    report = saved['result']
    assert report['status'] == 'PARTIAL' and report['service'] == 'cannibalization'
    assert int(saved['url_id']) == page_id and saved['page_url'] == target
    meta = saved['detail_grid']
    assert meta['key'] == 'query_page_summaries' and meta['count'] == (23 if matches else 2)
    assert meta['overlap_count'] == (23 if matches else 0)
    assert not {'query_page_summaries', 'overlaps'}.intersection(report['detail'])
    assert marker not in response.text()
    assert report['metrics']['overlap_contexts'] == (11 if matches else 0)
    expect(p.locator('#service-form')).to_have_attribute('aria-busy', 'false')
    return body['report_id'], meta


def selection(p):
    expect(p.locator('#selected-url-id')).to_have_value(str(page_id))
    expect(p.locator('#selected-url')).to_have_text(target)
    expect(p.locator('#service-select')).to_have_value('cannibalization')


def urls(grid, expected):
    rows = grid.locator('tbody tr')
    expect(rows).to_have_count(len(expected))
    assert rows.locator('td a[href]').evaluate_all('items=>items.map(a=>a.href)') == expected


def check_panel(p, ident, meta, ordered):
    panel = p.locator('#service-content')
    section = panel.locator('section[data-report-detail]')
    expect(section).to_have_attribute('data-report-detail', str(ident))
    matches = meta['overlap_count'] > 0
    titles = section.locator(':scope > h4')
    grids = [section.locator(f'[data-grid="{prefix}"]') for prefix in columns]
    for i, (prefix, grid) in enumerate(zip(columns, grids)):
        if i and not matches:
            expect(grid).to_have_count(0)
            continue
        expect(grid).to_have_attribute('data-ready', '1')
        expect(titles.nth(i)).to_have_text(labels[lang][i])
        assert grid.locator('thead [data-grid-sort]').evaluate_all('items=>items.map(a=>a.dataset.gridSort)') == columns[prefix]
        expect(grid.locator('th[aria-sort=descending] a[data-grid-sort=impressions]')).to_have_count(1)
        urls(grid, ordered[:20])
    first = grids[0].locator('tbody tr').first.locator('td')
    expect(first.first).to_have_text(queries[lang][0])
    expect(first.nth(5)).to_have_text('2' if matches else '1')
    expect(first.last).to_have_text(labels[lang][2 if matches else 3])
    if matches:
        expect(first.nth(3)).to_have_text('52')
        expect(grids[1].locator('tbody tr').first.locator('td').nth(6)).to_have_text('48')
        advice = panel.locator('a.service-opportunity-link')
        expect(advice).to_have_attribute('href', '#overlap_rows')
        expect(advice).to_contain_text(str(meta['recommendations_count']))
        expect(panel.locator('details.recommendation')).to_have_count(1)
    else:
        expect(panel.locator('a[href="#overlap_rows"]')).to_have_count(0)
    expect(panel.locator('a[data-full-report]')).to_have_attribute('download', f'AIVisiory-report-{ident}.json')
    assert marker not in panel.text_content()
    selection(p)
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    return grids


def full_report(p, ident, meta, ordered):
    url = urljoin(base, p.locator('#service-content a[data-full-report]').get_attribute('href'))
    assert url.split('?')[0] == api and parse_qs(urlsplit(url).query)['report_id'] == [str(ident)]
    response = p.request.get(url, max_redirects=0)
    assert response.ok
    saved = response.json()
    assert int(saved['id']) == ident and int(saved['url_id']) == page_id and 'detail_grid' not in saved
    report = saved['result']
    assert len(report['checks']) == meta['checks_count']
    assert len(report['recommendations']) == meta['recommendations_count']
    detail = report['detail']
    for key, count in [('query_page_summaries', meta['count']), ('overlaps', meta['overlap_count'])]:
        pages = [page for group in detail[key] for page in group['pages']]
        assert len(pages) == count
        assert [row['url'] for row in sorted(pages, key=lambda row: -row['impressions'])] == ordered[:count]
    if meta['overlap_count']:
        page = next(row for group in detail['query_page_summaries'] for row in group['pages'] if row['url'] == target)
        assert page['weighted_average_position'] == 3.5 and page['impressions'] == 1000 and page['observed_days'] == 2
    else:
        assert detail['overlaps'] == [] and detail['query_page_summaries'][0]['same_context_overlap'] is False


def controls(p, grids, ordered):
    # Appending either grid leaves its sibling's page and search results intact.
    for i, (prefix, grid) in enumerate(zip(columns, grids)):
        more = grid.locator('button[data-grid-more]')
        expect(more.locator('span[aria-hidden=true]')).to_have_text('↓')
        with p.expect_response(lambda r: prefix+'fragment=1' in r.url and prefix+'page=2' in r.url) as fragment:
            more.click()
        assert fragment.value.ok and fragment.value.request.method == 'GET'
        assert fragment.value.text().count('data-row-id=') == 3
        urls(grid, ordered)
        expect(more).to_have_count(0)
        urls(grids[1-i], ordered if i else ordered[:20])
    for i, grid in enumerate(grids):
        search = grid.locator('input[type=search]')
        other = grids[1-i]
        untouched = ordered[:20] if i else ordered
        search.fill(marker)
        urls(grid, ordered[-1:])
        urls(other, untouched)
        search.fill(queries[lang][-1])
        urls(grid, ordered[-3:])
        search.fill('no-match-987')
        expect(grid.locator('.aiv-grid-empty')).to_be_visible()
        urls(other, untouched)
        search.fill('')
        urls(grid, ordered[:20])
        for direction, expected in [('ascending', ordered[::-1]), ('descending', ordered)]:
            grid.locator('a[data-grid-sort=impressions]').click()
            expect(grid.locator(f'th[aria-sort={direction}] a[data-grid-sort=impressions]')).to_have_count(1)
            urls(grid, expected[:20])
            urls(other, untouched)
    selection(p)


def capture(p):
    output = os.getenv('AIV_GRID_SCREENSHOTS')
    if not output or lang not in ('ru', 'uk'):
        return
    folder = Path(output)
    folder.mkdir(mode=0o700, parents=True, exist_ok=True)
    p.evaluate("""() => {
        document.activeElement.blur();
        const el = document.querySelector('section[data-report-detail]');
        window.scrollTo({top:el.getBoundingClientRect().top+scrollY-(innerWidth<640?70:50),behavior:'instant'});
    }""")
    p.mouse.move(1, 1)
    p.screenshot(path=str(folder / f'{lang}-overlap.png'), animations='disabled')


with subprocess.Popen([os.environ['PHP_BIN'], '-r', setup], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, page_id, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = browser.new_page()
            p.set_default_timeout(10000)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            errors = []
            p.on('pageerror', lambda e: errors.append(str(e)))
            for lang, width in [('ru', 1440), ('uk', 390), ('en', 320)]:
                p.set_viewport_size(dict(width=width, height=900))
                path = f'{workspace}?lang={lang}&project_id={project}&focus_service=cannibalization&url_id={page_id}'
                for matches in (False, True):
                    assert p.goto(path).ok
                    data = payload(lang, matches)
                    ordered = list(dict.fromkeys(row['url'] for row in data['rows']))
                    ident, meta = submit(p, data, matches)
                    check_panel(p, ident, meta, ordered)
                    saved_link = urljoin(base, p.locator('#service-permalink').get_attribute('href'))
                    assert saved_link.split('?')[0] == workspace
                    opened = p.goto(saved_link)
                    assert opened.ok and marker not in opened.text()
                    grids = check_panel(p, ident, meta, ordered)
                    full_report(p, ident, meta, ordered)
                    if matches:
                        capture(p)
                        controls(p, grids, ordered)
                    assert not errors, errors
                    print('PASS cannibalization', lang, width, 'URL rows', meta['count'], meta['overlap_count'])
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
