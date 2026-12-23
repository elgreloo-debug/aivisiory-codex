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
    assert not errors, errors
    browser.close()
print('PASS three languages x three widths, long URL, keyboard, 35 touch links')
