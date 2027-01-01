"""An expired or revoked dashboard must retire the entire project view."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
def verify_menu(page,project_id):
    links=page.locator('#client-services a[data-tool=service]')
    expect(links).to_have_count(35)
    targets=links.evaluate_all('(items)=>items.map(a=>a.href)')
    queries=[parse_qs(urlsplit(link).query) for link in targets]
    assert all(params['project_id']==[str(project_id)] for params in queries)
    assert len({params['focus_service'][0] for params in queries})==35

with sync_playwright() as pw:
    browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
    for lang in ['ru','uk','en']:
        for source,command in [('menu','expire'),('menu','revoke'),('report','expire'),('report','revoke'),('queue','expire'),('service','revoke'),('service','expire'),('queue','revoke'),('queue','expire-revoke')]:
            with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/history_links.php'],
                                  stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
                def send(action):
                    proc.stdin.write(action+'\n')
                    proc.stdin.flush()
                    return proc.stdout.readline().strip()
                try:
                    (sid,_),project,_=json.loads(proc.stdout.readline())
                    context=browser.new_context(viewport={'width':375,'height':667})
                    context.set_default_timeout(6500)
                    context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                    context.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                    page=context.new_page()
                    errors=[]
                    page.on('pageerror',lambda e:errors.append(str(e)))
                    assert page.goto(f'{base}/aivisiory/dashboard?lang={lang}&project_id={project}').ok
                    page.locator('.av-language').wait_for(state='attached')
                    assert page.locator('#service-history [data-service-row]').count()==4
                    expired=command.startswith('expire')
                    if source=='report' and expired:
                        page.route('**/*report_fragment=1*',lambda r:r.fulfill(status=503,body=''),times=1)
                        search=page.locator('#recent-reports input[name=report_url]')
                        search.evaluate("e=>{for(let p=e;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}")
                        search.fill('retry')
                        expect(page.locator('.av-report-feedback')).to_contain_text(
                            {'ru':'Повторите поиск','uk':'Повторіть пошук','en':'Try searching again'}[lang])
                        assert page.locator('#service-history [data-service-row]').count()==4
                    def grant_check(response):
                        return 'x-workspace-return' in response.request.headers
                    if source=='menu':
                        menu=page.locator('#client-services')
                        with page.expect_response(grant_check) as granted:
                            menu.evaluate('m=>m.open=true')
                        assert granted.value.status==204
                        verify_menu(page,project)
                        menu.evaluate('m=>m.open=false')
                    assert send('expire' if expired else command)=='ok'
                    # Chromium may omit the response event for a manual redirect.
                    opaque=engine=='chromium' and source=='report' and expired
                    observe=page.expect_request if opaque else page.expect_response
                    match=grant_check if source=='menu' else lambda r:source+'_fragment=1' in r.url
                    with observe(match) as request:
                        if source=='menu':
                            page.locator('#client-services').evaluate('menu=>menu.open=true')
                        else:
                            field=page.locator({'report':'input[name=report_url]','queue':'#av-page-query','service':'input[name=service_q]'}[source])
                            field.evaluate("e=>{for(let p=e;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}")
                            field.fill('filter')
                    expected=(303,404) if source=='report' else (401,403)
                    if not opaque:
                        assert request.value.status==expected[0 if expired else 1],request.value.status
                    expect(page.locator('#service-history,#project-overview')).to_have_count(0)
                    assert 'large.example' not in page.locator('body').inner_text()
                    if expired:
                        page.wait_for_url('**/login?*')
                        query=parse_qs(urlsplit(page.url).query)
                        assert set(query)=={'resume','lang'} and query['lang']==[lang]
                        if command=='expire-revoke':
                            assert send('revoke')=='ok'
                        email,password,tenant=json.loads(send('test-login'))
                        page.fill('input[name=email]',email)
                        page.fill('input[name=password]',password)
                        page.fill('input[name=tenant_id]',str(tenant))
                        page.locator('form:has(input[name=password]) button').first.click()
                    if command=='expire':
                        page.wait_for_url('**/analysis-workspace?*')
                        assert parse_qs(urlsplit(page.url).query)=={'lang':[lang],'project_id':[str(project)]}
                    else:
                        page.wait_for_url('**/dashboard?lang='+lang)
                        assert 'large.example' not in page.locator('body').inner_text()
                        assert 'second.example' in page.locator('body').text_content()
                        if source=='menu':
                            picker=page.locator('#active-project')
                            second=picker.locator('option',has_text='second.example').get_attribute('value')
                            assert second and second!=str(project)
                            with page.expect_navigation() as selected:
                                picker.select_option(second)
                            assert selected.value.ok and picker.input_value()==second
                            verify_menu(page,second)
                    assert not errors,errors
                    print('PASS',engine,lang,source,command,flush=True)
                finally:
                    context.close()
                    proc.stdin.close()
                    assert proc.wait(timeout=10)==0
    browser.close()
