"""Check local imported keyword, backlink and competitor reports without contacting a provider."""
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
target = 'https://large.example/coffee'
seed = r"""
 require_once 'src/ServiceWorkbench/Store.php';
 $insert=$f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
 foreach(['home','coffee','guides'] as $slug){
     $url='https://large.example/'.$slug;
     $insert->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);
     if($slug==='coffee')$selected=(int)$f->db->lastInsertId();
 }
 // A source-only GSC export is not a set of source/target pairs.
 $input=['linking_pages'=>['source_pages'=>23,'source_hosts'=>1,'source_rows'=>23,'dated_sources'=>0,
  'shared_sources'=>0,'top_hosts'=>[['host'=>'summary.example','pages'=>23]]],'_input_origin'=>'USER_IMPORTED'];
 $summary=AIVisiory\ServiceWorkbench\Store::save($f->db,$f->tenant,$f->user,$f->projects[0],
  'backlinks',$input,bin2hex(random_bytes(16)),'ru')['report_id'];
"""
setup = fixture.replace('// CLI_FIXTURE_SETUP', seed).replace('$sid,$csrf,$f->projects[0]',
                                                             '$sid,$selected,$f->projects[0],$summary')
setup = setup.replace("foreach(['service_import_sessions','service_runs']",
                      "foreach(['service_import_sessions','service_runs','project_urls']")
words = {
    'ru': ['кофе в зёрнах', 'кофе оптом', 'кофе для эспрессо', 'арабика', 'кофе из Эфиопии',
           'кофе для офиса', 'купить кофе', 'молотый кофе', 'кофе без кофеина', 'кофе для турки'],
    'uk': ['кава в зернах', 'кава гуртом', 'кава для еспресо', 'арабіка', 'кава з Ефіопії',
           'кава для офісу', 'купити каву', 'мелена кава', 'кава без кофеїну', 'кава для турки'],
    'en': ['coffee beans', 'wholesale coffee', 'espresso beans', 'arabica', 'Ethiopian coffee',
           'office coffee', 'buy coffee', 'ground coffee', 'decaf', 'Turkish coffee']
}
labels = {
    'ru': ('Ключевые фразы', 'Обратные ссылки', 'Коммерческий', 'С текстом', 'Пустой', 'Неизвестно', 'Нет', 'Да'),
    'uk': ('Ключові фрази', 'Зворотні посилання', 'Комерційний', 'З текстом', 'Порожній', 'Невідомо', 'Ні', 'Так'),
    'en': ('Keywords', 'Backlinks', 'Commercial', 'With text', 'Empty', 'Unknown', 'No', 'Yes')
}


def payload(lang, links, count):
    rows = []
    for i in range(1, count + 1):
        term = words[lang][i-1] if i <= 10 else f'coffee collection {i:02}'
        if i == 23:
            term = 'bespoke-mocha-23'
        if links:
            host = ['aroma', 'barista', 'cafe', 'daily', 'espresso', 'food', 'grind', 'house'][i-1] if i <= 8 else f'journal-{i:02}'
            row = dict(source_url=f'https://{host}.example/coffee', target_url=target)
            if i != 3:
                row.update(anchor='' if i == 2 else term, nofollow=(i % 2 == 0))
        else:
            row = dict(keyword=term, volume=7000 - 250*i, difficulty=25+i/10,
                       intent='commercial' if i%2 else 'informational', target_url=target + f'/blend-{i:02}')
        rows.append(row)
    if links:
        return dict(observed_at='2026-10-10T12:00:00Z', target_url=target, rows=rows)
    return dict(start='2026-10-01', end='2026-10-31', rows=rows)


gap_titles = {'ru': 'Пропущенные фразы', 'uk': 'Пропущені фрази', 'en': 'Missing phrases'}


