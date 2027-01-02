"""Mobile service inventory: offline, retry and return to a pending request."""
from pathlib import Path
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
            services=[s['id'] for s in json.loads(Path('config/services.json').read_text())]
            assert len(set(services))==len(services)==35
            for lang,loading,error,empty in [
                ('ru','Загрузка…','Не удалось загрузить список.','Нет страниц'),
                ('ua','Завантаження…','Не вдалося завантажити список.','Немає сторінок'),
                ('en','Loading…','Could not load the list.','No pages found')]:
                ctx=browser.new_context(viewport={'width':375,'height':667})
                ctx.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                page=ctx.new_page()
                errors=[]
                page.on('pageerror',lambda e: errors.append(str(e)))
                page.set_default_timeout(6000)
                page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                assert page.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&focus_service=schema').ok
                panel=page.locator('#service-pages-shared')
                panel.locator('summary').click()
                expect(panel.locator('li').first).to_be_visible()
                draft=panel.locator('form input')
                draft.fill('/pending-'+lang)
                panel.locator('input[type=search]').fill('/nonexistent-for-test')
                expect(panel.get_by_text(empty,exact=True)).to_be_visible()
                # Hold only the delivery of a real MySQL result. A focus event while
                # waiting should queue a second read, never a write or a lost update.
                page.evaluate("""() => {
                    const send=window.fetch;
                    window.calls=[];
                    window.fetch=async (...args)=>{
                        if(args[1]?.body?.get?.('mode')!=='service_pages')return send(...args);
                        const result=await send(...args);
                        calls.push(args[1].body.get('service'));
                        document.body.dataset.reads=calls.length;
                        if(calls.length===1)await new Promise(resolve=>window.resumeList=resolve);
                        return result;
                    };
                }""")
                for service in services:
                    ctx.set_offline(True)
                    page.select_option('#service-select',service)
                    expect(panel.get_by_text(error,exact=True)).to_be_visible()
                    ctx.set_offline(False)
                    page.evaluate('window.calls=[];window.resumeList=null;document.body.dataset.reads=0')
                    panel.locator(':scope > button:not([hidden])').first.click()
                    expect(page.locator('body')).to_have_attribute('data-reads','1')
                    expect(panel.get_by_text(loading,exact=True)).to_be_visible()
                    page.evaluate("""async () => {
                        window.dispatchEvent(new Event('focus'));
                        await new Promise(resolve=>setTimeout(resolve,160));
                        resumeList();
                    }""")
                    expect(panel.get_by_text(empty,exact=True)).to_be_visible()
                    assert not errors,(lang,service,errors)
                    expect(page.locator('body')).to_have_attribute('data-reads','2')
                    expect(panel.get_by_text(empty,exact=True)).to_be_visible()
                    assert page.evaluate('calls')==[service,service],(lang,service)
                    expect(draft).to_have_value('/pending-'+lang)
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
                assert not errors,errors
                print('PASS',engine,lang,len(services),'offline, retry, loading, focus during read, empty result, draft',flush=True)
                ctx.close()
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
