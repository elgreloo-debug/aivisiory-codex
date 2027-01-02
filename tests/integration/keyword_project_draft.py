"""Uncommitted keyword changes belong to their original URL, even while hidden."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import expect, sync_playwright

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/catalog_saved.php','switch'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,reports=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':375,'height':667})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            terms=page.locator('#pk-terms')
            picker=page.locator('#project-selector')
            def choose(uid):
                page.locator('#service-pages-shared').evaluate('el=>el.open=true')
                page.locator(f'#shared-page-results button[data-url-id="{uid}"]').click()
                expect(page.locator('#selected-url-id')).to_have_value(uid)
                page.locator('#page-keywords').evaluate('el=>el.open=true')
                expect(terms).to_be_enabled()
                expect(page.locator('#pk-form')).to_have_attribute('aria-busy','false')
            def cancel_switch():
                picker.select_option(other)
                page.wait_for_timeout(850)  # Beyond the automatic switch delay.
                assert parse_qs(urlsplit(page.url).query)['project_id']==[str(project)],'draft lost on automatic navigation'
                expect(page.locator('#project-switch-cancel')).to_be_visible()
                picker.press('Escape')
                expect(picker).to_have_value(str(project))
            for lang in ('ru','uk','en'):
                rid=reports['page_seo']['id']
                assert page.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}&service_report_id={rid}#page-keywords').ok
                expect(terms).to_be_enabled()
                other=picker.locator('option',has_text='second.example').get_attribute('value')
                first=page.input_value('#selected-url-id')
                page.locator('#service-pages-shared').evaluate('el=>el.open=true')
                buttons=page.locator('#shared-page-results .select-url')
                expect(buttons).to_have_count(2)
                second=buttons.filter(has_text='/second-page').get_attribute('data-url-id')
                saved='Spare parts '+lang
                terms.fill(saved)
                choose(second)
                expect(terms).to_have_value('')
                cancel_switch()
                choose(first)
                expect(terms).to_have_value(saved)
                with page.expect_response(lambda r:r.request.method=='POST' and 'page_keywords=1' in r.url) as sent:
                    page.click('#pk-save')
                assert sent.value.ok
                expect(page.locator('#pk-form')).to_have_attribute('aria-busy','false')
                terms.fill('')
                cancel_switch()
                expect(terms).to_have_value('')
                terms.fill(saved)
                sample=dict(name='parts.txt',mimeType='text/plain',buffer=b'Brake pads\nAir filter')
                for _ in range(2):
                    page.locator('#pk-file').set_input_files(sample)
                    expect(page.locator('#pk-append')).to_be_enabled()
                    cancel_switch()
                    expect(page.locator('#pk-preview')).to_be_visible()
                    page.locator('#pk-cancel').click()
                    expect(terms).to_have_value(saved)
                with page.expect_navigation() as switched:
                    picker.select_option(other)
                assert switched.value.ok
                expect(picker).to_have_value(other)
                assert saved not in page.content() and saved not in page.url
                assert not errors,errors
                print('PASS',engine,lang,'hidden keyword draft, cancel and automatic switch after save',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
