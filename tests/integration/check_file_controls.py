"""The two client import buttons must work under the real workspace CSP."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-r',fixture],stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,_,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':320,'height':780})
            page.set_default_timeout(9000)
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.add_init_script("""window.violations=[];
                document.addEventListener('securitypolicyviolation',e=>violations.push(e.effectiveDirective))""")
            for lang,caption in [('ru','Выбрать файл'),('uk','Вибрати файл'),('en','Choose file')]:
                res=page.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}')
                assert res.ok and "style-src 'self'" in res.headers['content-security-policy']
                page.locator('#client-lighthouse').wait_for(state='attached')
                page.locator('#client-lighthouse').evaluate("""e=>{
                    for(let p=e.parentElement;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true;
                }""")
                for width in (320,1280):
                    page.set_viewport_size({'width':width,'height':780})
                    for key in ('client-lighthouse','client-backlinks'):
                        control=page.locator('#'+key)
                        holder=control.locator('..')
                        expect(holder).to_have_text(caption)
                        control.focus()
                        expect(control).to_be_focused()
                        assert control.evaluate("""e=>{
                            const input=e.getBoundingClientRect(),button=e.parentElement.getBoundingClientRect();
                            return !e.hasAttribute('style') && input.width>0 && input.left>=button.left-1 &&
                                input.right<=button.right+1 && button.height>=44 && button.right<=innerWidth+1;
                        }"""),(lang,width,key,control.bounding_box(),holder.bounding_box())
                        with page.expect_file_chooser() as opened:
                            control.press('Enter')
                        assert opened.value.element.get_attribute('id')==key
                        opened.value.set_files([])
                assert page.evaluate('violations')==[],page.evaluate('violations')
                print('PASS',engine,lang,'Lighthouse and backlinks, keyboard, 320/1280, CSP',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
