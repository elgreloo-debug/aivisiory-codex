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
    for lang, suffix, mode in [('ru','review','NEEDS_REVIEW'), ('uk','missing','NOT_MEASURED'), ('en','measured','measured')]:
        assert p.goto(f"{base}/aivisiory/dashboard?lang={lang}&project_id={env['PROJECT']}").status == 200
        cards = p.locator('.av-kpis > .av-kpi')
        expect(cards).to_have_count(5)
        p.evaluate('document.fonts.ready')
        for width in (320, 390, 720, 768, 851, 900, 1024, 1120, 1200, 1280, 1536, 360):
            p.set_viewport_size({'width': width, 'height': 800})
            if width == 900:
                expect(p.locator('nav.client-rail')).to_be_visible()
                expect(p.locator('button.v-toggle')).to_be_hidden()
                expect(p.locator('header.top')).to_have_css('background-color', 'rgb(255, 255, 255)')
                expect(p.locator('nav.client-rail')).to_have_css('background-color', 'rgb(255, 255, 255)')
                assert cards.nth(1).bounding_box()['y'] == cards.nth(2).bounding_box()['y']
            assert p.evaluate('document.documentElement.scrollWidth <= innerWidth'), (lang, width)
            # overflow:hidden on a card can hide text without growing the document.
            assert cards.evaluate_all('''nodes => nodes.every(card => {
                const icon = card.querySelector('.av-label svg')?.getBoundingClientRect();
                const bounds = card.getBoundingClientRect();
                return icon && icon.width > 0 && icon.left >= bounds.left && icon.right <= bounds.right &&
                    card.scrollWidth <= card.clientWidth + 1 && card.scrollHeight <= card.clientHeight + 1;
            })'''), (lang, width)
        link = p.locator(f'.av-factor-links a[href$="#factor-{suffix}"]')
        expect(link).to_have_count(1)
        params = parse_qs(urlsplit(link.get_attribute('href')).query)
        assert params == dict(lang=[lang], project_id=[env['PROJECT']], url_id=[env['URLID']], check_id=[env['SAVED_CHECK']])
        total = int(link.inner_text().split('·')[-1].split('/')[0])
        link.click()
        expect(p.locator('#factor-catalog[open] #factor-status')).to_have_value(mode, timeout=12000)
        expect(p.locator('#factor-catalog-list > details')).to_have_count(total)
        for target, expected in [('measured','measured'), ('missing','NOT_MEASURED'), ('review','NEEDS_REVIEW')]:
            p.locator('#factor-search').fill('A01')
            tile = p.locator(f'#factor-coverage-metrics a[href="#factor-{target}"]')
            amount = int(tile.locator('strong').inner_text())
            tile.click()
            expect(p.locator('#factor-status')).to_have_value(expected)
            expect(p.locator('#factor-search')).to_have_value('')
            expect(p.locator('#factor-catalog-list > details')).to_have_count(amount)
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
