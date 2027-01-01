"""Exercise the imported AI sample on a selected page, with the local app as the only origin."""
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
entity = 'Cedar Coffee'
page_url = 'https://large.example/coffee'
private = ('synthetic-private-question-', 'synthetic-private-answer-')


def sample(i):
    providers = [('Atlas AI', 'Atlas 3.2'), ('Meridian', 'Meridian Lite'), ('Aurora', 'Aurora Pro')]
    provider, model = ('Northstar Lab', 'Polar Mini') if i == 1 else providers[i % 3]
    links = [f'https://large.example/coffee/guide-{i:02}', f'https://catalog.example/coffee/{i:02}']
    return dict(provider=provider, model=model, observed_at=f'2026-10-{i:02}T12:34:56Z',
                prompt=private[0] + str(i), answer=private[1] + str(i) + (' Cedar Coffee.' if i % 2 else ''),
                citations=links if i % 2 else [])


def privacy(text):
    assert all(marker not in text for marker in private)


def sample_large(i):
    row = sample(i)
    row['observed_at'] = f'2026-10-01T12:{i//60:02}:{i%60:02}Z'
    row['citations'] = [f'https://d{j}.example/item-{i:03}-{j:02}-' + 'x'*96 for j in range(50)]
    return row


def create(p, n):
    if not p.locator('#service-data').is_visible():
        p.locator('#service-data-label').press('Enter')
    make = sample_large if n == 100 else sample
    p.fill('#service-data', json.dumps(dict(entity=entity, responses=[make(i) for i in range(1, n+1)])))
    with p.expect_response(lambda r: r.request.method == 'POST' and r.url == base + '/aivisiory/api/local-reports') as req:
        p.click('#service-run')
    response = req.value
    assert response.status == 201, response.status
    assert response.request.headers.get('x-aiv-report-details') == 'compact'
    privacy(response.text())
    body = response.json()
    assert body['charged_cents'] == 0 and body['billing_status'] == 'NOT_BILLABLE' and not body['replayed']
    saved = body['saved']
    assert saved['result']['source'] == 'USER_IMPORTED_AI_OBSERVATIONS'
    assert saved['result']['status'] == 'PARTIAL'
    assert int(saved['url_id']) == page_id and saved['page_url'] == page_url
    metrics = saved['result']['metrics']
    assert metrics['observations'] == n and metrics['entity_matches'] == (n+1)//2
    assert metrics['listed_citations'] == (5000 if n == 100 else 2*((n+1)//2))
    if n > 20:
        assert saved['detail_grid'] == dict(key='observations', count=n)
        assert 'observations' not in saved['result']['detail'] and 'Northstar Lab' not in response.text()
    expect(p.locator('#service-form')).to_have_attribute('aria-busy', 'false')
    return body['report_id']


def check_panel(p, ident, n):
    panel = p.locator('#service-content')
    section = panel.locator('[data-report-detail]')
    grid = section.locator('[data-grid="detail_"]')
    expect(grid).to_have_attribute('data-ready', '1')
    expect(section).to_have_attribute('data-report-detail', str(ident))
    expect(section.locator(':scope > h4')).to_have_text(title)
    expect(section.locator(':scope > p.muted')).to_contain_text(entity)
    expect(p.locator('#selected-url-id')).to_have_value(str(page_id))
    expect(p.locator('#selected-url')).to_have_text(page_url)
    expect(p.locator('#service-select')).to_have_value('ai_mentions')
    expect(grid.locator('tbody tr')).to_have_count(min(20, n))
    latest = grid.locator('tbody tr').first
    expect(latest.locator('time')).to_have_attribute('datetime', sample(n)['observed_at'])
    expect(latest.locator('time')).to_have_text(f'2026-10-{n:02} 12:34:56 UTC')
    expect(latest.locator('td').nth(3)).to_have_text(yes)
    expect(latest.locator('details.ai-citations > summary')).to_have_text('2 URL')
    expect(grid.locator('th[aria-sort="descending"] [data-grid-sort=observed_at]')).to_have_count(1)
    expect(panel.locator('a[data-full-report]')).to_have_attribute('download', f'AIVisiory-report-{ident}.json')
    # No old five-response preview or raw source texts alongside the paginated table.
    assert not panel.locator('.supplemental-evidence').filter(has_text='Northstar Lab').count()
    if n > 20:
        assert 'Northstar Lab' not in panel.text_content()
    privacy(panel.text_content())
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    return grid


def verify_json(p, ident):
    link = p.locator('#service-content a[data-full-report]').get_attribute('href')
    assert urljoin(base, link).split('?')[0] == base + '/aivisiory/api/local-reports'
    assert parse_qs(urlsplit(link).query)['report_id'] == [str(ident)]
    response = p.request.get(urljoin(base, link), max_redirects=0)
    assert response.ok
    privacy(response.text())
    raw = response.json()
    assert int(raw['id']) == ident and int(raw['url_id']) == page_id
    observations = raw['result']['detail']['observations']
    assert len(observations) == 23 and 'detail_grid' not in raw
    for i, row in enumerate(observations, 1):
        expected = sample(i)
        assert all(row[k] == expected[k] for k in ('provider', 'model', 'observed_at', 'citations'))
        assert row['entity_text_match'] is bool(i % 2)
        assert 'prompt' not in row and 'answer' not in row
        assert len(row['prompt_sha256']) == len(row['answer_sha256']) == 64


def verify_grid(p, grid):
    rows = grid.locator('tbody tr')
    more = grid.locator('button[data-grid-more]')
    expect(more.locator('span[aria-hidden=true]')).to_have_text('↓')
    expect(rows.nth(1).locator('td').nth(3)).to_have_text(no)
    expect(rows.nth(1).locator('td').nth(4)).to_have_text('0')
    first = rows.first.locator('details.ai-citations')
    first.locator('summary').click()
    expect(first.locator('ul a')).to_have_count(2)
    assert first.locator('ul a').evaluate_all('items=>items.map(a=>a.href)') == sample(23)['citations']
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    first.locator('summary').click()
    if lang in ('ru', 'uk') and os.getenv('AIV_GRID_SCREENSHOTS'):
        folder = Path(os.environ['AIV_GRID_SCREENSHOTS'])
        folder.mkdir(mode=0o700, parents=True, exist_ok=True)
        p.evaluate("""() => {
            document.activeElement.blur();
            const el = document.querySelector('section[data-report-detail]');
            window.scrollTo({top:el.getBoundingClientRect().top+scrollY-(innerWidth<640?70:50),behavior:'instant'});
        }""")
        p.mouse.move(1, 1)
        p.screenshot(path=str(folder / (lang + '-mentions.png')), animations='disabled')
    search = grid.locator('input[type=search]')
    for term in ('Northstar Lab', 'Polar Mini', 'https://large.example/coffee/guide-01'):
        search.fill(term)
        expect(rows).to_have_count(1)
        expect(rows.first).to_have_attribute('data-row-id', '1')
        expect(rows.first).to_contain_text('Northstar Lab')
        search.fill('')
        expect(rows).to_have_count(20)
    search.fill(yes)
    expect(rows).to_have_count(12)
    assert rows.locator('td:nth-child(4)').all_inner_texts() == [yes] * 12
    search.fill('unknown-model')
    expect(grid.locator('.aiv-grid-empty')).to_be_visible()
    search.fill('')
    expect(rows).to_have_count(20)
    with p.expect_response(lambda r: 'detail_fragment=1' in r.url and 'detail_page=2' in r.url) as fragment:
        more.click()
    assert fragment.value.ok and fragment.value.request.method == 'GET'
    privacy(fragment.value.text())
    expect(rows).to_have_count(23)
    expect(more).to_have_count(0)
    assert rows.evaluate_all('rr=>rr.map(r=>Number(r.dataset.rowId))') == list(range(23, 0, -1))
    for direction, ident in [('ascending', 1), ('descending', 23)]:
        grid.locator('a[data-grid-sort=observed_at]').click()
        expect(grid.locator(f'th[aria-sort="{direction}"] a[data-grid-sort=observed_at]')).to_have_count(1)
        expect(rows).to_have_count(20)
        expect(rows.first.locator('time')).to_have_attribute('datetime', sample(ident)['observed_at'])


locales = [('ru', 1440, 'Упоминания в ответах ИИ', 'Да', 'Нет'),
           ('uk', 390, 'Згадки у відповідях ШІ', 'Так', 'Ні'),
           ('en', 320, 'Mentions in AI responses', 'Yes', 'No')]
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
            for lang, width, title, yes, no in locales:
                p.set_viewport_size(dict(width=width, height=900))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path + f'&focus_service=ai_mentions&url_id={page_id}').ok
                ident = create(p, 23)
                check_panel(p, ident, 23)
                saved_link = p.locator('#service-permalink').get_attribute('href')
                assert urljoin(base, saved_link).split('?')[0] == base + '/aivisiory/analysis-workspace'
                opened = p.goto(urljoin(base, saved_link))
                assert opened.ok and 'Northstar Lab' not in opened.text()
                privacy(opened.text())
                grid = check_panel(p, ident, 23)
                verify_json(p, ident)
                verify_grid(p, grid)
                expect(p.locator('#selected-url-id')).to_have_value(str(page_id))
                small = create(p, 1)
                assert small != ident
                check_panel(p, small, 1)
                assert not errors, errors
                print('PASS ai_mentions', lang, width, 'compact POST, saved URL, 20+3, original JSON, UTC, citations, small sample')
            with p.expect_response(lambda r: 'detail_only=1' in r.url) as large_grid:
                large_id = create(p, 100)
            batch = large_grid.value
            assert batch.ok and batch.text().count('data-row-id=') == 20
            assert 'item-001-49-' not in batch.text() and 'item-100-49-' in batch.text()
            link = p.locator('#service-content a[data-full-report]').get_attribute('href')
            assert parse_qs(urlsplit(link).query)['report_id'] == [str(large_id)]
            csv = p.request.get(urljoin(base, link) + '&format=csv', max_redirects=0)
            assert csv.ok and 'text/csv' in csv.headers['content-type']
            body = csv.text()
            privacy(body)
            assert body.count('.citations.') == body.count('.citation_hosts.') == 5000
            assert 'item-100-49-' in body
            search = p.locator('#service-content [data-grid="detail_"] input[type=search]')
            search.fill('item-001-49-')
            rows = p.locator('#service-content [data-grid="detail_"] tbody tr')
            expect(rows).to_have_count(1)
            expect(rows.first).to_have_attribute('data-row-id', '1')
            assert not errors, errors
            print('PASS 100 responses, 5000 links, MySQL search, 20 visible, full CSV')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
