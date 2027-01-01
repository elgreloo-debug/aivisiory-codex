"""Synthetic fragments with the server's ServiceJourney guide. No network or OS clipboard."""
import json
import os
import subprocess

from playwright.sync_api import sync_playwright

if not __debug__:
    raise RuntimeError('Assertions required')
fixtures = subprocess.check_output(['php', 'tests/service_render_matrix.php', '--brief-fixtures'])
engine = os.environ.get('UI_ENGINE', 'chromium')
if engine not in ('chromium', 'firefox', 'webkit'):
    raise ValueError('Unsupported report browser')
with sync_playwright() as pw:
    options = {'executable_path': os.environ['CHROME_BIN']} if engine == 'chromium' else {}
    browser = getattr(pw, engine).launch(**options)
    print('Browser', browser.browser_type.name, browser.version, flush=True)
    page = browser.new_page(viewport={'width': 360, 'height': 780}, has_touch=True)
    page.set_default_timeout(5000)
    page.route('**/*', lambda r: r.fulfill(content_type='text/html', body='<html></html>'))
    errors = []
    page.on('pageerror', lambda e: errors.append(str(e)))
    seen = set()
    locale = None
    for line in fixtures.splitlines():
        lang, mode, fragment, guide = json.loads(line)
        if lang != locale:
            locale = lang
            page.goto('http://127.0.0.1/' + lang)
            page.set_content(f'<html lang="{lang}"><body class="analysis-client"><main><section id="service-workbench">'
                             '<div id="service-filter" hidden><select name="service"></select></div>'
                             '<div id="service-content"></div></section></main></body></html>')
            for style in ['analysis-workspace', 'project-audit', 'approved-workspace-v813', 'cabinet', 'vision']:
                page.add_style_tag(path=f'public/assets/css/{style}.css')
            page.evaluate("""()=>Object.defineProperty(navigator,'clipboard',{value:{
                writeText:async text=>{if(window.denied)throw Error('denied');window.copied=text}
            }})""")
            page.add_script_tag(path='public/assets/js/vision.js')
        root = page.locator('#service-content')
        root.evaluate("""(el,[html,id,g])=>{
            el.innerHTML=html;
            const title=el.querySelector('h3').textContent.split(' · ').slice(1).join(' · ');
            document.querySelector('select').add(new Option(title,id));
            window.copied=null;window.denied=false;
        }""", [fragment, mode, guide])
        brief = root.locator('.report-brief')
        brief.locator('summary').tap()
        field = brief.locator('textarea')
        value = field.input_value()
        assert root.locator('h3').first.inner_text() in value and field.evaluate('e=>e.readOnly'), mode
        if guide:
            assert root.locator('.service-next').count()==1, (lang,mode)
            assert root.locator('[data-brief-role=action]').inner_text()==guide['action'], (lang,mode)
            assert root.locator('[data-brief-role=verification]').inner_text()==guide['tip'], (lang,mode)
            assert guide['action'].strip() in value and guide['tip'] in value, mode
            labels={'en':('Action','How to verify'),'ru':('Что сделать','Как проверить'),'uk':('Що зробити','Як перевірити')}[lang]
            normalize=lambda text:' '.join(text.split())
            assert normalize(labels[0]+' — '+guide['action']) in normalize(value), (lang,mode,'action')
            assert normalize(labels[1]+' — '+guide['tip']) in normalize(value), (lang,mode,'verification')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'), mode
        brief.locator('button').tap()
        assert page.evaluate('window.copied') == value, mode
        page.evaluate('window.denied=true')
        brief.locator('button').tap()
        assert field.evaluate('e=>document.activeElement===e && e.selectionEnd-e.selectionStart===e.value.length'), mode
        assert brief.get_by_role('status').inner_text(), mode
        seen.add((lang, mode))
    assert len(seen) == 117 and not errors, errors
    browser.close()
    print('PASS',engine,len(seen),'task briefs, copy and denied clipboard fallback')
