"""A concurrent recheck must not mix two different orderings during pagination."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright, expect

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/page_language.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_,_=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_context(viewport={'width':375,'height':667}).new_page()
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            def update(command):
                proc.stdin.write(command+'\n')
                proc.stdin.flush()
                assert proc.stdout.readline().strip()=='ok'
            def more():
                with page.expect_response(lambda r:'queue_fragment=1' in r.url) as response:
                    page.locator('.av-page-more').press('Enter')
                assert response.value.ok
                expect(page.locator('#av-page-results')).to_have_attribute('aria-busy','false')
            rows=page.locator('#av-page-results .av-url')
            update('batch')
            for lang,notice in [('ru','Список изменился'),('uk','Список змінився'),('en','The list changed')]:
                url=f'{base}/aivisiory/dashboard?project_id={project}&lang={lang}&queue_search=queue-&queue_sort=date&queue_dir=desc'
                assert page.goto(url).ok
                expect(rows).to_have_count(4)
                before=rows.first.locator(':scope > a').first.get_attribute('href')
                update('recheck')
                more()
                assert rows.count()==4,(lang,rows.count(),page.locator('.av-page-range').inner_text())
                assert notice in page.locator('#av-page-notice').inner_text()
                first=rows.first.locator(':scope > a').first
                assert '/queue-1/' in first.inner_text() and first.get_attribute('href')!=before
                expect(first).to_be_focused()
                assert page.locator('#av-page-query').input_value()=='queue-'
                assert 'queue_sort=date' in page.url and 'queue_revision' not in page.url
                more()
                expect(rows).to_have_count(8)
                assert len(set(rows.evaluate_all('nodes=>nodes.map(n=>n.dataset.pageId)')))==8
                assert page.locator('.av-page-more').count()==0
                assert not errors,errors
                print('PASS',engine,lang,'recheck, fresh first four, append, keyboard focus',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
