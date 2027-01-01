"""Compare P05 immediately after a POST, after repeat, and after opening the saved link."""
from datetime import date, timedelta
from pathlib import Path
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
    compact=payload['saved'].get('detail_grid')
    if compact:
        assert compact==dict(key='alerts',checks_count=22,recommendations_count=22,count=22)
        result=payload['saved']['result']
        assert 'alerts' not in result['detail'] and not result['recommendations'] and not result['checks']
        assert len(saved.value.body())<60000
    ident = payload['report_id']
    assert ident not in ids
    ids.add(ident)
    return ident


def advice(page, lang, report_id, length):
    panel=page.locator('#service-content')
    table=panel.locator('[data-grid="detail_"]')
    expect(table).to_have_attribute('data-ready', '1')
    expect(panel.locator('a.service-opportunity-link')).to_contain_text(str(length))
    expect(panel.locator('details.recommendation')).to_have_count(0)
    rows=table.locator('tbody tr')
    expect(rows).to_have_count(20)
    expected={'ru':'Что проверить','uk':'Що перевірити','en':'What to check'}[lang]
    expect(table.locator('details[data-decline-date]')).to_have_count(20)
    expect(rows.first.locator('.query-advice > summary')).to_have_text(expected)
    check_rows(table,20)
    if os.getenv('AIV_GRID_SCREENSHOTS'):
        table.evaluate("e=>e.scrollIntoView({block:'start'})")
        page.screenshot(path=Path(os.environ['AIV_GRID_SCREENSHOTS']) / f'{lang}-decline.png')
    rows.first.locator('.query-advice > summary').click()
    assert str(report_id) in rows.first.locator('.query-advice a').last.get_attribute('href')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    rows.first.locator('.query-advice > summary').click()


def check_rows(table,expected):
    parsed=table.locator('tbody tr').evaluate_all("""rows=>rows.map(r=>{
       const [a,b,previous,current]=r.cells;
       const rec=r.querySelector('details[data-decline-date]');
       const evidence=JSON.parse(rec.querySelector('pre').textContent).observations;
       return [a.textContent,b.firstChild.nodeValue,Number(previous.textContent),Number(current.textContent),
           rec.dataset.declineDate,evidence,rec.querySelector('strong').textContent];
    })""")
    assert len(parsed)==expected
    for start,end,previous,current,stamp,obs,problem in parsed:
        assert start==obs['previous_date'] and end==stamp==obs['date']
        assert obs['previous']==previous and obs['current']==current
        assert start in problem and end in problem
        assert obs['content_context']['page_url']==page_url and len(obs['declared_source_context_sha256'])==64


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
                width={'ru':1440,'uk':390,'en':320}[lang]
                p.set_viewport_size(dict(width=width,height=920))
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
                draft(p, [v for i in range(22) for v in (100, 1 if i==3 else i+10)])
                for repeat in (False, True):
                    ident = submit(p, expected, repeat)
                    expect(panel.locator('.sustained-decline')).to_have_count(0)
                    expect(panel.locator('[data-report-detail]')).to_have_attribute('data-report-detail', str(ident))
                    expect(grid).to_have_attribute('data-ready', '1')
                    expect(grid.locator('tbody tr')).to_have_count(20)
                    advice(p,lang,ident,22)
                    expect(grid.locator('details[data-decline-date]').first).to_have_attribute('data-decline-date','2026-01-08')
                    search = grid.locator('input[type=search]')
                    expect(search).to_have_value('')
                    search.fill('2026-02-13')
                    expect(grid.locator('tbody tr')).to_have_count(1)
                    check_rows(grid,1)
                    search.fill('no-match')
                    expect(grid.locator('.aiv-grid-empty')).to_be_visible()
                    expect(grid.locator('[data-grid-more]')).to_have_count(0)
                    search.fill('')
                    expect(grid.locator('tbody tr')).to_have_count(20)
                    grid.locator('button[data-grid-more]').click()
                    expect(grid.locator('tbody tr')).to_have_count(22)
                    check_rows(grid,22)
                    assert len(set(grid.locator('tbody tr').all_inner_texts())) == 22
                    grid.locator('[data-grid-sort=current]').click()
                    expect(grid.locator('tbody tr')).to_have_count(20)
                    check_rows(grid,20)
                    raw=p.request.get(f'{base}/aivisiory/api/local-reports?project_id={project}&report_kind=service&report_id={ident}')
                    assert raw.ok
                    original=raw.json()['result']
                    assert len(original['recommendations'])==len(original['checks'])==len(original['detail']['alerts'])==22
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
                    if report==ident:
                        advice(p,lang,ident,22)
                    assert ('100 → 90 → 80 → 70 → 60' in panel.inner_text()) == (report == trend_id)
                print('PASS decline advice',lang,width,'dates and values, sorted and filtered, original JSON and repeat')
                assert count() == len(ids) and not errors, errors
                print('PASS', lang, 'P05 context, repeat, saved report, empty search, 20+2 and no alerts')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30) == 0
