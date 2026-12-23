"""Exercise the actual PHP digest and CSS on synthetic reports without external requests."""
import os
import subprocess
from playwright.sync_api import sync_playwright

if not __debug__:
    raise RuntimeError('Assertions required')
fixture = r"""
require 'src/Research/ServiceDigest.php';
$rows=['metadata'=>['id'=>12,'created_at'=>'2026-03-01 10:00:00','state'=>'PARTIAL',
    'suppressed'=>null,'source'=>'USER_SUPPLIED_HTML','url'=>'https://shop.example/'.str_repeat('a',250),
    'fix'=>json_encode(['priority'=>'P1','recommended_fix'=>'Review the title'])]];
echo AIVisiory\Research\ServiceDigest::render($rows,7,$argv[1]);
"""
with sync_playwright() as pw:
    browser = (pw.webkit.launch() if os.getenv('UI_ENGINE') == 'webkit' else
               pw.chromium.launch(executable_path=os.environ['CHROME_BIN']))
    page = browser.new_page()
    errors = []
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.route('**/*', lambda r: r.fulfill(content_type='text/html', body='<!doctype html>'))
    page.goto('https://shop.example/aivisiory/analysis-workspace?project_id=7')
    for lang in ('ru', 'uk', 'en'):
        html = subprocess.check_output(['php','-r',fixture,lang], text=True)
        for width in (320, 390, 1280):
            page.set_viewport_size({'width':width,'height':780})
            page.set_content('<main>'+html+'</main>')
            page.add_style_tag(path='public/assets/css/vision.css')
            assert 'from_report=12#service-step' in page.locator('a.button').get_attribute('href')
            assert 'service_report_id=12' in page.locator('.line a').last.get_attribute('href')
            page.locator('summary').focus()
            page.keyboard.press('Enter')
            page.keyboard.press('Tab')
            assert page.locator('li a').count() == 35
            assert page.locator('li a:focus').count() == 1
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            assert page.locator('li a').evaluate_all('links=>links.every(a=>a.offsetHeight>=44)')
        page.set_content(f'<html lang="{lang}"><main><form><input value="draft"></form></main></html>')
        page.add_script_tag(path='public/assets/js/vision.js')
        page.context.set_offline(True)
        notice = page.locator('.v-connection')
        notice.wait_for(timeout=3000)
        assert notice.get_attribute('role') == 'status'
        page.context.set_offline(False)
        notice.locator('button').click(timeout=3000)
        assert notice.count() == 0 and page.locator('form input').first.input_value() == 'draft'
    for lang in ('ru','uk','en'):
        empty=subprocess.check_output(['php','-r',r"""require 'src/Research/ServiceDigest.php';
            echo AIVisiory\Research\ServiceDigest::render([],7,$argv[1]);""",lang],text=True)
        page.set_viewport_size({'width':320,'height':780})
        page.set_content(f'''<html lang="{lang}"><main><nav class="line"><a class="button" href="#page-intake">+</a></nav>
            <details id="project-jump"><summary>Sections</summary></details>{empty}
            <section id="project-audit" data-project="7" data-host="shop.example">
              <p id="audit-source"></p><div id="audit-content"></div><button id="audit-csv"></button>
              <button id="audit-example"></button><button id="audit-reset"></button><input id="audit-file"><p id="audit-error"></p>
            </section><input id="selected-url-id" value="0"><p id="selected-url"></p><ul id="url-list"></ul>
            <form id="service-form"></form><p id="check-feedback"></p><a id="report-permalink" hidden></a></main></html>''')
        page.add_script_tag(path='public/assets/js/project-audit.js')
        page.evaluate("""()=>document.getElementById('url-list').innerHTML='<li><button class="select-url">URL</button></li>'""")
        assert page.locator('#project-start').get_attribute('data-stage')=='ready'
        page.evaluate("""()=>{const a=document.getElementById('report-permalink');a.href='?project_id=7&report_id=12';a.hidden=false}""")
        assert 'report_id=12#saved-report' in page.locator('#project-start a').get_attribute('href')
        page.evaluate("""()=>document.getElementById('check-feedback').innerHTML='<a href="?check_id=9">Check</a>'""")
        assert 'check_id=9' in page.locator('#project-start a').get_attribute('href')
        page.evaluate("""()=>document.dispatchEvent(new CustomEvent('workbench-saved',{detail:{report_id:42}}))""")
        assert page.locator('#report-overview a').last.get_attribute('href').endswith(
            f'project_id=7&lang={lang}&service_report_id=42#report-overview')
        assert not page.locator('#project-start').count()
    assert not errors, errors
    browser.close()
print('PASS three languages x three widths, long URL, keyboard, 35 touch links')
