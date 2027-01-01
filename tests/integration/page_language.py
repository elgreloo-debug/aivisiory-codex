"""Check project warnings without manual page comparison."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/page_language.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,target=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_context(viewport={'width':375,'height':667}).new_page()
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            for lang,label,hint in [('ru','Дубль текста','Проверьте перевод'),('uk','Дубль тексту','Перевірте переклад'),('en','Duplicate text','Check translation')]:
                url=f'{base}/aivisiory/dashboard?project_id={project}&lang={lang}'
                assert page.goto(url).ok
                page.locator('.av-language').wait_for(state='attached')
                row=page.locator(f'.av-url[data-page-id="{target}"]')
                assert row.locator('a.page-warning').inner_text()==label+' · /contacts/ →'
                assert hint in row.locator('span.page-warning').inner_text()
                assert page.locator('.av-url .page-warning').count()==3
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                assert page.goto(url+'&queue_search=ru%2Fcontacts').ok
                assert page.locator('.av-url').count()==1 and row.locator('.page-warning').count()==2
                assert not errors,errors
                print('PASS',engine,lang,'automatic duplicate and language warnings, filtered URL',flush=True)
            proc.stdin.write('partial\n')
            proc.stdin.flush()
            assert proc.stdout.readline().strip()=='ok'
            assert page.goto(url).ok
            assert row.locator('span.page-warning').count()==1 and not page.locator('a.page-warning').count()
            for cmd in ['stale','fixed']:
                proc.stdin.write(cmd+'\n')
                proc.stdin.flush()
                assert proc.stdout.readline().strip()=='ok'
                assert page.goto(url).ok
                assert page.locator('.av-url').count()==4 and not page.locator('.page-warning').count()
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
