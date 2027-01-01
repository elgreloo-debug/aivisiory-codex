"""Compare concurrent keyword edits against the real MySQL revision before saving."""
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
            ctx=browser.new_context(viewport={'width':375,'height':667})
            ctx.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            ctx.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            a,b=ctx.new_page(),ctx.new_page()
            def opened(page,lang):
                page.set_default_timeout(7000)
                url=f'{base}/aivisiory/analysis-workspace?project_id={project}&url_id={page_id}&lang={lang}#page-keywords'
                assert page.goto(url).ok
                expect(page.locator('#pk-terms')).to_be_enabled()
            def save(page,terms,status=200):
                page.fill('#pk-terms',terms)
                with page.expect_response(lambda r:'page_keywords=1' in r.url and r.request.method=='POST') as res:
                    page.click('#pk-save')
                assert res.value.status==status
                expect(page.locator('#pk-form')).to_have_attribute('aria-busy','false')
                return res.value
            for lang,caption in [('ru','Сравнить версии'),('ua','Порівняти версії'),('en','Compare versions')]:
                opened(a,lang)
                save(a,'Oil filter\nBrake pads')
                opened(b,lang)
                saved=save(a,'Oil filter\nAir filter')
                draft='Oil filter\nBrake pads\nAIR FILTER\nSpark plug'
                save(b,draft,409)
                expect(b.locator('#pk-save')).to_be_disabled()
                b.get_by_role('button',name=caption).click()
                expect(b.locator('#pk-saved-copy')).to_have_value('Oil filter\nAir filter')
                expect(b.locator('#pk-terms')).to_have_value(draft)
                expect(b.locator('#pk-additions li')).to_have_text(['Spark plug'])
                assert b.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                b.locator('#pk-merge').press('Enter')
                merged='Oil filter\nAir filter\nSpark plug'
                expect(b.locator('#pk-terms')).to_have_value(merged)
                expect(b.locator('#pk-terms')).to_be_focused()
                assert ctx.request.get(saved.url).json()['revision']==saved.json()['revision']
                # A third writer wins until the user explicitly compares again.
                save(a,'Oil filter\nAir filter\nFuel pump')
                save(b,merged,409)
                b.get_by_role('button',name=caption).click()
                b.locator('#pk-merge').click()
                final='Oil filter\nAir filter\nFuel pump\nSpark plug'
                expect(b.locator('#pk-terms')).to_have_value(final)
                assert [x['term'] for x in save(b,final).json()['keywords']]==final.splitlines()
                assert b.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                print('PASS',engine,lang,'merge without rollback, duplicates or automatic writes',flush=True)
            opened(a,'ru')
            full='\n'.join('Part '+str(i) for i in range(50))
            save(a,full)
            save(b,final+'\nnew',409)
            b.locator('#pk-compare').click()
            expect(b.locator('#pk-saved-copy')).to_have_value(full)
            expect(b.locator('#pk-merge')).to_be_disabled()
            expect(b.locator('#pk-terms')).to_have_value(final+'\nnew')
            # Rejecting the next comparison must clear all private text.
            b.route('**/analysis-workspace?*',lambda route:route.fulfill(status=403,body='{}'))
            b.locator('#pk-compare').click()
            expect(b.locator('#pk-comparison')).to_be_hidden()
            expect(b.locator('#pk-saved-copy')).to_have_value('')
            expect(b.locator('#pk-additions li')).to_have_count(0)
            expect(b.locator('#pk-terms')).to_have_value('')
            print('PASS 50-phrase cap, full editor and draft preserved',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
