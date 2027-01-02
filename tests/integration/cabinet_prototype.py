"""Compare the 13 customer destinations from V8.13 with the live dashboard menu."""
import re
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

prototype = Path('docs/design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html').read_text(encoding='utf-8')
sidebar = prototype.split('<aside class="dash-side">', 1)[1].split('</aside>', 1)[0]
targets = {
    'overview': 'dashboard',
    'projects': 'dashboard#projects',
    'analysis': 'analysis-workspace',
    'keywords': 'analysis-workspace?study=10',
    'competitors': 'analysis-workspace?research=47',
    'tasks': 'seo-action-workspace?plan=1',
    'recommendations': 'seo-reports?actions=1',
    'history': 'analysis-workspace#project-reports',
    'integrations': 'dashboard#project-sources',
    'billing': 'dashboard/wallet',
    'transactions': 'dashboard/transactions',
    'settings': 'dashboard/settings',
    'support': 'dashboard/support',
}
assert re.findall(r'data-i18n="dash_([a-z]+)"', sidebar) == list(targets)


def check_destinations(page, base, project, lang, engine):
    root = base + '/aivisiory/'
    assert page.goto(f'{root}dashboard?lang={lang}&project_id={project}').ok
    page.locator('#vision-menu a[href]').first.wait_for(state='attached')
    links = page.locator('#vision-menu a[href]').evaluate_all(
        'links=>links.filter(a=>a.textContent.trim()).map(a=>a.href)')
    for key, route in targets.items():
        target = urlsplit(route)
        query = parse_qs(target.query)
        query['lang'] = [lang]
        if not route.startswith('dashboard/'):
            query['project_id'] = [str(project)]
        match = [link for link in links if link.startswith(root)
                 and urlsplit(link).path == '/aivisiory/' + target.path
                 and urlsplit(link).fragment == target.fragment
                 and parse_qs(urlsplit(link).query) == query]
        assert match, (engine, lang, key, route)
        response = page.goto(match[0])
        assert response is None or response.ok, (lang, route, response.status)
        assert page.url == match[0] and page.locator('html').get_attribute('lang') == lang, (key, page.url)
        if target.fragment:
            assert page.locator('#' + target.fragment).count() == 1, (lang, key)
        assert page.locator('h1').first.inner_text().strip(), (lang, key)
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), (lang, key)
    print('PASS', engine, lang, 'V8.13 customer navigation', len(targets), 'destinations', flush=True)
