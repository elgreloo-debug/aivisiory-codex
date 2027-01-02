"""Project menu, authenticated imports, private snapshots and scheduling on loopback."""
import csv
import io
import json
import os
import subprocess
from playwright.sync_api import expect, sync_playwright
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
                dashboard=page.url
                page.set_viewport_size({'width':1366,'height':850})
                assert page.locator('.client-rail [aria-current=page]').is_visible()
                issues=page.evaluate("async()=> (await axe.run('.client-rail')).violations.map(v=>v.id)")
                assert not issues,issues
                page.locator(".client-rail .v-shortcuts > summary").click()
                page.locator('.client-rail a[href="#recent-reports"]').click()
                assert page.evaluate("document.activeElement.id==='recent-reports'")
                page.locator('.go-audit').click()
                assert f'project_id={p}' in page.url and ('lang='+('uk' if lang=='ua' else lang)) in page.url
                page.locator(".client-rail .v-shortcuts > summary").click()
                page.locator('.client-rail a[href="#seo-menu"]').click()
                assert page.locator('#seo-menu details[open]').count()
                page.set_viewport_size({'width':375,'height':812})
                assert page.goto(dashboard).ok
                page.locator('.account-links summary').click()
                assert page.locator('.account-links nav').is_visible()
                page.locator('.account-links summary').press('Escape')
                assert not page.locator('.account-links[open]').count()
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
                for kind in range(10,22):
                    route=f'{base}/aivisiory/analysis-workspace?project_id={p}&lang={lang}&study={kind}'
                    response=page.goto(route)
                    assert response.ok,(kind,response.status,page.inner_text('body')[:120])
                    assert page.locator('#results tbody tr').count()>=1
                    if kind==11:
                        assert page.locator('.study-focus').count()==1
                        with page.expect_navigation(wait_until='load'):
                            page.click('.study-focus a')
                        assert 'focus=review' in page.url and page.locator('#results tbody tr').count()==1
                        with page.expect_navigation(wait_until='load'):
                            page.click('.study-focus a')
                        assert 'focus=review' not in page.url and page.locator('#results tbody tr').count()==2
                    if kind==21:
                        page.select_option('#location','1')
                        assert 'Manchester' in page.inner_text('#results tbody tr:visible')
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
                    page.fill('#filter','nothing-never-here')
                    assert not page.locator('#results tbody tr:visible').count(), (lang,kind,page.input_value('#filter'),page.inner_text('#count'))
                    assert page.inner_text('#count').startswith('0 / ')
                    if kind==11:
                        page.evaluate('''()=>{document.querySelector('#filter').value='';
                            window.dispatchEvent(new Event('pageshow'))}''')
                        assert page.locator('#study-grid tbody tr:visible').count()==2
                    page.fill('#filter','')
                    if kind==10 and lang=='ru':
                        payload=page.input_value('[name=rows]')
                        token=page.input_value('#save [name=csrf]')
                        assert page.request.post(route,form={'label':'test','rows':payload}).status==403
                        bad=json.loads(payload)
                        bad[0]['target']='https://foreign.example/'
                        assert page.request.post(route,form={'csrf':token,'label':'test','rows':json.dumps(bad)}).status==422
                        assert page.request.get(route+'&research=50').status==422
                    if kind==21 and lang=='ru':
                        token=page.input_value('#save [name=csrf]')
                        assert page.request.post(route,form={'csrf':token,'label':'test','rows':page.input_value('[name=rows]')}).status==422
                    if lang=='ru' or kind in (10,13):
                        page.locator('#import summary').click()
                        if kind==21:page.check('[name=owner]')
                        if kind==10:
                            page.locator('#fields input').first.wait_for()
                            page.click('#add')
                            assert len(json.loads(page.input_value('[name=rows]')))==3
                            page.click('#remove')
                            page.click('.study-columns summary')
                            page.locator('.study-columns input').first.uncheck()
                            assert page.locator('#study-grid th[hidden]').count()==1
                            with page.expect_download() as export:
                                page.click('#csv')
                            data=export.value.path().read_text(encoding='utf-8-sig')
                            assert 'coffee' in data
                            expected=page.locator('#study-grid thead th:not([hidden])').count()
                            assert all(len(row)==expected for row in csv.reader(io.StringIO(data)))
                            page.click('#all-columns')
                            assert not page.locator('#study-grid th[hidden]').count()
                        page.fill('[name=label]','<b>Unsafe</b>')
                        with page.expect_navigation():
                            page.locator('#save button:not([type])').click()
                        assert 'version=' in page.url,(kind,page.url,page.inner_text('body')[:100])
                        assert '<b>Unsafe</b>' in page.inner_text('#results h2')
                        assert not page.locator('#results h2 b').count()
                        if kind==21 and lang=='ru':
                            location=json.loads(page.input_value('[name=rows]'))[0]
                            branches=[dict(location,branch=f'Store-{i:03}',location=f'locations/{9000+i}') for i in range(58)]
                            response=page.request.post(route,form={'csrf':token,'label':'Branches',
                                'owner':'yes','rows':json.dumps(branches)})
                            assert response.ok and 'version=' in response.url
                            page.goto(response.url)
                            expect(page.locator('#study-grid [data-grid-count]')).to_have_text('1–25 / 58')
                            assert not page.locator('#location').count()
                            assert page.input_value('[name=rows]')==''
                            page.click('#study-grid [data-grid-more]')
                            expect(page.locator('#study-grid [data-grid-count]')).to_have_text('1–50 / 58')
                            page.fill('#study-grid [name=grid_q]','locations/9057')
                            expect(page.locator('#study-grid [data-grid-count]')).to_have_text('1–1 / 1')
                            assert 'Store-057' in page.inner_text('#study-grid tbody')
                            page.fill('#study-grid [name=grid_q]','')
                            expect(page.locator('#study-grid [data-grid-count]')).to_have_text('1–25 / 58')
                            order=page.locator('th[data-key=branch] [data-grid-sort]')
                            order.click()
                            page.locator('th[data-key=branch][aria-sort=ascending]').wait_for()
                            order.click()
                            page.locator('th[data-key=branch][aria-sort=descending]').wait_for()
                            assert 'Store-057' in page.locator('#study-grid tbody tr').first.inner_text()
                            page.click('#import summary')
                            page.fill('#save [name=rows]','draft')
                            assert not page.locator('[data-study-source]').is_visible()
                            page.fill('#save [name=rows]','')
                            with page.expect_navigation():
                                page.click('[data-study-source] a')
                            assert len(json.loads(page.input_value('#save [name=rows]')))==58
                            assert page.locator('#import[open]').count()==1
                            print('PASS 58 branches, lazy source, draft, search, ordering and paging')
                        if kind==16 and lang=='ru':
                            from urllib.parse import parse_qs, urlsplit
                            previous=parse_qs(urlsplit(page.url).query)['version'][0]
                            observation=json.loads(page.input_value('[name=rows]'))[1]
                            observation.update(complete=True,actual=800)
                            response=page.request.post(route,form={'csrf':page.input_value('#save [name=csrf]'),
                                'label':'actual visits','rows':json.dumps([observation])})
                            assert response.ok and 'version=' in response.url
                            page.goto(response.url)
                            page.locator('#versions').evaluate('(el)=>el.open=true')
                            with page.expect_navigation(wait_until='domcontentloaded') as nav:
                                page.locator(f'#versions a[href*="forecast_version={previous}#"]').click()
                            assert nav.value.ok and parse_qs(urlsplit(page.url).query)['forecast_version']==[previous]
                            panel=page.locator('#traffic-check[open]')
                            expect(panel.locator('dd')).to_have_text(['200','200','25%','0 / 1'])
                            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
                        if kind==10 and lang=='ru':
                            page.click('#import summary')
                            row=json.loads(page.input_value('[name=rows]'))[0]
                            batch=[dict(row,query=f'topic-{i}') for i in range(501)]
                            batch[-1]['url']='https://wrong.example/'
                            page.fill('[name=rows]',json.dumps(batch))
                            page.locator('#save button:not([type])').click()
                            page.locator('#upload-error').wait_for()
                            assert '500 / 501' in page.inner_text('#batch-status')
                            with page.expect_navigation(wait_until='load') as saved_batch:
                                page.click('#upload-error a')
                            listing=saved_batch.value
                            assert listing and listing.ok,(listing.status if listing else None,page.url,page.inner_text('body')[:120])
                            assert page.locator('#study-grid tbody tr').count()==25,(
                                page.url,page.locator('#study-grid tbody tr').count(),page.locator('#results tbody tr').count(),
                                page.locator('[data-grid-count]').all_text_contents(),page.locator('#results h2').all_text_contents())
                            assert page.inner_text('#study-grid [data-grid-count]')=='1–25 / 500'
                            # This is a saved version. Search every calculated row without sending draft changes.
                            list_url=page.url
                            page.evaluate("document.querySelector('#save [name=label]').value='private-draft-marker'")
                            page.click('.study-columns summary')
                            page.locator('.study-columns input').first.uncheck()
                            with page.expect_response(lambda r:'grid_fragment=1' in r.url) as fragment:
                                page.fill('#study-grid input[name=grid_q]','topic-499')
                            part=fragment.value
                            assert part.ok and part.request.method=='GET' and 'private-draft-marker' not in part.url
                            assert '<html' not in part.text() and 'name="csrf"' not in part.text()
                            expect(page.locator('#study-grid [data-grid-count]')).to_have_text('1–1 / 1')
                            assert page.locator('#study-grid tbody tr').count()==1
                            assert page.inner_text('#study-grid tbody td:first-child')=='topic-499'
                            assert page.locator('#study-grid th[hidden]').count()==1
                            page.fill('#study-grid input[name=grid_q]','')
                            expect(page.locator('#study-grid [data-grid-count]')).to_have_text('1–25 / 500')
                            page.click('#study-grid [data-grid-sort=c0]')
                            page.locator('#study-grid th[aria-sort=ascending]').wait_for()
                            page.click('#study-grid [data-grid-sort=c0]')
                            page.locator('#study-grid th[aria-sort=descending]').wait_for()
                            keys=page.locator('#study-grid tbody td:first-child')
                            assert keys.all_text_contents()==sorted((f'topic-{i}' for i in range(500)),reverse=True)[:25]
                            page.click('#study-grid button.grid-more')
                            expect(page.locator('#study-grid tbody tr')).to_have_count(50)
                            assert keys.all_text_contents()==sorted((f'topic-{i}' for i in range(500)),reverse=True)[:50]
                            assert page.inner_text('#study-grid [data-grid-count]')=='1–50 / 500'
                            assert page.locator('#study-grid td[hidden]').count()==50
                            assert page.url==list_url and page.input_value('#save [name=label]')=='private-draft-marker'
                            with page.expect_download() as export:
                                page.click('#csv')
                            contents=export.value.path().read_text(encoding='utf-8-sig')
                            saved=list(csv.reader(io.StringIO(contents)))
                            assert len(saved)==51 and [r[0] for r in saved[1:]]==keys.all_text_contents()
                            width=page.locator('#study-grid th:not([hidden])').count()
                            assert all(len(r)==width for r in saved)
                            assert not any('↓' in value or '↕' in value for value in saved[0])
                            page.click('#all-columns')
                            page.click('#import summary')
                            page.fill('[name=label]','Updated topics')
                            page.fill('[name=rows]',json.dumps([dict(row,query='topic-500')]))
                            page.check('[name=append]')
                            with page.expect_navigation():
                                page.locator('#save button:not([type])').click()
                            assert page.inner_text('#study-grid [data-grid-count]').endswith(' / 501')
                            for n in (500,501):
                                from urllib.parse import urlsplit,parse_qsl,urlencode
                                link=urlsplit(page.url)
                                params=dict(parse_qsl(link.query),grid_page=str((n-1)//25+1),grid_blocks='1')
                                assert page.goto(link._replace(query=urlencode(params)).geturl()).ok
                                assert page.locator('#results tbody tr').count()==(25 if n==500 else 1)
                            page.goto(route)
                        if kind==13:
                            page.locator('#disavow-review > summary').click()
                            page.check('[name="disavow[]"]')
                            page.check('[name=confirm]')
                            with page.expect_download() as dl:
                                page.locator('button:has-text("TXT")').click()
                            assert dl.value.path().read_text()=='domain:review.example\n'
                            original=page.url
                            row=json.loads(page.input_value('#save [name=rows]'))[0]
                            token=page.input_value('#save [name=csrf]')
                            hosts=[dict(row,source=f'https://out-{i:03}.example/one') for i in reversed(range(53))]
                            hosts.extend([dict(row,source='https://OUT-000.example/two'),dict(row,source=row['target'])])
                            saved=page.request.post(route,form={'csrf':token,'label':'Domain list','rows':json.dumps(hosts)})
                            assert saved.ok and 'version=' in saved.url
                            assert page.goto(saved.url).ok
                            review=page.locator('#disavow-review')
                            review.locator('summary').first.click()
                            boxes=review.locator('[name="disavow[]"]')
                            expect(boxes).to_have_count(25)
                            expect(review.locator('[data-grid-count]')).to_have_text('1–25 / 53')
                            assert boxes.first.input_value()=='out-000.example'
                            boxes.first.check()
                            with page.expect_response(lambda r:'disavow_fragment=1' in r.url) as fragment:
                                review.locator('[data-grid-more]').click()
                            body=fragment.value.text()
                            assert fragment.value.ok and body.count('name="disavow[]"')==25
                            assert '<html' not in body and 'name="csrf"' not in body and 'out-052.example' not in body
                            expect(boxes).to_have_count(50)
                            expect(boxes.first).to_be_checked()
                            search=review.locator('input[name=disavow_q]')
                            search.fill('out-052')
                            expect(boxes).to_have_count(1)
                            boxes.first.check()
                            search.fill('')
                            expect(boxes).to_have_count(25)
                            expect(boxes.first).to_be_checked()
                            review.locator('[data-grid-sort=domain]').click()
                            expect(review.locator('[aria-sort=descending]')).to_have_count(1)
                            expect(boxes.first).to_have_value('out-052.example')
                            expect(boxes.first).to_be_checked()
                            expect(review.locator('output')).to_have_text('2')
                            review.locator('[name=confirm]').check()
                            with page.expect_download() as exported:
                                review.locator('button:has-text("TXT")').click()
                            assert exported.value.path().read_text()=='domain:out-000.example\ndomain:out-052.example\n'
                            review.locator('[data-clear]').click()
                            expect(review.locator('output')).to_have_text('0')
                            expect(review.locator('[name=confirm]')).not_to_be_checked()
                            assert page.request.post(saved.url,form={'csrf':token,'confirm':'yes','disavow_json':'["other.test"]'}).status==422
                            assert page.request.post(saved.url,form={'confirm':'yes','disavow_json':'["out-000.example"]'}).status==403
                            assert page.request.get(route+'&disavow_fragment=1').status==422
                            assert page.request.get(saved.url.split('#')[0]+'&disavow_fragment=1&grid_fragment=1').status==422
                            # When a session expires a previously confirmed TXT must not remain downloadable.
                            boxes.first.check()
                            review.locator('[name=confirm]').check()
                            failed=lambda url:'disavow_fragment=1' in url
                            confirmation=review.locator('[name=confirm]').element_handle()
                            denial=401 if lang=='en' else 403
                            for status in (503,denial):
                                page.route(failed,lambda r:r.fulfill(status=status,body=''),times=1)
                                with page.expect_response(lambda r:failed(r.url) and r.status==status):
                                    search.fill('out-'+str(status))
                                if status==503:
                                    expect(review.locator('[data-grid]')).not_to_have_attribute('aria-busy','true')
                                    expect(review.locator('output')).to_have_text('1')
                                    expect(review.locator('[name=confirm]')).to_be_checked()
                            expect(boxes).to_have_count(0)
                            assert not confirmation.evaluate('field=>field.checked'), 'confirmation retained after refusal'
                            confirmation.dispose()
                            expect(review.locator('button:has-text("TXT"):enabled')).to_have_count(0)
                            notice=page.locator('main [role=alert]')
                            expect(notice).to_be_focused()
                            expect(notice).to_contain_text({'ru':'Список доменов очищен','ua':'Список доменів очищено','en':'session has expired'}[lang])
                            expect(page.locator('main form, #results, #disavow-review')).to_have_count(0)
                            print('PASS disavow 503 then',denial,lang,flush=True)
                            assert page.goto(original).ok
                        if kind==14:
                            page.locator('#schedule summary').click()
                            with page.expect_navigation():
                                page.locator('#schedule button').click()
                            assert '—' not in page.inner_text('#schedule summary')
                    if kind in (10,13,14,15,18,21):
                        page.locator('#import').evaluate('(d)=>d.open=true')
                        issues=page.evaluate("async()=> (await axe.run()).violations.map(v=>v.id)")
                        assert not issues,(lang,kind,issues)
                page.goto(f'{base}/aivisiory/analysis-workspace?project_id={p}&lang={lang}&research=85&view=demo')
                page.fill('#draft-keyword','C++')
                page.fill('#draft','C++ c++ C++17')
                assert 'c++ × 2' in page.inner_text('#feedback')
                page.fill('#draft-keyword','')
                assert '× 3' not in page.inner_text('#feedback')
                with page.expect_navigation(wait_until='domcontentloaded'):
                    page.click('.own-study')
                assert 'open_import=1' in page.url
                assert 'study=10' in page.url and page.locator('#import[open]').count()==1
            assert not errors,errors
            print('PASS history UI')
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=12)!=0:
            raise RuntimeError('Fixture cleanup failed')