def gap_payload(lang, n):
    # The last term has two sources. Search must include the second URL too.
    phrases = [row['keyword'] for row in payload(lang, False, n)['rows']]
    # The executor breaks ties by normalized term in byte order.
    if n == 23:
        phrases[-1] = 'zz-bespoke-mocha-23'
    common = 'espresso'
    return dict(start='2026-10-01', end='2026-10-31', pages=[
        dict(url=target, keywords=[common]),
        dict(url='https://aroma.example/coffee', keywords=[common, *phrases[:-1]]),
        dict(url='https://barista.example/coffee', keywords=phrases[:-1]),
        dict(url='https://cafe.example/coffee', keywords=phrases[:-1][:10]),
        dict(url='https://roastery.example/coffee', keywords=[common, phrases[-1]]),
        dict(url='https://single-origin.example/mocha', keywords=[phrases[-1]])
    ])


def submit(p, data, compact=True, large=False):
    if not p.locator('#service-data').is_visible():
        p.locator('#service-data-label').press('Enter')
    p.fill('#service-data', json.dumps(data, ensure_ascii=False))
    with p.expect_response(lambda r: r.request.method == 'POST' and r.url == base + '/aivisiory/api/local-reports') as req:
        p.click('#service-run')
    response = req.value
    assert response.status == 201, response.status
    assert response.request.headers.get('x-aiv-report-details') == ('compact' if compact else None)
    body = response.json()
    assert body['charged_cents'] == 0 and body['billing_status'] == 'NOT_BILLABLE' and not body['replayed']
    saved = body['saved']
    assert saved['result']['status'] == 'PARTIAL' and saved['result']['service'] == service
    assert int(saved['url_id']) == page_id and saved['page_url'] == target
    if large:
        assert saved['detail_grid'] == dict(key=key, count=23)
        assert key not in saved['result']['detail']
        if key == 'gap_evidence':
            assert not {'gaps', 'pages'}.intersection(saved['result']['detail'])
        assert all(text not in response.text() for text in markers)
    else:
        assert 'detail_grid' not in saved
    expect(p.locator('#service-form')).to_have_attribute('aria-busy', 'false')
    return body['report_id']


def panel_grid(p, report_id, n):
    panel = p.locator('#service-content')
    section = panel.locator('section[data-report-detail]')
    grid = section.locator('[data-grid="detail_"]')
    expect(grid).to_have_attribute('data-ready', '1')
    expect(section).to_have_attribute('data-report-detail', str(report_id))
    title = gap_titles[lang] if key == 'gap_evidence' else labels[lang][int(links)]
    expect(section.locator(':scope > h4')).to_have_text(title)
    expect(p.locator('#selected-url-id')).to_have_value(str(page_id))
    expect(p.locator('#selected-url')).to_have_text(target)
    expect(p.locator('#service-select')).to_have_value(service)
    rows = grid.locator('tbody tr')
    expect(rows).to_have_count(min(20, n))
    assert grid.locator('thead [data-grid-sort]').evaluate_all('items=>items.map(a=>a.dataset.gridSort)') == columns
    expect(panel.locator('a[data-full-report]')).to_have_attribute('download', f'AIVisiory-report-{report_id}.json')
    if n > 20:
        assert all(text not in panel.text_content() for text in markers)
    detail = panel.locator('details:has(a[data-full-report]) > pre').last
    if detail.count():
        assert key not in json.loads(detail.text_content())
    first = rows.first.locator('td')
    if key == 'gap_evidence':
        expect(first.nth(1)).to_have_text('3')
        expect(first.nth(2)).to_contain_text('60')
        citations = first.nth(3).locator('details')
        citations.locator('summary').click()
        expect(citations.locator('a').first).to_be_visible()
        assert citations.locator('a').evaluate_all('items=>items.map(a=>a.href)') == [
            page['url'] for page in gap_payload(lang, n)['pages'][1:4]]
        citations.locator('summary').click()
    elif links:
        expected = payload(lang, links, n)['rows'][0]
        expect(first.nth(0).locator('a')).to_have_attribute('href', expected['source_url'])
        expect(first.nth(1).locator('a')).to_have_attribute('href', target)
        expect(first.nth(2)).to_have_text(expected['anchor'])
        for i in range(min(n, 3)):
            expect(rows.nth(i).locator('td').nth(3)).to_have_text(labels[lang][3+i])
            expect(rows.nth(i).locator('td').nth(4)).to_have_text(labels[lang][(6, 7, 5)[i]])
    else:
        expected = payload(lang, links, n)['rows'][0]
        expect(first.first).to_have_text(expected['keyword'])
        expect(first.nth(3)).to_have_text(labels[lang][2])
        expect(first.nth(5).locator('a')).to_have_attribute('href', expected['target_url'])
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    return grid


