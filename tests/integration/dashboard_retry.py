"""Retry a single failed read without changing the other history panel."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/history_links.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,ids=json.loads(proc.stdout.readline())
        for command in ['add','seed-reports']:
            proc.stdin.write(command+'\n')
            proc.stdin.flush()
            assert proc.stdout.readline().strip()=='ok'
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':375,'height':667})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            seo=page.locator('#recent-reports tbody tr')
            services=page.locator('#service-history [data-service-row]')
            def retry(panel,action):
                fragment=panel+'_fragment=1'
                root='#recent-reports' if panel=='report' else '#service-history'
                button=page.locator(root+' .av-history-retry')
                previous=(page.url,seo.all_inner_texts(),services.all_inner_texts())
                page.evaluate("""match=>{
                    const original=window.fetch;
                    window.fetch=(url,options)=>{
                        if(!String(url).includes(match))return original(url,options);
                        window.fetch=original;
                        return Promise.resolve(new Response(null,{status:503}));
                    };
                }""",fragment)
                action()
                expect(button).to_have_text(label)
                assert previous==(page.url,seo.all_inner_texts(),services.all_inner_texts())
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                with page.expect_response(lambda r:fragment in r.url) as result:
                    button.press('Enter')
                assert result.value.ok
                expect(button).to_have_count(0)
            for lang,label in [('ru','Повторить'),('uk','Повторити'),('en','Retry')]:
                assert page.goto(f'{base}/aivisiory/dashboard?project_id={project}&lang={lang}').ok
                expect(seo).to_have_count(20)
                expect(services).to_have_count(5)
                retry('report',lambda:page.locator('[data-report-more]').press('Enter'))
                expect(seo).to_have_count(23)
                expect(seo.nth(20)).to_be_focused()
                retry('service',lambda:page.locator('[data-service-more]').press('Enter'))
                expect(services).to_have_count(6)
                expect(services.nth(5).locator('div a').first).to_be_focused()
                assert 'report_blocks=2' in page.url and 'service_blocks=2' in page.url
                retry('report',lambda:page.locator('[data-report-sort="url"]').press('Enter'))
                expect(seo).to_have_count(20)
                expect(seo.first).to_contain_text('/parts/01/')
                expect(page.locator('[data-report-sort="url_desc"]')).to_be_focused()
                expect(services).to_have_count(6)
                query=page.locator('#service-history [name=service_q]')
                retry('service',lambda:query.fill('#'+str(ids['ga4'][0])))
                expect(services).to_have_count(1)
                expect(query).to_be_focused()
                assert 'report_sort=url' in page.url and 'service_q=' in page.url
                assert not errors,errors
                print('PASS',engine,lang,'retry both history panels, pagination, sort, search, focus',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
