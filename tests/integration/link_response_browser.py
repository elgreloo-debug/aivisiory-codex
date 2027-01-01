"""Saved page, supplied HTML and HTTP data only. Requests outside the local workspace are blocked."""
import json
import os
from pathlib import Path
import subprocess
from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
setup = fixture.replace('// CLI_FIXTURE_SETUP', r"""
 $page='https://large.example/catalogue';
 $f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
   ->execute([$f->tenant,$f->projects[0],$page,hash('sha256',$page,true)]);
 $pageId=(int)$f->db->lastInsertId();
""").replace('$sid,$csrf,$f->projects[0]', '$sid,$pageId,$f->projects[0]').replace(
    "foreach(['service_import_sessions','service_runs']", "foreach(['service_import_sessions','service_runs','project_urls']")
samples = []
anchors = ''
for i in range(43):
    url = 'https://large.example/catalogue/' + ('brake-discs' if i == 41 else 'products-' + str(i).zfill(2))
    anchors += f'<a href="{url}">Catalogue</a>' * (7 if i == 41 else 1)
    samples.append(dict(url=url, status={0: 200, 1: 403, 2: 503, 41: 410}.get(i, 404),
                        observed_at=f'2026-12-15T09:11:{i:02d}Z'))
document = ('<html><head><title>Catalogue</title></head><body><h1>Catalogue</h1>'
            + anchors + '</body></html>')

with subprocess.Popen([os.environ['PHP_BIN'], '-r', setup], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, url_id, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = browser.new_page()
            p.set_default_timeout(8000)
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            errors = []
            p.on('pageerror', lambda err: errors.append(str(err)))
            panel = p.locator('#service-content')
            grid = panel.locator('[data-grid="detail_"]')
            rows = grid.locator('tbody tr')
            for lang, width, label, restricted in [('ru', 1440, 'Что исправить', 'Доступ ограничен'),
                                                    ('uk', 390, 'Що виправити', 'Доступ обмежено'),
                                                    ('en', 320, 'What to fix', 'Restricted access')]:
                p.set_viewport_size(dict(width=width, height=920))
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&url_id={url_id}'
                assert p.goto(path + '&focus_service=broken_links').ok
                expect(p.locator('#selected-url-id')).to_have_value(str(url_id))
                p.locator('#service-form').evaluate("""el=>{
                   for(let d=el.closest('details');d;d=d.parentElement?.closest('details'))d.open=true;
                }""")
                if not p.locator('#service-data').is_visible():
                    p.locator('#service-data-label').press('Enter')
                p.fill('#service-data', json.dumps(dict(link_responses=samples)))
                p.fill('#service-html', document)
                with p.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as req:
                    p.click('#service-run')
                response = req.value
                assert response.status == 201, (response.status, response.text()[:122])
                body = response.json()
                assert body['charged_cents'] == 0 and body['saved']['detail_grid']['count'] == 43
                assert len(response.body()) < 75000 and 'products-18' not in response.text()
                ident = body['report_id']
                for mode in ('immediate', 'saved'):
                    if mode == 'saved':
                        opened = p.goto(path + f'&service_report_id={ident}')
                        assert opened.ok and 'products-38' not in opened.text()
                    expect(grid).to_have_attribute('data-ready', '1')
                    expect(rows).to_have_count(20)
                    expect(panel.locator('a.service-opportunity-link')).to_contain_text('40')
                    expect(rows.first).to_contain_text('brake-discs')
                    advice = rows.first.locator('.query-advice')
                    expect(advice.locator('summary').first).to_have_text(label)
                    first = json.loads(advice.locator('pre').first.text_content())['observations']
                    assert first['url'] == samples[41]['url'] and first['link_occurrences'] == 7
                    assert grid.locator('[data-grid-sort]').count() == 7
                    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
                    if mode == 'saved' and os.getenv('AIV_GRID_SCREENSHOTS'):
                        folder = Path(os.environ['AIV_GRID_SCREENSHOTS'])
                        folder.mkdir(parents=True, exist_ok=True)
                        grid.scroll_into_view_if_needed()
                        p.evaluate("document.querySelector('[data-grid=detail_]').scrollIntoView()")
                        p.screenshot(path=str(folder / (lang + '-http.png')))
                    grid.locator('button[data-grid-more]').click()
                    expect(rows).to_have_count(40)
                    grid.locator('button[data-grid-more]').click()
                    expect(rows).to_have_count(43)
                    assert len(set(rows.evaluate_all('rs=>rs.map(r=>r.dataset.rowId)'))) == 43
                    expect(grid.locator('.query-advice')).to_have_count(40)
                    search = grid.locator('input[type=search]')
                    search.fill(restricted)
                    expect(rows).to_have_count(1)
                    expect(rows.first).to_contain_text('403')
                    expect(grid.locator('.query-advice')).to_have_count(0)
                    search.fill('products-42')
                    expect(rows.first).to_contain_text('products-42')
                    expect(grid.locator('.query-advice')).to_have_count(1)
                    search.fill('')
                    expect(rows).to_have_count(20)
                    grid.locator('[data-grid-sort=status]').click()
                    expect(rows.first.locator('td').nth(1)).to_have_text('200')
                    grid.locator('[data-grid-sort=status]').click()
                    expect(rows.first.locator('td').nth(1)).to_have_text('503')
                    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
                raw = p.request.get(base+f'/aivisiory/api/local-reports?project_id={project}&report_kind=service&report_id={ident}&lang={lang}')
                assert raw.ok
                report = raw.json()['result']
                assert len(report['detail']['link_response_analysis']['observations']) == 43
                assert len(report['recommendations']) == 40 and not errors
                print(f'PASS HTTP links {lang} {width}, inline and saved, 20+20+3, 40 repairs, sort, filter, JSON')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
