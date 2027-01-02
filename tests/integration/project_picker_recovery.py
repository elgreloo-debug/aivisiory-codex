"""Real loopback project search, with controlled interruption of the second MySQL page."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright


def check_picker():
    if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
        raise RuntimeError('Disposable environment required')
    base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
    engine = os.environ['UI_ENGINE']
    with subprocess.Popen([os.environ['PHP_BIN'], 'tests/integration/customer_routes.php'],
                          env={**os.environ, 'AV_TEST_DIRECTORY': 'YES'},
                          stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as fixture:
        try:
            (sid, _), project, _, _ = json.loads(fixture.stdout.readline())
            with sync_playwright() as pw:
                browser = getattr(pw, engine).launch(**({'executable_path': os.environ['CHROME_BIN']} if engine == 'chromium' else {}))
                page = browser.new_page(viewport={'width': 375, 'height': 667})
                page.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
                page.set_default_timeout(8000)
                errors = []
                page.on('pageerror', lambda err: errors.append(str(err)))
                term = page.locator('#av-project-term')
                more = page.locator('#av-project-dialog .av-project-next')
                hits = page.locator('#av-project-dialog .av-project-hits button')
                attempts = []
                expected = []

                def respond(route):
                    url = route.request.url
                    if not url.startswith(base + '/'):
                        return route.abort()
                    query = parse_qs(urlsplit(url).query)
                    if query.get('projects_only') != ['1'] or query.get('search_page') != ['2']:
                        return route.continue_()
                    attempts.append(query)
                    if len(attempts) == 1:
                        return route.abort()
                    reply = route.fetch()
                    assert reply.ok
                    batch = reply.json()
                    assert len(batch['projects']) >= 2 and not batch['more']
                    expected[:] = [item['hostname'] for item in batch['projects']]
                    if len(attempts) == 2:
                        return route.fulfill(response=reply, json={**batch, 'projects': [batch['projects'][0], None]})
                    # The client returned to the search box before the result arrived.
                    term.focus()
                    route.fulfill(response=reply)

                page.route('**/*', respond)
                for lang, retry in [('ru', 'Повторить'), ('ua', 'Повторити'), ('en', 'Retry')]:
                    assert page.goto(f'{base}/aivisiory/dashboard?lang={lang}&project_id={project}').ok
                    page.locator('.project-switcher .av-project-find').click()
                    expect(hits).to_have_count(20)
                    first = hits.all_text_contents()
                    attempts.clear()
                    for index in (1, 2):
                        more.click()
                        expect(more).to_be_enabled()
                        expect(more).to_have_text(retry)
                        assert len(attempts) == index and hits.all_text_contents() == first
                    more.click()
                    expect(more).to_be_hidden()
                    assert len(attempts) == 3 and all(q == attempts[0] for q in attempts)
                    actual = hits.all_text_contents()
                    complete = actual == first + expected and len(actual) == len(set(actual))
                    focused = term.evaluate('el=>document.activeElement===el')
                    assert complete and focused, (engine, lang, len(actual), len(first + expected), focused)
                    term.fill('https://site-18.example/path?test=1')
                    expect(hits).to_have_text(['site-18.example'])
                    term.press('Escape')
                    # Native search inputs may consume the first Escape to clear the query.
                    if page.locator('#av-project-dialog').is_visible() and not term.input_value():
                        term.press('Escape')
                    expect(page.locator('#av-project-dialog')).to_be_hidden()
                    assert not errors, errors
                    print('PASS', engine, lang, 'project search retry, intact page and focus', flush=True)
                browser.close()
        finally:
            fixture.stdin.close()
            assert fixture.wait(timeout=15) == 0


if __name__ == '__main__':
    check_picker()
