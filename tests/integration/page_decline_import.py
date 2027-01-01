"""Authenticated ZIP upload -> opt-in P05 -> linked SQL report. Only loopback and a disposable DB."""
import io
import json
import os
import subprocess
import zipfile
from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
target = 'https://large.example/Tea'
setup = r"""
require_once 'src/Dashboard/UrlIntake.php';
\AIVisiory\Dashboard\UrlIntake::store($f->db,$f->tenant,$f->user,$f->projects[0],['https://large.example/Tea']);
"""
cleanup = """
$f->db->prepare("DELETE FROM project_urls WHERE tenant_id=? AND project_id=?")->execute([$f->tenant,$f->projects[0]]);
$f->cleanup();
"""
script = fixture.replace('// CLI_FIXTURE_SETUP', setup).replace('$f->cleanup();', cleanup)


def export(exact=True):
    archive = io.BytesIO()
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED) as z:
        days = ''.join(f'2026-01-{d:02d},{n},200,{n//2}%,2\n' for d, n in enumerate([100, 90, 80, 70, 60], 1))
        queries = ''.join(f'keyword-{i:03d},{i},30,{i*100/30:.2f}%,2\n' for i in range(1, 24))
        for title, rows in [('Date', days), ('Top queries', queries), ('Top pages', f'{target},400,1000,40%,2\n')]:
            z.writestr(title + '.csv', title + ',Clicks,Impressions,CTR,Position\n' + rows)
        z.writestr('Filters.csv', 'Filter,Value\nSearch type,Web\n' + (f'Page,{target}\n' if exact else ''))
    return dict(name='Search.zip', mimeType='application/zip', buffer=archive.getvalue())


def count():
    proc.stdin.write('count\n')
    proc.stdin.flush()
    return json.loads(proc.stdout.readline())[2]


def submit(expected_status, confirmed):
    responses = []
    def capture(response):
        responses.append(response)
    ctx.on('response', capture)
    with ctx.expect_page() as popup:
        form.locator('button[type=submit]').click()
    result = popup.value
    result.wait_for_load_state()
    ctx.remove_listener('response', capture)
    statuses = [r.status for r in responses if 'export_preview=1' in r.url]
    assert statuses == [expected_status], (statuses, result.locator('body').inner_text()[:360])
    saved = result.locator('#search-history')
    expect(saved).to_have_count(int(expected_status == 200))
    expect(saved.locator('[data-confirmed-page-days="5"]')).to_have_count(int(confirmed))
    urls = saved.locator('a[data-check]').evaluate_all('links=>Object.fromEntries(links.map(a=>[a.dataset.check,a.href]))')
    if expected_status == 422:
        expect(result.locator('[role=alert]').first).to_be_visible()
        assert not urls
    else:
        assert set(urls) == ({'gsc', 'gsc_queries', 'decline_detection'} if confirmed else {'gsc', 'gsc_queries'})
    result.close()
    return urls


with subprocess.Popen([os.environ['PHP_BIN'], '-r', script], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, csrf, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            ctx = browser.new_context()
            ctx.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            ctx.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            errors = []
            p = ctx.new_page()
            p.on('pageerror', lambda err: errors.append(str(err)))
            p.set_default_timeout(8000)
            for lang, width, title in [('ru', 1366, 'Проверить снижение'), ('uk', 390, 'Перевірити спад'),
                                       ('en', 320, 'Check one page')]:
                p.set_viewport_size(dict(width=width, height=860))
                before = count()
                path = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(path + '#standard-google-export').ok
                form = p.locator('#standard-google-export form')
                save = form.locator('[name=save_search]')
                upload = form.locator('[name=gsc]')
                opt = form.locator('[name=confirm_page_days]')
                expect(opt).to_be_hidden()
                save.check()
                expect(opt).not_to_be_checked()
                expect(form.locator('#confirm-page-days label')).to_contain_text(title)
                upload.set_input_files(export(False))
                opt.check()
                submit(422, False)
                assert count() == before
                upload.set_input_files(export())
                expect(opt).not_to_be_checked()
                opt.check()
                save.uncheck()
                save.check()
                expect(opt).not_to_be_checked()
                previous = submit(200, False)
                assert count() == before + 2
                opt.check()
                urls = submit(200, True)
                assert all(urls[k] == v for k, v in previous.items())
                assert submit(200, True) == urls and count() == before + 3
                assert p.goto(urls['decline_detection']).ok
                panel = p.locator('#service-content')
                for value in (target, 'America/Los_Angeles', '100 → 90 → 80 → 70 → 60'):
                    expect(panel).to_contain_text(value)
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                assert p.goto(urls['gsc']).ok
                grid = p.locator('[data-grid="detail_"]')
                expect(grid.locator('tbody tr')).to_have_count(5)
                expect(grid.locator('tbody tr').first).to_contain_text('2026-01-05')
                expect(grid.locator('[data-grid-sort=query]')).to_have_count(0)
                assert p.goto(urls['gsc_queries']).ok
                expect(grid).to_have_attribute('data-ready', '1')
                expect(grid.locator('[data-grid-sort=date]')).to_have_count(0)
                expect(grid.locator('tbody tr')).to_have_count(20)
                assert 'keyword-023' not in ''.join(p.locator('#service-content pre').all_text_contents())
                report = p.locator('#service-content a[data-full-report]')
                expect(report).to_have_count(1)
                raw = ctx.request.get(base + report.get_attribute('href'))
                assert raw.ok and len(raw.json()['result']['detail']['rows']) == 23
                grid.locator('[data-grid-more]').click()
                expect(grid.locator('tbody tr')).to_have_count(23)
                assert len(set(grid.locator('tbody tr').all_inner_texts())) == 23
                grid.locator('input[type=search]').fill('keyword-023')
                expect(grid.locator('tbody tr')).to_have_count(1)
                expect(grid.locator('tbody tr')).to_contain_text('76.67%' if lang == 'en' else '76,67%')
                with p.expect_response(lambda res: 'detail_q=76.67%25' in res.url) as filtered:
                    grid.locator('input[type=search]').fill('76.67%')
                assert filtered.value.ok
                expect(grid.locator('tbody tr')).to_have_count(1)
                grid.locator('input[type=search]').fill('')
                expect(grid.locator('tbody tr')).to_have_count(20)
                grid.locator('[data-grid-sort=clicks]').click()
                expect(grid.locator('th[aria-sort=ascending] [data-grid-sort=clicks]')).to_have_count(1)
                expect(grid.locator('tbody tr').first).to_contain_text('keyword-001')
                grid.locator('[data-grid-sort=clicks]').click()
                expect(grid.locator('th[aria-sort=descending] [data-grid-sort=clicks]')).to_have_count(1)
                expect(grid.locator('tbody tr').first).to_contain_text('keyword-023')
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                assert not errors, errors
                print('PASS', lang, width, 'exact page ZIP, denied project totals, consent reset, replay, P05 URL and timezone, GSC 20+3')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
