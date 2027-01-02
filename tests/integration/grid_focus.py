"""A late MySQL page must not pull focus back from the search field."""
import json
import os
import subprocess
from playwright.sync_api import expect, sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable database required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']

def check(page, project, lang):
    url=f'{base}/aivisiory/seo-preview?lang={lang}&project_id={project}'
    grid=page.locator('[data-grid="urls_"]')
    field=grid.locator('input[type=search]')
    rows=grid.locator('tbody tr')
    for sort in (True,False):
        for leave in (True,False):
            assert page.goto(url).ok
            expect(grid).to_have_attribute('data-ready','1')
            expect(rows).to_have_count(20)
            control=grid.locator('a[data-grid-sort="date"]' if sort else 'button[data-grid-more]').first
            held=[]
            page.route(base+'/aivisiory/seo-preview?*urls_fragment=1*',lambda route:held.append(route),times=1)
            with page.expect_request(lambda r:'urls_fragment=1' in r.url):
                control.press('Enter')
            expect(grid).to_have_attribute('aria-busy','true')
            if leave:
                field.focus()
            assert len(held)==1
            with page.expect_response(lambda r:'urls_fragment=1' in r.url) as response:
                held[0].continue_()
            assert response.value.ok
            expect(grid).not_to_have_attribute('aria-busy','true')
            expect(rows).to_have_count(20 if sort else 23)
            target=field if leave else (control if sort else rows.nth(20))
            expect(target).to_be_focused(timeout=1800)
    print('PASS',engine,lang,'sort and append, focus retained and restored',flush=True)

with subprocess.Popen([os.environ['PHP_BIN'],'tests/integration/history_links.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_=json.loads(proc.stdout.readline())
        proc.stdin.write('seed-reports\n')
        proc.stdin.flush()
        assert proc.stdout.readline()=='ok\n'
        with sync_playwright() as pw:
            opts={'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}
            browser=getattr(pw,engine).launch(**opts)
            page=browser.new_page(viewport={'width':375,'height':812})
            page.set_default_timeout(6000)
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            for lang in ['ru','ua','en']:
                check(page,project,lang)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=15)==0
