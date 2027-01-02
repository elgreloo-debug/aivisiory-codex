"""An archived report, two URLs and separate service drafts, without a write."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect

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
            page.set_default_timeout(6000)
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            def guard(route):
                req=route.request
                if req.url.startswith(base+'/') and req.method=='GET':
                    return route.continue_()
                if req.url==base+'/aivisiory/url-intake' and req.method=='POST':
                    fields=parse_qs(req.post_data or '',keep_blank_values=True)
                    if fields.get('project_id')==[str(project)] and fields.get('mode') in (['service_pages'],['check_availability']):
                        return route.continue_()
                errors.append((req.method,urlsplit(req.url).path))
                route.abort()
            page.route('**/*',guard)
            for lang in ('ru','uk','en'):
                rid=reports['schema']['id']
                report=f'{base}/aivisiory/analysis-workspace?project_id={project}&service_report_id={rid}&lang={lang}'
                assert page.goto(report+'#page-intake').ok
                expect(page.locator('#service-heading')).not_to_be_focused()
                # Reload for a real pageshow event, not a same-document anchor change.
                page.goto('about:blank')
                assert page.goto(report+'#service-content').ok
                expect(page.locator('#service-heading')).to_be_focused()
                page.goto('about:blank')
                assert page.goto(report+'#service-heading').ok
                expect(page.locator('#service-heading')).to_be_focused()
                expect(page.locator('#client-services a[aria-current]')).to_have_attribute('data-key','schema')
                page.locator('#service-repeat').click()
                tool=page.locator('#service-select')
                expect(tool).to_be_focused()
                assert tool.input_value()=='schema'
                first=page.input_value('#selected-url-id')
                page.locator('#shop-scope').wait_for(state='visible')
                field=page.locator('#service-html')
                field.fill('<h1>First</h1>')
                staged=page.locator('#shop-sources input')
                staged.set_input_files({'name':'M11.json','mimeType':'application/json','buffer':b'{}'})
                assert staged.evaluate('e=>e.validity.customError')
                page.locator('#service-pages-shared').evaluate('el=>el.open=true')
                buttons=page.locator('#shared-page-results .select-url')
                expect(buttons).to_have_count(2)
                second=buttons.filter(has_text='/second-page').get_attribute('data-url-id')
                def choose(uid):
                    page.locator(f'#shared-page-results button[data-url-id="{uid}"]').click()
                    expect(page.locator('#selected-url-id')).to_have_value(uid)
                choose(second)
                assert field.input_value()==''
                assert staged.evaluate('e=>!e.files.length && !e.validity.customError')
                tool.select_option('metadata')
                field.fill('<h1>Second</h1>')
                for uid,key,draft in [(first,'schema','First'),(second,'metadata','Second')]:
                    choose(uid)
                    assert tool.input_value()==key and field.input_value()==f'<h1>{draft}</h1>'
                    assert not page.locator('#service-content').inner_text().strip()
                    assert not page.locator('#service-pdf[href],#service-permalink[href],#service-csv[href]').count()
                    query=parse_qs(urlsplit(page.url).query)
                    assert query.get('url_id')==[uid] and query.get('focus_service')==[key] and 'service_report_id' not in query
                    current=page.locator('#client-services a[aria-current]').evaluate_all('els=>els.map(a=>a.dataset.key)')
                    assert page.locator('#shop-sources').is_visible()==(key=='schema')
                    scope=page.locator('#shop-scope').is_visible()
                    assert (current,scope,page.url.split('#')[-1])==([key],key=='schema','service-workbench'),(current,scope,page.url)
                page.evaluate("location.hash='page-intake'")
                expect(page.locator('a[data-page-target="page-intake"][aria-current]')).to_have_count(1)
                page.evaluate("location.hash='service-workbench'")
                expect(page.locator('#client-services a[aria-current]')).to_have_attribute('data-key','metadata')
                direct=page.locator('#client-services a[data-key="metadata"]').get_attribute('href')
                assert page.goto(base+direct if direct.startswith('/') else direct).ok
                expect(page.locator('#client-services a[aria-current]')).to_have_attribute('data-key','metadata')
                assert tool.input_value()=='metadata' and page.input_value('#selected-url-id')==second
                assert not errors,errors
                print('PASS',engine,lang,'two pages, service navigation, separate drafts and no writes',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
