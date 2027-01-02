"""A concurrent recheck must not mix two different orderings during pagination."""
import json
import re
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
            def fail_next():
                page.evaluate("""() => {
                    const original=window.fetch;
                    window.fetch=(url,options)=>{
                        if(!String(url).includes('queue_fragment=1'))return original(url,options);
                        window.fetch=original;
                        return Promise.resolve(new Response(null,{status:503}));
                    };
                }""")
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
                # A truncated or duplicated row must not consume page 2.
                retry=page.locator('#av-page-notice button')
                for defect in ('duplicate','missing'):
                    def corrupt(route):
                        reply=route.fetch()
                        data=reply.json()
                        ids=re.findall(r'data-page-id="([0-9]+)"',data['html'])
                        assert len(ids)==4,ids
                        data['html']=data['html'].replace('data-page-id="'+ids[1]+'"',
                            'data-page-id="'+ids[0]+'"' if defect=='duplicate' else '',1)
                        route.fulfill(response=reply,json=data)
                    page.route('**/*queue_fragment=1*',corrupt,times=1)
                    old=rows.all_inner_texts()
                    more()
                    assert rows.all_inner_texts()==old,(lang,defect,len(old),rows.count())
                    expect(retry).to_be_visible()
                    expect(page.locator('.av-page-more')).to_be_visible()
                retry.press('Enter')
                expect(rows).to_have_count(8)
                print('PASS',engine,lang,'partial and duplicate batches rejected, retry delivered all URLs',flush=True)
                assert len(set(rows.evaluate_all('nodes=>nodes.map(n=>n.dataset.pageId)')))==8
                assert page.locator('.av-page-more').count()==0
                assert not errors,errors
                retry=page.locator('#av-page-notice button')
                for selector,query,count in [
                    ('[data-queue-nav="sort"][data-key="url"]','queue_sort=url',4),
                    ('.av-page-more','queue_page=2',8),
                    ('[data-queue-nav="filter"][data-key="pending"]','queue=pending',0),
                ]:
                    previous=page.url
                    old=rows.all_inner_texts()
                    fail_next()
                    page.locator(selector).press('Enter')
                    expect(page.locator('#av-page-notice')).to_have_attribute('data-error','true')
                    assert page.url==previous and rows.all_inner_texts()==old
                    for key in ['queue_sort','queue','queue_dir']:
                        value=page.locator(f'#av-page-search [name="{key}"]').input_value()
                        assert page.evaluate("key=>new URL(location.href).searchParams.get(key)",key)==value,key
                    expect(retry).to_be_visible()
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                    with page.expect_response(lambda r:'queue_fragment=1' in r.url) as retried:
                        retry.press('Enter')
                    assert retried.value.ok and query in retried.value.url
                    expect(rows).to_have_count(count)
                    expect(retry).to_have_count(0)
                    if count:
                        assert len(set(rows.evaluate_all('nodes=>nodes.map(n=>n.dataset.pageId)')))==count
                    else:
                        expect(page.locator(selector)).to_be_focused()
                page.locator('[data-queue-nav="filter"][data-key="all"]').press('Enter')
                expect(rows).to_have_count(4)
                fail_next()
                search=page.locator('#av-page-query')
                search.fill('queue-2/')
                expect(retry).to_have_text({'ru':'Повторить','uk':'Повторити','en':'Retry'}[lang])
                expect(rows).to_have_count(4)
                retry.press('Enter')
                expect(rows).to_have_count(1)
                expect(rows.first).to_contain_text('/queue-2/')
                expect(search).to_be_focused()
                expect(retry).to_have_count(0)
                assert not errors,errors
                print('PASS',engine,lang,'retry sort, append, empty filter and search',flush=True)
                print('PASS',engine,lang,'recheck, fresh first four, append, keyboard focus',flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
