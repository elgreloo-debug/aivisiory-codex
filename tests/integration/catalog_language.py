"""Смена языка клавиатурой на сохранённых отчётах в локальном кабинете."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import sync_playwright, expect

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Disposable environment required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
engine = os.environ['UI_ENGINE']
assert engine in ('chromium', 'webkit', 'firefox')


def check_language(page, project, record, lang):
    rid = str(record['id'])
    locale = 'ua' if lang == 'uk' else lang
    menu = page.locator('.av-language')
    menu.locator('summary').press('Enter')
    choice = menu.locator(f'a[lang="{lang}"]')
    expect(choice).to_be_visible()
    with page.expect_navigation(wait_until='domcontentloaded') as navigation:
        choice.press('Enter')
    assert navigation.value.status == 200
    expect(page.locator('html')).to_have_attribute('lang', lang)
    expect(menu.locator('a[aria-current="page"]')).to_have_attribute('lang', lang)
    expect(page.locator('#project-selector')).to_have_value(str(project))
    block = page.locator('#service-content')
    expect(block.locator('h3').first).to_contain_text(f'#{rid} · ' + record[locale])
    expect(block.locator(':scope > p').first).to_have_text(record['status'][locale])
    for kind in ('page', 'permalink', 'pdf', 'csv'):
        href = page.url if kind == 'page' else page.locator('#service-' + kind).evaluate('a=>a.href')
        assert href.startswith(base + '/aivisiory/')
        params = parse_qs(urlsplit(href).query)
        assert params['project_id'] == [str(project)]
        if kind in ('pdf', 'csv'):
            assert params['report_id'] == [rid] and params['format'] == [kind]
        else:
            assert params['service_report_id'] == [rid]
        if kind != 'csv':
            assert params['lang'] in ([locale], [lang]), (kind, lang)


def consume_expected_navigation_cancellations(errors, failed_requests):
    """WebKit can report the pagehide-aborted, read-only URL list as pageerror."""
    removed_errors = set()
    removed_requests = set()
    for error_index, error in enumerate(errors):
        if '/aivisiory/url-intake' not in error or 'access control checks' not in error:
            continue
        removed_errors.add(error_index)
        for request_index, (method, url, failure) in enumerate(failed_requests):
            if (request_index not in removed_requests and method == 'POST'
                    and '/aivisiory/url-intake' in url and 'cancel' in str(failure).lower()):
                removed_requests.add(request_index)
                break
    if removed_errors:
        errors[:] = [error for i, error in enumerate(errors) if i not in removed_errors]
        failed_requests[:] = [request for i, request in enumerate(failed_requests) if i not in removed_requests]
        print('EXPECTED_NAVIGATION_CANCEL', len(removed_errors), flush=True)


with subprocess.Popen([os.environ['PHP_BIN'], '-d', 'display_errors=stderr', 'tests/integration/catalog_saved.php', 'demo'],
                      stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as fixture:
    try:
        (sid, _), project, reports = json.loads(fixture.stdout.readline())
        assert len(reports) == 35
        selected = os.environ.get('CATALOG_LANGUAGE_SERVICES', '').strip()
        if selected.lower() == 'all':
            selected = ''
        if selected:
            names = [name.strip() for name in selected.split(',') if name.strip()]
            assert names and len(names) == len(set(names)) and set(names) <= set(reports)
            reports = {name: reports[name] for name in names}
        with sync_playwright() as pw:
            options = {'executable_path': os.environ['CHROME_BIN']} if engine == 'chromium' else {}
            browser = getattr(pw, engine).launch(**options)
            page = browser.new_page(viewport={'width': 360, 'height': 800})
            page.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
            page.context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
            page.set_default_timeout(10000)
            errors = []
            failed_requests = []
            page.on('pageerror', lambda err: errors.append(str(err)))
            page.on('requestfailed', lambda request: failed_requests.append(
                (request.method, request.url, request.failure)))
            for index, (service, record) in enumerate(reports.items(), 1):
                url = f"{base}/aivisiory/analysis-workspace?project_id={project}&lang=en&service_report_id={record['id']}"
                assert page.goto(url + '#service-content').ok
                for language in ('ru', 'uk', 'en'):
                    check_language(page, project, record, language)
                    page.wait_for_timeout(100)
                    consume_expected_navigation_cancellations(errors, failed_requests)
                    if errors:
                        print('PAGE_ERRORS', service, language, page.url, errors, flush=True)
                        print('FAILED_REQUESTS', failed_requests, flush=True)
                    assert not errors, (service, language, errors)
                if selected or index % 5 == 0:
                    print('PASS', engine, index, 'reports EN → RU → UK → EN', flush=True)
            browser.close()
    finally:
        fixture.stdin.close()
        if fixture.wait(timeout=15):
            raise RuntimeError('Catalog fixture failed')
