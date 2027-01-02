"""Exercise stale URL previews and stalled checks without any public site requests."""
import json
import os
import subprocess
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
            preview=page.locator('#intake-form [data-mode=preview]')
            text=page.locator('#intake-form textarea')
            output=page.locator('#intake-preview')
            save=page.locator('#save-urls')
            live=page.locator('#check-published')
            feedback=page.locator('#check-feedback')
            check_status=[]
            def page_check(route):
                assert check_status,'unexpected page scan'
                status=check_status.pop()
                route.fulfill(status=status,json={'error':'UNAUTHENTICATED' if status==401 else 'RATE_LIMIT'})
            page.route('**/page-check',page_check)
            for lang in ('ru','uk','en'):
                assert page.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}#page-intake').ok
                first=f'https://example.org/{lang}/old'
                second=f'https://example.org/{lang}/new'
                text.fill(first)
                preview.click()
                expect(output).to_contain_text(first)
                expect(save).to_be_enabled()
                text.fill(second)
                expect(save).to_be_disabled()
                expect(output).to_be_empty()
                calls=[]
                def handle_intake(route):
                    if 'multipart/form-data' not in route.request.headers.get('content-type',''):
                        return route.continue_()
                    if wrong_project:
                        return route.fulfill(json=dict(project_id=0,valid_count=1,duplicate_count=0,invalid_count=0,valid=[first]))
                    if delaying:
                        return calls.append(route)
                    route.continue_()
                wrong_project=delaying=False
                page.route('**/url-intake',handle_intake)
                def delayed(action,replacement):
                    global delaying
                    delaying=True
                    with page.expect_request('**/url-intake'):
                        action.click()
                    expect(preview).to_be_disabled()
                    text.fill(replacement)
                    assert len(calls)==1
                    delaying=False
                    route=calls.pop()
                    resp=route.fetch()
                    assert resp.ok
                    route.fulfill(response=resp)
                    expect(preview).to_be_enabled()
                    expect(text).to_have_value(replacement)
                    expect(output).to_be_empty()
                    expect(save).to_be_disabled()
                delayed(preview,first)
                print('PASS',engine,lang,'edited input invalidates completed and pending previews',flush=True)
                # Accelerate only the network deadline. Never send a live check to a website.
                page.evaluate("""() => {
                    const original=window.setTimeout;
                    window.setTimeout=(fn,ms,...args)=>original(fn,ms===65000?120:ms,...args);
                    const request=window.fetch;
                    window.stalls=[];
                    window.fetch=(url,opts)=>{
                        if(url==='/aivisiory/page-check'||(url==='/aivisiory/url-intake'&&opts.body instanceof FormData)){
                            window.stalls.push(url);
                            return new Promise((_,reject)=>opts.signal?.addEventListener('abort',()=>reject(new Error('timeout'))));
                        }
                        return request(url,opts);
                    };
                    window.restoreFetch=()=>{window.fetch=request;window.setTimeout=original;};
                }""")
                preview.click()
                expect(preview).to_have_attribute('aria-busy','false')
                expect(preview).to_be_enabled()
                expect(text).to_have_value(first)
                expect(save).to_be_disabled()
                expect(page.locator('#workflow-message')).to_have_attribute('role','alert')
                if live.is_disabled():
                    page.locator('#url-list .select-url').first.click()
                live.click()
                expect(live).to_have_attribute('aria-busy','false')
                expect(live).to_be_enabled()
                expect(feedback).to_contain_text({'ru':'историю','uk':'історію','en':'history'}[lang])
                assert page.evaluate('window.stalls')==['/aivisiory/url-intake','/aivisiory/page-check']
                page.evaluate('window.restoreFetch()')
                print('PASS',engine,lang,'timeouts release both forms without automatic retries',flush=True)
                preview.click()
                expect(output).to_contain_text(first)
                expect(save).to_be_enabled()
                check_status.append(429)
                with page.expect_response('**/page-check') as answer:
                    live.click()
                assert answer.value.status==429
                expect(feedback).to_contain_text('15')
                expect(live).to_be_enabled()
                page.locator('#service-pages-shared').evaluate('''el=>{
                    for(let p=el;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true;
                }''')
                shared=page.locator('#shared-page-results')
                expect(shared.locator('button[data-url-id]').first).to_be_visible()
                expect(shared.locator(f'button[data-url="{first}"]')).to_have_count(0)
                delayed(save,second)
                expect(shared.locator(f'button[data-url="{first}"]')).to_have_count(1)
                expect(page.locator(f'#url-list .select-url[data-url="{first}"]')).to_have_count(1)
                expect(page.locator(f'#url-list .select-url[data-url="{second}"]')).to_have_count(0)
                wrong_project=True
                preview.click()
                expect(preview).to_be_enabled()
                expect(output).to_be_empty()
                expect(save).to_be_disabled()
                expect(page.locator('#workflow-message')).to_have_attribute('role','alert')
                page.unroute('**/url-intake',handle_intake)
                print('PASS',engine,lang,'save preserves next draft and wrong project preview is rejected',flush=True)
                # Drop the response only after the real local transaction committed.
                attempts=[]
                def lose_response(route):
                    if 'multipart/form-data' not in route.request.headers.get('content-type',''):
                        return route.continue_()
                    reply=route.fetch()
                    assert reply.ok
                    attempts.append(reply.json()['saved_count'])
                    if attempts==[1]:
                        return route.abort('connectionreset')
                    route.fulfill(response=reply)
                preview.click()
                expect(save).to_be_enabled()
                page.route('**/url-intake',lose_response)
                save.click()
                expect(preview).to_be_enabled()
                expect(text).to_have_value(second)
                expect(save).to_be_disabled()
                expect(page.locator('#workflow-message')).to_have_attribute('role','alert')
                assert attempts==[1]
                preview.click()
                expect(save).to_be_enabled()
                save.click()
                expect(preview).to_be_enabled()
                assert attempts==[1,None,0],attempts
                expect(shared.locator(f'button[data-url="{second}"]')).to_have_count(1)
                expect(page.locator(f'#url-list .select-url[data-url="{second}"]')).to_have_count(1)
                page.unroute('**/url-intake',lose_response)
                print('PASS',engine,lang,'lost save response, explicit retry adds zero duplicates',flush=True)
                # Expire the isolated session while the old preview is open.
                expired=f'https://example.org/{lang}/session-expired'
                text.fill(expired)
                preview.click()
                expect(save).to_be_enabled()
                page.context.clear_cookies()
                with page.expect_response(lambda r:r.url.endswith('/url-intake') and
                        'multipart/form-data' in r.request.headers.get('content-type','')) as blocked:
                    save.click()
                assert blocked.value.status==401,blocked.value.status
                expect(preview).to_be_enabled()
                expect(save).to_be_disabled()
                expect(text).to_have_value(expired)
                expect(output).not_to_contain_text(expired)
                label={'ru':'Войти снова','uk':'Увійти знову','en':'Sign in again'}[lang]
                link=output.get_by_role('link',name=label)
                expect(link).to_have_attribute('target','_blank')
                expect(link).to_have_attribute('rel','noopener noreferrer')
                expect(link).to_have_attribute('href','/aivisiory/login?lang='+lang)
                pending=[]
                page.route('**/url-intake',lambda route:pending.append(route),times=1)
                with page.expect_request('**/url-intake'):
                    preview.click()
                expect(preview).to_be_disabled()
                draft=expired+'-next'
                text.fill(draft)
                held,=pending
                denied=held.fetch()
                assert denied.status==401
                held.fulfill(response=denied)
                expect(preview).to_be_enabled()
                expect(text).to_be_focused()
                expect(text).to_have_value(draft)
                expect(link).to_be_visible()
                # Intercept just this request. Never allow a real network scan.
                check_status.append(401)
                # The page schedules a separate rate-limit read after every
                # check. Let that response finish before changing sessions.
                with page.expect_response(lambda r:r.url.endswith('/url-intake') and
                        'mode=check_availability' in (r.request.post_data or '')) as availability:
                    with page.expect_response('**/page-check') as answer:
                        live.click()
                assert answer.value.status==401
                assert availability.value.status==401
                expect(feedback.get_by_role('link',name=label)).to_be_visible()
                expect(live).to_be_enabled()
                expect(text).to_have_value(draft)
                # Wait for the delayed authentication response and any open
                # inventory refresh before navigating away in WebKit.
                page.wait_for_load_state('networkidle')
                assert not errors,errors
                page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                page.reload()
                page.wait_for_load_state('networkidle')
                expect(page.locator(f'#url-list .select-url[data-url="{expired}"]')).to_have_count(0)
                print('PASS',engine,lang,'expired session returns HTTP 401, keeps URL and refuses save',flush=True)
                assert not errors,errors
                print('PASS',engine,lang,'preview recovers and explicit retry shows rate limit',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
