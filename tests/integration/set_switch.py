"""A project switch must not discard a collapsed page set."""
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/history_links.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_context(viewport={'width':375,'height':667}).new_page()
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            for lang in ['ru','uk','en']:
                url=f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&focus_service=page_seo'
                assert page.goto(url).ok
                page.locator('.av-language').wait_for(state='attached')
                picker=page.locator('#project-selector')
                second=picker.locator('option',has_text='second.example').get_attribute('value')
                panel=page.locator('#page-set-panel details').first
                panel.evaluate('el=>el.open=true')
                file=page.locator('#set-csv-file')
                file.set_input_files(dict(name='sample.csv',mimeType='text/csv',buffer=b'url_id,html\n1,first\n2,second'))
                fields=page.locator('#page-set-inputs textarea')
                expect(fields).to_have_count(2)
                panel.evaluate('el=>el.open=false')
                url=page.url
                picker.select_option(second)
                page.wait_for_timeout(850)
                assert page.url==url and picker.input_value()==second,'imported HTML lost on domain switch'
                page.locator('#project-switch-cancel').click()
                assert fields.first.input_value()=='first'
                print('PASS',engine,lang,'imported HTML retained',flush=True)
                panel.evaluate('el=>el.open=true')
                fields.first.fill('Новый текст · Ґанок')
                picker.select_option(second)
                page.wait_for_timeout(850)
                assert page.url==url and picker.input_value()==second
                picker.press('Escape')
                assert picker.input_value()==str(project)
                assert fields.first.input_value()=='Новый текст · Ґанок'
                print('PASS',engine,lang,'edited HTML retained',flush=True)
                for _ in range(2):
                    page.locator('#page-set-inputs button').first.click()
                with page.expect_navigation() as change:
                    picker.select_option(second)
                assert change.value.ok and picker.input_value()==second
                assert fields.count()==0 and 'Новый текст · Ґанок' not in page.content()
                assert not errors,errors
                print('PASS',engine,lang,'cleared set permits switch',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