def report_json(p, report_id, n):
    href = p.locator('#service-content a[data-full-report]').get_attribute('href')
    url = urljoin(base, href)
    assert url.split('?')[0] == base + '/aivisiory/api/local-reports'
    assert parse_qs(urlsplit(url).query)['report_id'] == [str(report_id)]
    response = p.request.get(url, max_redirects=0)
    assert response.ok
    report = response.json()
    assert int(report['id']) == report_id and int(report['url_id']) == page_id
    raw = report['result']['detail']
    assert len(raw[key]) == n and 'detail_grid' not in report
    if key == 'gap_evidence':
        pages = {item['url']: [term.lower() for term in item['keywords']] for item in gap_payload(lang, n)['pages']}
        assert raw['pages'] == pages
        assert len(raw['gaps']) == n and set(raw['gaps']) == {row['keyword'] for row in raw[key]}
        for row in raw[key]:
            term = row['keyword']
            assert term not in pages[target]
            urls = [url for url, terms in pages.items() if url != target and term in terms]
            assert row['evidence_urls'] == urls and row['competitor_pages'] == len(urls)
            assert row['competitor_coverage_percent'] == 100 * len(urls) / (len(pages) - 1)
    elif not links:
        assert sum(len(group['keywords']) for group in raw['clusters']) == n
    if n > 20:
        assert all(text in json.dumps(raw[key]) for text in markers)
    return raw[key]


def check_controls(p, grid, full):
    rows = grid.locator('tbody tr')
    more = grid.locator('button[data-grid-more]')
    expect(more.locator('span[aria-hidden=true]')).to_have_text('↓')
    column = {'links': 'source_url', 'keywords': 'volume', 'gap_evidence': 'competitor_pages'}[key]
    direction = 'ascending' if links else 'descending'
    def sorted_ids(field, descending):
        def sort_key(k):
            value = full[k-1][field]
            return value[0] if field == 'evidence_urls' else value
        # Ties keep the original row number even when the sort direction changes.
        return sorted(range(1, len(full)+1), key=sort_key, reverse=descending)
    ordered = sorted_ids(column, direction == 'descending')
    def order(ids):
        expect(rows).to_have_count(len(ids))
        assert rows.evaluate_all('rr=>rr.map(r=>Number(r.dataset.rowId))') == ids
    order(ordered[:20])
    search = grid.locator('input[type=search]')
    for term in markers:
        search.fill(term)
        order(ordered[-1:])
        expect(rows.first).to_contain_text(markers[0])
        search.fill('')
        order(ordered[:20])
    search.fill('no-match-987')
    expect(grid.locator('.aiv-grid-empty')).to_be_visible()
    expect(more).to_have_count(0)
    search.fill('')
    order(ordered[:20])
    with p.expect_response(lambda r: 'detail_fragment=1' in r.url and 'detail_page=2' in r.url) as fragment:
        more.click()
    assert fragment.value.ok and fragment.value.request.method == 'GET'
    assert fragment.value.text().count('data-row-id=') == 3
    order(ordered)
    expect(more).to_have_count(0)
    def sort(field, next_dir):
        grid.locator(f'a[data-grid-sort={field}]').click()
        expect(grid.locator(f'th[aria-sort={next_dir}] a[data-grid-sort={field}]')).to_have_count(1)
        order(sorted_ids(field, next_dir == 'descending')[:20])
    sort(column, 'descending' if links else 'ascending')
    sort(column, direction)
    if key == 'gap_evidence':
        sort('evidence_urls', 'ascending')
        sort('evidence_urls', 'descending')
        sort('competitor_coverage_percent', 'ascending')
    expect(p.locator('#selected-url-id')).to_have_value(str(page_id))


