"""A late MySQL page must not pull focus back from the search field."""
import json
import os
import re
from urllib.parse import parse_qs, urlsplit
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
    # A query must find the last address even when the first 20 are the only loaded rows.
    assert page.goto(url+'&urls_sort=url&urls_dir=asc').ok
    expect(rows).to_have_count(20)
    more=grid.locator('button[data-grid-more]')
    feedback=grid.locator('.aiv-grid-feedback')
    fragment=lambda u:'urls_fragment=1' in u
    def update(action):
        with page.expect_response(lambda r:fragment(r.url)) as response:
            action()
        assert response.value.ok
        expect(grid).not_to_have_attribute('aria-busy','true')
        return parse_qs(urlsplit(response.value.url).query)
    # Corrupt only the second chunk. The first 20 and their controls must survive.
    def duplicate(route):
        response=route.fetch()
        body=response.text()
        ids=re.findall(r'data-row-id="([0-9]+)"',body)
        assert len(set(ids))==3
        route.fulfill(response=response,body=body.replace('data-row-id="'+ids[2]+'"','data-row-id="'+ids[0]+'"'))
    page.route(fragment,duplicate,times=1)
    rows.first.locator('.batch-url').check()
    ids=rows.evaluate_all('rows=>rows.map(r=>r.dataset.rowId)')
    update(more.click)
    assert rows.evaluate_all('rows=>rows.map(r=>r.dataset.rowId)')==ids, 'duplicate chunk changed list'
    expect(rows.first.locator('.batch-url')).to_be_checked()
    expect(feedback).to_have_text(grid.get_attribute('data-failed'))
    expect(more).to_be_enabled()
    def truncated(route):
        response=route.fetch()
        body,n=re.subn(r'<tr data-row-id="[^"]+".*?</tr>','',response.text(),count=1,flags=re.S)
        assert n==1
        route.fulfill(response=response,body=body)
    page.route(fragment,truncated,times=1)
    update(lambda:more.press('Enter'))
    assert rows.evaluate_all('rows=>rows.map(r=>r.dataset.rowId)')==ids, 'short chunk changed list'
    expect(more).to_be_focused()
    expect(feedback).to_have_text(grid.get_attribute('data-failed'))
    update(lambda:more.press('Enter'))
    expect(rows).to_have_count(23)
    assert len(set(rows.evaluate_all('rows=>rows.map(r=>r.dataset.rowId)')))==23
    expect(rows.first.locator('.batch-url')).to_be_checked()
    print('PASS duplicate recovery',engine,lang,flush=True)
    assert page.goto(url+'&urls_sort=url&urls_dir=asc').ok
    expect(rows).to_have_count(20)
    assert '/parts/23/' not in grid.inner_text()
    update(lambda:field.fill('/parts/23/'))
    expect(rows).to_have_count(1)
    expect(rows.first).to_contain_text('/parts/23/')
    update(lambda:field.fill('Київ_Ёжик%'))
    expect(rows).to_have_count(0)
    clear=grid.locator('[data-grid-clear]')
    expect(clear).to_have_text({'ru':'Сбросить поиск','ua':'Скинути пошук','en':'Clear search'}[lang])
    href=clear.get_attribute('href')
    assert 'urls_q=' not in href and 'urls_page=' not in href
    query=update(lambda:clear.press('Enter'))
    assert query['urls_sort']==['url'] and query['urls_dir']==['asc'] and 'urls_q' not in query
    expect(field).to_have_value('')
    expect(field).to_be_focused()
    expect(rows).to_have_count(20)
    assert rows.evaluate_all('rows=>rows.map(r=>r.dataset.rowId)')==ids
    expect(clear).to_have_count(0)
    print('PASS clear search',engine,lang,flush=True)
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
