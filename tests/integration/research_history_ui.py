"""Project menu, authenticated imports, private snapshots and scheduling on loopback."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Isolated test required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
script=fixture.replace(r'echo json_encode([$sid,$csrf,$f->projects[0]])."\n";',
                       'fwrite(STDOUT,json_encode([$sid,$csrf,$f->projects[0]]).PHP_EOL);')
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','-r',script],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,csrf,p=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            page=browser.new_page(accept_downloads=True,viewport={'width':375,'height':812})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.set_default_timeout(7000)
            page.add_init_script(path=os.environ['AXE_SCRIPT'])
            page.route('**/*',lambda route: route.continue_() if route.request.url.startswith(base+'/') else route.abort())
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            for lang in ('ru','en','ua'):
                url=f'{base}/aivisiory/analysis-workspace?project_id={p}&lang={lang}'
                assert page.goto(f'{base}/aivisiory/dashboard?project_id={p}&lang={lang}').ok
                page.locator('.account-links summary').click()
                assert page.locator('.account-links nav').is_visible()
                page.locator('.account-links summary').click()
                page.locator('.workspace-nav a[href*="analysis-workspace"]').first.click()
                from urllib.parse import urlparse,parse_qs
                assert parse_qs(urlparse(page.url).query)['project_id']==[str(p)]
                page.locator('#project-jump summary').click()
                page.locator('#project-jump summary').press('Escape')
                assert not page.locator('#project-jump[open]').count()
                page.locator('#project-jump summary').click()
                page.locator('#project-jump a[href="#page-intake"]').click()
                assert page.locator('#page-intake:focus').count()==1
                assert not page.locator('#project-jump[open]').count()
                assert page.goto(url).ok
                page.locator('#seo-menu summary').first.click()
                search=page.locator('#service-search')
                search.fill('GSC')
                assert page.locator('#seo-menu [data-service=gsc]').is_visible()
                search.fill('no-such-service-123')
                assert page.locator('#seo-menu a:visible').count()==0
                search.press('Escape')
                assert page.locator('#seo-menu a:visible').count()==88
                for number in (50,73):
                    link=url+'&market=1&device=1&research='+str(number)
                    assert page.goto(link).ok
                    assert 'DEMO' in page.inner_text('#report-context') and page.locator('#private-history').is_visible()
                    assert page.request.post(link,form={'csrf':'bad'}).status==403
                    page.locator('#private-history summary').first.click()
                    page.fill('#private-history [name=label]','Example '+lang)
                    body=(b'keyword,target,volume\nbike,https://large.example/guide,350' if number==50 else
                          json.dumps([dict(system='Manual',mode='search',market='US',language='en',model='test',date='2026-01-01',
                              prompt='Bike?',version=1,text='Sample',commercial=True,recommended=False,entities=[],links=None)]).encode())
                    page.locator('[name=snapshot]').set_input_files(dict(name='data.txt',mimeType='text/plain',buffer=body))
                    with page.expect_navigation() as nav:
                        page.locator('#private-history form button').first.click()
                    assert nav.value.ok and 'version=' in page.url,nav.value.status
                    page.reload()
                    assert page.locator('#report-filters [name=market]').input_value()=='1'
                    assert page.locator('#report-filters [name=device]').input_value()=='1'
                    assert ('bike' if number==50 else 'Sample') in page.inner_text('.history-lines')
                    page.locator('#private-history details').evaluate_all('list=>list.forEach(d=>d.open=true)')
                    for width in (320,1280):
                        page.set_viewport_size({'width':width,'height':820})
                        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),(lang,width,number)
                        issues=page.evaluate("""async()=> (await axe.run('#private-history',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}})).violations.map(v=>[v.id,v.nodes.map(n=>n.target)])""")
                        assert not issues,issues
                    if number==50:
                        page.fill('#list-tag','City bikes')
                        with page.expect_navigation():
                            page.click('#keep-list')
                        assert 'DEMO · City bikes' in page.inner_text('#private-history')
                        assert 'buy city bike' in page.inner_text('.history-lines')
                    if number==73:
                        page.select_option('[name=interval]','7')
                        with page.expect_navigation():
                            page.locator('#private-history form button').last.click()
                        assert 'UTC' in page.locator('#private-history').text_content()
            assert not errors,errors
            print('PASS history UI')
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=12)!=0:
            raise RuntimeError('Fixture cleanup failed')
