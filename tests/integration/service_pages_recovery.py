"""Recovery must never replay a URL submission or keep links after access expires."""
import json
from urllib.parse import parse_qs
from playwright.sync_api import expect
import os
import subprocess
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
            for lang,empty,retry,login in [
                ('ru','Нет страниц','Обновить список','Войти снова'),
                ('ua','Немає сторінок','Оновити список','Увійти знову'),
                ('en','No pages found','Refresh list','Sign in again')]:
                ctx=browser.new_context(viewport={'width':375,'height':667})
                ctx.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                page=ctx.new_page()
                page.set_default_timeout(6500)
                page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                assert page.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&focus_service=schema').ok
                panel=page.locator('#service-pages-shared')
                panel.locator('summary').click()
                expect(panel.locator('li').first).to_be_visible()
                draft=panel.locator('form input')
                submit=panel.locator('form button')
                search=panel.locator('input[type=search]')
                path='/recovery-'+lang
                search.fill(path)
                expect(panel.get_by_text(empty,exact=True)).to_be_visible()
                search.fill('')
                expect(panel.locator('li').first).to_be_visible()
                draft.fill(path)
                if lang=='ru':
                    # Leave the HTTP request unanswered. The UI must recover by itself.
                    pending=[]
                    def stall(route):
                        if 'mode=save_page' in (route.request.post_data or ''):
                            pending.append(route)
                            return
                        route.continue_()
                    page.route('**/url-intake',stall)
                    submit.press('Enter')
                    expect(submit).to_be_disabled()
                    expect(submit).to_be_enabled(timeout=22000)
                    expect(draft).to_be_focused()
                    expect(draft).to_have_value(path)
                    expect(panel.locator('form + [role=status]')).to_contain_text('Нет подтверждения')
                    assert len(pending)==1
                    pending[0].abort()
                    page.unroute('**/url-intake',stall)
                    print('PASS',engine,lang,'save timeout with no replay, focus and URL preserved',flush=True)
                # Simulate the response disappearing after the transaction committed.
                saved=[]
                def disconnect(route):
                    if 'mode=save_page' not in (route.request.post_data or ''):
                        return route.continue_()
                    response=route.fetch()
                    saved.append(response.json()['added'])
                    route.abort()
                page.route('**/url-intake',disconnect)
                submit.click()
                expect(submit).to_be_enabled()
                assert saved==[True]
                expect(draft).to_have_value(path)
                ctx.set_offline(True)
                search.fill(path)
                reload_list=panel.get_by_role('button',name=retry)
                expect(reload_list).to_be_visible()
                ctx.set_offline(False)
                reload_list.click()
                expect(panel.locator('li').filter(has_text=path)).to_have_count(1)
                assert saved==[True]
                expect(draft).to_have_value(path)
                page.unroute('**/url-intake',disconnect)
                # A refresh after a failed "show more" must restore the requested
                # batch. A failed save or an edited filter must never reuse it.
                prefix='/window-'+lang+'-'
                addresses=[prefix+str(i) for i in range(23)]
                csrf=page.input_value('#intake-form [name=csrf]')
                batch=page.request.post(base+'/aivisiory/url-intake',form={
                    'project_id':project,'csrf':csrf,'mode':'save','urls':'\n'.join(addresses)})
                assert batch.ok and batch.json()['saved_count']==23
                search.fill(prefix)
                rows=panel.locator('li button')
                expect(rows).to_have_count(10)
                more=panel.get_by_role('button',name={'ru':'Показать ещё','ua':'Показати ще','en':'Show more'}[lang])
                resume=panel.get_by_role('button',name={'ru':'Повторить загрузку','ua':'Повторити завантаження','en':'Retry loading'}[lang])
                # A bad row or cursor must leave the old page and retry position intact.
                for fault in ('duplicate','cursor','missing'):
                    def damage(route):
                        params=parse_qs(route.request.post_data or '')
                        if params.get('mode')!=['service_pages'] or params.get('cursor')==['0']:
                            return route.continue_()
                        reply=route.fetch()
                        data=reply.json()
                        assert reply.ok and len(data['rows'])==10 and data['next']
                        if fault=='duplicate':
                            data['rows'][1]=data['rows'][0]
                        elif fault=='cursor':
                            data['next']=data['rows'][1]['id']
                        else:
                            del data['rows'][3]['url']
                        route.fulfill(response=reply,json=data)
                    page.route('**/url-intake',damage)
                    old=rows.all_text_contents()
                    more.press('Enter')
                    expect(resume).to_be_focused()
                    assert rows.all_text_contents()==old and draft.input_value()==path
                    page.unroute('**/url-intake',damage)
                print('PASS',engine,lang,'invalid rows and cursor rejected before append',flush=True)
                def interrupt_more(route):
                    params=parse_qs(route.request.post_data or '')
                    if params.get('mode')==['service_pages'] and params.get('cursor')!=['0']:
                        return route.abort()
                    route.continue_()
                page.route('**/url-intake',interrupt_more)
                more.press('Enter')
                expect(resume).to_be_focused()
                expect(rows).to_have_count(10)
                page.unroute('**/url-intake',interrupt_more)
                resume.press('Enter')
                expect(rows).to_have_count(20)
                expect(rows.nth(10)).to_be_focused()
                expect(search).to_have_value(prefix)
                expect(draft).to_have_value(path)
                page.route('**/url-intake',interrupt_more)
                more.press('Enter')
                expect(resume).to_be_focused()
                page.unroute('**/url-intake',interrupt_more)
                resume.press('Enter')
                expect(rows).to_have_count(23)
                expect(rows.nth(20)).to_be_focused()
                assert rows.all_text_contents()==['https://large.example'+v for v in reversed(addresses)]
                expect(more).to_be_hidden()
                panel.locator('select').select_option('old')
                expect(rows.first).to_have_text('https://large.example'+addresses[0])
                page.route('**/url-intake',interrupt_more)
                more.press('Enter')
                expect(resume).to_be_focused()
                page.unroute('**/url-intake',interrupt_more)
                search.fill(path)
                expect(rows).to_have_count(1)
                expect(rows.first).to_have_text('https://large.example'+path)
                expect(resume).to_be_hidden()
                expect(draft).to_have_value(path)
                print('PASS',engine,lang,'interrupted pagination 10/20/23, focus, unique URLs, filter reset',flush=True)
                ctx.clear_cookies()
                draft.fill('/expired')
                with page.expect_response(lambda r:r.url.endswith('/url-intake') and 'mode=save_page' in (r.request.post_data or '')) as response:
                    submit.click()
                assert response.value.status==401
                expect(panel.locator('li')).to_have_count(0)
                expect(panel.get_by_role('link',name=login)).to_have_attribute('target','_blank')
                expect(draft).to_have_value('/expired')
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                print('PASS',engine,lang,'offline recovery, no replay, real HTTP 401, preserved draft',flush=True)
                ctx.close()
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
