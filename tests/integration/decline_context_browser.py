"""Compare P05 immediately after a POST, after repeat, and after opening the saved link."""
from datetime import date, timedelta
import json
import os
import subprocess
from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable database required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
copies = {
    'ru': ['Контент', 'Метрика: Клики', 'Единица: количество', 'Часовой пояс', 'Период: полный день',
           'Источник заявлен пользователем; подлинность не проверена.'],
    'uk': ['Контент', 'Метрика: Кліки', 'Одиниця: кількість', 'Часовий пояс', 'Період: повний день',
           'Джерело заявлене користувачем; справжність не перевірено.'],
    'en': ['Content', 'Metric: Clicks', 'Unit: count', 'Timezone', 'Period: complete day',
           'User-declared source; authenticity is unverified.']
}
page_url = 'https://large.example/a?p=1&q=2'
zone = 'Europe/Kyiv'


def context(page, expected):
    # Inspect top-level visible text only. The raw JSON and recommendation copy must
    # not make an incomplete presentation look successful.
    lines = page.locator('#service-content > p:visible').all_inner_texts()
    for label in expected:
        assert lines.count(label) == 1, (label, lines)
    index = lines.index(expected[0])
    assert lines[index:index + len(expected)] == expected


def draft(page, values):
    history = [{'date': (date(2026, 1, 1) + timedelta(days=i)).isoformat(), 'value': v}
               for i, v in enumerate(values)]
    data = dict(history=history, _source_context=dict(sampled=False),
                content_context=dict(page_url=page_url, metric='clicks', unit='count', timezone=zone,
                                     period='day', complete=True, source='USER_DECLARED'))
    if not page.locator('#service-data').is_visible():
        page.locator('#service-data-label').press('Enter')
    page.fill('#service-data', json.dumps(data))


def submit(page, expected, repeat=False):
    with page.expect_response(lambda r: r.request.method == 'POST' and '/api/local-reports' in r.url) as saved:
        page.click('#service-repeat' if repeat else '#service-run')
    assert saved.value.status == 201, saved.value.status
    payload = saved.value.json()
    expect(page.locator('#service-form')).to_have_attribute('aria-busy', 'false')
    assert payload['saved']['presentation']['decline_context_lines'] == expected
    context(page, expected)
    expect(page.locator('#service-content > .decline-source-warning')).to_have_text(expected[-1])
    ident = payload['report_id']
    assert ident not in ids
    ids.add(ident)
    return ident


def count():
    proc.stdin.write('count\n')
    proc.stdin.flush()
    return json.loads(proc.stdout.readline())[2]


with subprocess.Popen([os.environ['PHP_BIN'], '-r', fixture], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    try:
        sid, _, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser = pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p = browser.new_page()
            p.set_default_timeout(10000)
            errors, ids = [], set()
            p.on('pageerror', lambda e: errors.append(str(e)))
            p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            p.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            panel = p.locator('#service-content')
            grid = panel.locator('[data-grid="detail_"]')
            for lang, labels in copies.items():
                expected = list(labels)
                expected[0] += ': ' + page_url
                expected[3] += ': ' + zone
                url = f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}'
                assert p.goto(url + '&focus_service=decline_detection').ok
                expect(grid).to_have_count(0)
                assert expected[0] not in panel.inner_text()
                p.locator('#service-profile-fields select').first.select_option('1')
                # A five-day decline with no individual alerts still needs source context.
                draft(p, [100, 90, 80, 70, 60])
                for repeat in (False, True):
                    trend_id = submit(p, expected, repeat)
                    expect(panel.locator('.sustained-decline')).to_contain_text('100 → 90 → 80 → 70 → 60')
                    expect(grid).to_have_count(0)
                # Force the asynchronous table path, including an empty search.
                draft(p, [100, 5] * 22)
                for repeat in (False, True):
                    ident = submit(p, expected, repeat)
                    expect(panel.locator('.sustained-decline')).to_have_count(0)
                    expect(panel.locator('[data-report-detail]')).to_have_attribute('data-report-detail', str(ident))
                    expect(grid).to_have_attribute('data-ready', '1')
                    expect(grid.locator('tbody tr')).to_have_count(20)
                    search = grid.locator('input[type=search]')
                    expect(search).to_have_value('')
                    search.fill('no-match')
                    expect(grid.locator('.aiv-grid-empty')).to_be_visible()
                    expect(grid.locator('[data-grid-more]')).to_have_count(0)
                    search.fill('')
                    expect(grid.locator('tbody tr')).to_have_count(20)
                    grid.locator('button[data-grid-more]').click()
                    expect(grid.locator('tbody tr')).to_have_count(22)
                    assert len(set(grid.locator('tbody tr').all_inner_texts())) == 22
                # A later series without a signal must not inherit the previous grid.
                draft(p, [100, 100, 100, 100, 100])
                flat_id = submit(p, expected)
                expect(panel.locator('.sustained-decline')).to_have_count(0)
                expect(grid).to_have_count(0)
                assert count() == len(ids)
                for report in (trend_id, ident, flat_id):
                    assert p.goto(url + '&service_report_id=' + str(report)).ok
                    context(p, expected)
                    expect(grid).to_have_count(int(report == ident))
                    assert ('100 → 90 → 80 → 70 → 60' in panel.inner_text()) == (report == trend_id)
                assert count() == len(ids) and not errors, errors
                print('PASS', lang, 'P05 context, repeat, saved report, empty search, 20+2 and no alerts')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
