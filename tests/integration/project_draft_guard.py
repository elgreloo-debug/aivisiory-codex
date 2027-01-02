"""A project switch must not discard a draft hidden by another tool."""
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright
from project_picker_recovery import check_picker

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
                inventory=page.locator('#service-pages-shared')
                inventory.wait_for(state='attached')
                if not inventory.evaluate('e=>e.open'):
                    inventory.locator('summary').press('Enter')
                address=inventory.locator('form input')
                address.fill('/draft-'+lang)
                inventory.locator('summary').press('Enter')
                picker.select_option(second)
                page.wait_for_timeout(850)
                assert page.url==url and picker.input_value()==second, 'unsaved shared URL lost on domain change'
                picker.press('Escape')
                assert picker.input_value()==str(project)
                inventory.locator('summary').press('Enter')
                assert address.input_value()=='/draft-'+lang
                address.fill('')
                print('PASS',engine,lang,'shared URL draft survives cancelled switch',flush=True)
                tool=page.locator('#service-select')
                field=page.locator('#service-html')
                draft=f'<h1>Draft {lang}</h1>'
                field.fill(draft)
                tool.select_option('metadata')
                assert field.input_value()==''
                picker.select_option(second)
                # Wait past the automatic switch delay. A hidden draft must still block navigation.
                page.wait_for_timeout(850)
                assert parse_qs(urlsplit(page.url).query)['project_id']==[str(project)],page.url
                page.locator('#project-switch-cancel').click()
                tool.select_option('page_seo')
                assert field.input_value()==draft
                field.fill('')
                analysis=page.locator("#analysis-html")
                analysis.evaluate("e=>{for(let p=e;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}")
                analysis.fill(draft)
                picker.select_option(second)
                page.wait_for_timeout(850)
                assert picker.input_value()==second and page.url==url,page.url
                picker.focus()
                page.keyboard.press("Escape")
                assert picker.input_value()==str(project) and picker.evaluate("e=>document.activeElement===e")
                assert page.locator("#project-switch-cancel").is_hidden()
                assert analysis.input_value()==draft
                analysis.fill("")
                with page.expect_navigation() as change:
                    picker.select_option(second)
                assert change.value.ok and picker.input_value()==second
                assert field.input_value()=='' and draft not in page.content()
                assert not errors,errors
                print('PASS',engine,lang,'hidden draft survives cancel, cleared draft permits switch',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0


# A failed search for the next project must not change the active project.
check_picker()
