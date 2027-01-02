"""Exercise the archive-to-form path without submitting or billing a new run."""
import json
import os
from pathlib import Path
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
captions={'ru':'Запустить новый анализ','ua':'Запустити новий аналіз','en':'Start a new analysis'}
fixture=json.loads(Path('tests/fixtures/service_inputs_v276.json').read_text())
def check_archive(scenario,fragment):
    with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/catalog_saved.php',scenario],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
        try:
            (sid,_),project,reports=json.loads(proc.stdout.readline())
            assert len(reports)==35
            with sync_playwright() as pw:
                browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
                page=browser.new_page(viewport={'width':375,'height':667})
                page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                page.set_default_timeout(8000)
                errors=[]
                page.on('pageerror',lambda error:errors.append(str(error)))
                def guard(route):
                    req=route.request
                    if req.url.startswith(base+'/') and req.method=='GET':
                        return route.continue_()
                    # The shared URL list and retry timer use read-only POSTs.
                    if req.url==base+'/aivisiory/url-intake' and req.method=='POST':
                        fields=parse_qs(req.post_data or '',keep_blank_values=True)
                        if fields.get('project_id')==[str(project)] and fields.get('mode') in (['service_pages'],['check_availability']):
                            return route.continue_()
                    errors.append((req.method,urlsplit(req.url).path))
                    route.abort()
                page.route('**/*',guard)
                for lang,caption in captions.items():
                    for service,row in reports.items():
                        rid=str(row['id'])
                        url=f'{base}/aivisiory/analysis-workspace?project_id={project}&service_report_id={rid}&lang={lang}{fragment}'
                        assert page.goto(url).ok,(lang,service)
                        heading=page.locator('#service-heading')
                        expect(heading).to_be_focused()
                        assert row[lang] in heading.inner_text(),(service,lang)
                        assert page.input_value('#service-select')==service,(service,lang)
                        expect(page.locator('#client-services a[aria-current]')).to_have_attribute('data-key',service)
                        assert page.inner_text('#selected-url')==fixture['url'],(service,lang)
                        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(service,lang)
                        page.keyboard.press('Tab')
                        if service=='decline_detection':
                            expect(page.locator('#service-return-to-form')).to_be_focused()
                            page.keyboard.press('Tab')
                        focus=page.evaluate('document.activeElement.id')
                        assert focus=='service-jump',(lang,service,focus)
                        page.keyboard.press('Enter')
                        for control in ('permalink','pdf','csv'):
                            if control!='permalink':
                                page.keyboard.press('Tab')
                            link=page.locator('#service-'+control)
                            expect(link).to_be_focused()
                            target=urlsplit(link.evaluate('a=>a.href'))
                            params=parse_qs(target.query)
                            assert target.netloc==urlsplit(base).netloc and params['project_id']==[str(project)]
                            assert params['service_report_id' if control=='permalink' else 'report_id']==[rid]
                            if control!='csv':
                                assert params['lang'][0] in (lang,'uk' if lang=='ua' else lang)
                            if control!='permalink':
                                assert params['format']==[control]
                        page.locator('#service-jump').focus()
                        page.keyboard.press('Tab')
                        restart=page.locator('#service-repeat')
                        expect(restart).to_be_focused()
                        assert restart.inner_text().strip()==caption,(service,lang)
                        page.keyboard.press('Enter')
                        expect(page.locator('#service-select')).to_be_focused()
                        assert parse_qs(urlsplit(page.url).query)['service_report_id']==[rid]
                        assert not errors,(service,lang,errors)
                    print('PASS',engine,scenario,lang,len(reports),'saved service reports, keyboard restart and no writes',flush=True)
                browser.close()
        finally:
            proc.stdin.close()
            assert proc.wait(timeout=15)==0


check_archive('empty','')
check_archive('demo','#service-heading')
