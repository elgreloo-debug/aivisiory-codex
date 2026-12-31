"""Check the current page snapshot links before adding legacy pagination fixtures."""
import os
import re
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import expect, sync_playwright

env = os.environ
assert __debug__ and env['AIVISIORY_DISPOSABLE_DB'] == 'YES'
assert re.fullmatch(r'127\.0\.0\.1:[0-9]+', env['DASHBOARD_ADDRESS'])
base = 'http://' + env['DASHBOARD_ADDRESS']
with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=env['CHROME_BIN'])
    p = browser.new_page(viewport={'width': 360, 'height': 800})
    p.context.add_cookies([dict(name='PHPSESSID', value=env['SID'], url=base)])
    p.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base+'/') else r.abort())
    for lang, suffix, mode in [('ru','review','NEEDS_REVIEW'), ('uk','missing','NOT_MEASURED'), ('en','catalog','all')]:
        assert p.goto(f"{base}/aivisiory/dashboard?lang={lang}&project_id={env['PROJECT']}").status == 200
        link = p.locator(f'.av-factor-links a[href$="#factor-{suffix}"]')
        expect(link).to_have_count(1)
        params = parse_qs(urlsplit(link.get_attribute('href')).query)
        assert params == dict(lang=[lang], project_id=[env['PROJECT']], url_id=[env['URLID']], check_id=[env['SAVED_CHECK']])
        total = 349 if mode == 'all' else int(link.inner_text().split('·')[-1])
        link.click()
        expect(p.locator('#factor-catalog[open] #factor-status')).to_have_value(mode, timeout=12000)
        expect(p.locator('#factor-catalog-list > details')).to_have_count(total)
        task = p.locator('#action-h1 .av-issue-links')
        related = task.locator('a[href*="focus_service=content"]')
        expect(related).to_have_count(1)
        assert parse_qs(urlsplit(related.get_attribute('href')).query)==dict(
            project_id=[env['PROJECT']], lang=[lang], url_id=[env['URLID']], focus_service=['content'])
        p.locator('#factor-search').fill('A01')
        task.locator('a[href="#factor-B03"]').click()
        expect(p.locator('#factor-B03')).to_have_attribute('open', '')
        expect(p.locator('#factor-B03 .av-issue-links a[href*="focus_service=content"]')).to_have_count(1)
        assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
    browser.close()
print('PASS dashboard factor filters and check identity in RU, UK and EN')
