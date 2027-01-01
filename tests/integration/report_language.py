"""A just-saved page must remain open after a locale change."""
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_,page_id=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':375,'height':667})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            reports=set()
            for lang,target in [('ru','uk'),('ua','en'),('en','ru')]:
                assert page.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&url_id={page_id}').ok
                page.locator('.av-language').wait_for()
                page.locator('#analysis-html').evaluate("""e=>{for(let p=e;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}""")
                page.fill('#analysis-html',f'<html><head><title>Sample {lang}</title></head><body><h1>Tea</h1></body></html>')
                page.locator('#analyze-save').click()
                page.wait_for_url('**/*report_id=*')
                current=parse_qs(urlsplit(page.url).query)
                report=current['report_id'][0]
                assert report not in reports
                reports.add(report)
                page.locator('.av-language > summary').click()
                link=page.locator(f'.av-language a[lang={target}]')
                query=parse_qs(urlsplit(link.get_attribute('href')).query)
                assert query.get('report_id')==[report] and query['project_id']==[str(project)],(lang,current,query)
                link.click()
                page.locator(f'html[lang={target}]').wait_for()
                assert parse_qs(urlsplit(page.url).query)['report_id']==[report]
                assert page.locator('#selected-url-id').input_value()==str(page_id)
                assert page.locator('#report-content').inner_text().strip()
                print('PASS',engine,lang,target,'fresh report, project and page',flush=True)
            assert page.goto(f'{base}/aivisiory/dashboard?lang=ru&project_id={project}').ok
            page.locator('.av-language').wait_for()
            page.select_option('[name=report_sort]','oldest')
            page.fill('[name=report_from]','2026-01-01')
            page.locator('#recent-reports form button').first.click()
            page.wait_for_url('**/*report_sort=oldest*')
            page.locator('.av-language > summary').click()
            page.locator('.av-language a[lang=en]').click()
            page.locator('html[lang=en]').wait_for()
            assert page.input_value('[name=report_sort]')=='oldest'
            assert page.input_value('[name=report_from]')=='2026-01-01'
            assert parse_qs(urlsplit(page.url).query)['project_id']==[str(project)]
            print('PASS',engine,'date and order after language switch')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
