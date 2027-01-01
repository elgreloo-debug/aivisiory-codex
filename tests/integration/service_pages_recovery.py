"""Recovery must never replay a URL submission or keep links after access expires."""
import json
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
