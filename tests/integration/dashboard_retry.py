"""Retry a single failed read without changing the other history panel."""
import json
import re
from urllib.parse import parse_qs, urlsplit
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
            # Keep a synthetic availability read pending until actual navigation.
            # Record the AbortSignal before the old document is discarded.
            page.add_init_script('''{
                const real=window.fetch;
                window.fetch=(url,options)=>{
                    if(sessionStorage.getItem('holdAvailability')==='yes' &&
                       String(url).endsWith('/url-intake') && options?.body?.get('mode')==='check_availability'){
                        sessionStorage.setItem('holdAvailability','waiting');
                        document.documentElement.dataset.avTestPending='yes';
                        return new Promise((resolve,reject)=>options.signal.addEventListener('abort',()=>{
                            sessionStorage.setItem('holdAvailability','aborted');
                            reject(new DOMException('Aborted','AbortError'));
                        },{once:true}));
                    }
                    return real(url,options);
                };
            }''')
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
                    if panel=='service' and page.locator('[data-service-more]').count():
                        expect(button).to_be_focused()
                        page.keyboard.press('Enter')
                    else:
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
                # A partial response must leave the original page usable.
                more=page.locator('[data-service-more]')
                previous=(page.url,seo.all_inner_texts(),services.all_inner_texts())
                for fault in ['range','report','export','row','filter','duplicate','project','csv']:
                    def corrupt(route):
                        reply=route.fetch()
                        data=reply.json()
                        html=data['html']
                        if fault=='range':
                            html=html.replace('aria-current="page"','',1)
                        elif fault=='report':
                            html=re.sub('service_report_id=[0-9]+','service_report_id=999999999',html,count=1)
                        elif fault=='export':
                            html=re.sub('&amp;report_id=[0-9]+','&amp;report_id=999999999',html,count=1)
                        elif fault=='duplicate':
                            html=re.sub('(service_report_id=[0-9]+)',r'\1&amp;service_report_id=999999999',html,count=1)
                        elif fault=='project':
                            html=re.sub('project_id=[0-9]+','project_id=999999999',html,count=1)
                        elif fault=='csv':
                            html=html.replace('format=csv','format=pdf',1)
                        elif fault=='row':
                            html=re.sub('data-service-row="[0-9]+"','',html,count=1)
                        else:
                            data['query']['service_q']='wrong'
                        assert fault=='filter' or html!=data['html']
                        route.fulfill(response=reply,json={**data,'html':html})
                    page.route('**/*service_fragment=1*',corrupt,times=1)
                    with page.expect_response(lambda r:'service_fragment=1' in r.url):
                        more.press('Enter')
                    expect(page.locator('#service-history-results')).not_to_have_attribute('aria-busy','true')
                    assert previous==(page.url,seo.all_inner_texts(),services.all_inner_texts()),(lang,fault,services.count())
                    retry_button=page.locator('#service-history .av-history-retry')
                    expect(retry_button).to_have_text(label)
                    assert retry_button.evaluate('b=>b===document.activeElement'),(lang,fault,'lost retry focus')
                    expect(retry_button).to_be_in_viewport()
                    expect(retry_button).to_have_accessible_description(
                        page.locator('[data-service-status]').get_attribute('data-failed'))
                # A delayed error must not pull the user out of another control.
                query=page.locator('#service-history [name=service_q]')
                def lost(route):
                    query.focus()
                    route.fulfill(status=503)
                page.route('**/*service_fragment=1*',lost,times=1)
                more.press('Enter')
                expect(page.locator('#service-history [role=alert]')).to_have_text(
                    page.locator('[data-service-status]').get_attribute('data-failed'))
                expect(query).to_be_focused()
                print('PASS',engine,lang,'late failure preserves changed focus',flush=True)
                retry('service',lambda:more.press('Enter'))
                expect(services).to_have_count(6)
                expect(services.nth(5).locator('div a').first).to_be_focused()
                assert 'report_blocks=2' in page.url and 'service_blocks=2' in page.url
                retry('report',lambda:page.locator('[data-report-sort="url"]').press('Enter'))
                expect(seo).to_have_count(20)
                expect(seo.first).to_contain_text('/parts/01/')
                expect(page.locator('[data-report-sort="url_desc"]')).to_be_focused()
                expect(services).to_have_count(6)
                for link in services.locator('div a').all():
                    values=parse_qs(urlsplit(link.get_attribute('href')).query)
                    assert values.get('report_sort')==['url'] and 'report_blocks' not in values,values
                print('PASS',engine,lang,'eight malformed responses rejected, sort and report links preserved',flush=True)
                retry('service',lambda:query.fill('#'+str(ids['ga4'][0])))
                expect(services).to_have_count(1)
                expect(query).to_be_focused()
                assert 'report_sort=url' in page.url and 'service_q=' in page.url
                count=page.locator('#service-history .service-count')
                live=page.locator('#service-history [role=status]')
                def check_count(total):
                    expect(count).to_have_text(re.compile(r'· '+str(total)+'$'))
                    expect(live).to_have_text(count.inner_text())
                    assert count.inner_text() in live.aria_snapshot()
                    expect(query).to_be_focused()
                check_count(1)
                query.fill('#999999999')
                expect(services).to_have_count(0)
                check_count(0)
                query.fill('')
                expect(services).to_have_count(5)
                check_count(6)
                ref=str(ids['ga4'][0])
                query.fill('#'+ref)
                expect(services).to_have_count(1)
                check_count(1)
                print('PASS',engine,lang,'retry focus and description, live result count 1/0/6/1',flush=True)
                expect(services.first).to_have_attribute('data-service-row',ref)
                with page.expect_navigation() as opened:
                    services.first.locator('div a').press('Enter')
                assert opened.value.ok
                expect(page.locator('#service-content h3').first).to_contain_text('#'+ref+' · ')
                expect(page.locator('#project-selector')).to_have_value(str(project))
                panel=page.locator('#service-pages-shared')
                if not panel.evaluate('p=>p.open'):
                    panel.locator('summary').press('Enter')
                expect(panel.locator('.select-url').first).to_be_visible()
                back=page.locator('header nav a[href*="dashboard"][href*="service-history"]').first
                with page.expect_navigation() as returned:
                    back.press('Enter')
                assert returned.value.ok
                expect(services).to_have_count(1)
                expect(services.first).to_have_attribute('data-service-row',ref)
                expect(query).to_have_value('#'+ref)
                expect(seo.first).to_contain_text('/parts/01/')
                assert parse_qs(urlsplit(page.url).query)['report_sort']==['url']
                print('PASS',engine,lang,'open exact saved report and return to both filters',flush=True)
                assert not errors,errors
                page.evaluate("sessionStorage.setItem('holdAvailability','yes')")
                with page.expect_navigation():
                    services.first.locator('div a').press('Enter')
                expect(page.locator('html')).to_have_attribute('data-av-test-pending','yes')
                with page.expect_navigation():
                    back.press('Enter')
                state=page.evaluate("sessionStorage.getItem('holdAvailability')")
                assert state=='aborted',(lang,'availability still pending',state)
                print('PASS',engine,lang,'pending availability cancelled on navigation',flush=True)
                # Also return immediately without expanding the inventory.
                with page.expect_navigation():
                    services.first.locator('div a').press('Enter')
                expect(page.locator('#service-content h3').first).to_contain_text('#'+ref+' · ')
                with page.expect_navigation():
                    back.press('Enter')
                expect(query).to_have_value('#'+ref)
                expect(services.first).to_have_attribute('data-service-row',ref)
                assert not errors,errors
                print('PASS',engine,lang,'expanded inventory and immediate return',flush=True)
                print('PASS',engine,lang,'retry both history panels, pagination, sort, search, focus',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