def capture(p):
    output = os.getenv('AIV_GRID_SCREENSHOTS')
    name = {('ru', 'keyword_research'): 'ru-keywords.png', ('uk', 'backlinks'): 'uk-backlinks.png',
            ('ru', 'competitor_analysis'): 'ru-peers.png', ('uk', 'content_gaps'): 'uk-gaps.png'}.get((lang, service))
    if not (output and name):
        return
    folder = Path(output)
    folder.mkdir(mode=0o700, parents=True, exist_ok=True)
    p.evaluate("""() => {
        document.activeElement.blur();
        const el = document.querySelector('section[data-report-detail]');
        window.scrollTo({top:el.getBoundingClientRect().top+scrollY-(innerWidth<640?70:50),behavior:'instant'});
    }""")
    p.mouse.move(1, 1)
    p.screenshot(path=str(folder / name), animations='disabled')


with subprocess.Popen([os.environ['PHP_BIN'], '-r', setup], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, page_id, project, summary = json.loads(proc.stdout.readline())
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
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                for service in ('keyword_research', 'keyword_recommendations', 'backlinks',
                                'content_gaps', 'competitor_analysis'):
                    links = service == 'backlinks'
                    if service in ('content_gaps', 'competitor_analysis'):
                        key = 'gap_evidence'
                        columns = ['keyword', 'competitor_pages', 'competitor_coverage_percent', 'evidence_urls']
                        markers = ('zz-bespoke-mocha-23', 'single-origin.example/mocha')
                        samples = [gap_payload(lang, n) for n in (3, 23)]
                    else:
                        key = 'links' if links else 'keywords'
                        columns = (['source_url', 'target_url', 'anchor', 'anchor_status', 'nofollow'] if links else
                                   ['keyword', 'volume', 'difficulty', 'intent', 'cluster', 'target_url'])
                        markers = ('bespoke-mocha-23', 'journal-23.example' if links else 'blend-23')
                        samples = [payload(lang, links, n) for n in (3, 23)]
                    form = path + f'&focus_service={service}&url_id={page_id}'
                    assert p.goto(form).ok
                    if service == 'keyword_recommendations':
                        p.select_option('#service-input-branch', '1')
                    small = submit(p, samples[0])
                    panel_grid(p, small, 3)
                    report_json(p, small, 3)
                    ident = submit(p, samples[1], large=True)
                    panel_grid(p, ident, 23)
                    saved_link = urljoin(base, p.locator('#service-permalink').get_attribute('href'))
                    assert saved_link.split('?')[0] == base + '/aivisiory/analysis-workspace'
                    opened = p.goto(saved_link)
                    assert opened.ok and all(text not in opened.text() for text in markers)
                    grid = panel_grid(p, ident, 23)
                    capture(p)
                    check_controls(p, grid, report_json(p, ident, 23))
                    assert not errors, errors
                    print('PASS', service, lang, width, '3/23, privacy, JSON, selection, search, 20+3, sort')
                    if service == 'keyword_recommendations' and lang == 'ru':
                        assert p.goto(form).ok
                        topic = submit(p, dict(url=target, topic='кофе в зёрнах'), compact=False)
                        assert not p.locator('#service-content [data-grid="detail_"]').count()
                        assert p.goto(path + '&service_report_id=' + str(topic)).ok
                        assert not p.locator('#service-content [data-grid="detail_"]').count()
            assert p.goto(path + '&service_report_id=' + str(summary)).ok
            assert not p.locator('#service-content [data-grid="detail_"]').count()
            expect(p.locator('#service-content')).to_contain_text('summary.example')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
