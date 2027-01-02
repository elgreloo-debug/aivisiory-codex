"""Project selection, saved URLs and membership changes in an isolated PHP workspace."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable environment required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
workspace=base+'/aivisiory/analysis-workspace'
engine=os.getenv('UI_ENGINE','chromium')
assert engine in ('chromium','firefox','webkit')


def verify_links(page, project):
    urls=page.locator('#seo-menu a[data-demo]').evaluate_all('links=>links.map(a=>a.href)')
    assert len(urls)==49
    destinations=set()
    for url in urls:
        assert url.split('?')[0]==workspace
        query=parse_qs(urlsplit(url).query)
        assert query['project_id']==[str(project)]
        destinations.add(int(query['research'][0]))
    assert destinations==set(range(44,93))


def refused(context,url,status):
    response=context.request.get(url,max_redirects=0)
    assert response.status==status,(status,response.status)
    assert 'no-store' in response.headers['cache-control']
    assert all(key not in response.text() for key in ('large.example','second.example','id="project-audit"','id="report-context"'))


with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/history_links.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as fixture:
    try:
        (sid,peer),first,ids=json.loads(fixture.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':375,'height':812})
            other=browser.new_context()
            for context,key in [(page.context,sid),(other,peer)]:
                context.add_cookies([dict(name='PHPSESSID',value=key,url=base)])
                context.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            errors=[]
            page.on('pageerror',lambda err:errors.append(str(err)))
            page.add_init_script(path=os.environ['AXE_SCRIPT'])
            page.set_default_timeout(7000)
            for lang in ('ru','ua','en'):
                dashboard=f'{base}/aivisiory/dashboard?lang={lang}&project_id={first}&report_sort=oldest'
                assert page.goto(dashboard).ok
                picker=page.locator('#active-project')
                page.locator('.av-language').wait_for()
                assert page.locator('#service-history [data-service-row]').count()==4
                choice=picker.locator('option',has_text='second.example').get_attribute('value')
                cancel_choice=page.locator('#dashboard-project-cancel')
                status=page.locator('#dashboard-project-status')
                for width in (320,390,1280):
                    page.set_viewport_size({'width':width,'height':812})
                    page.context.set_offline(True)
                    page.wait_for_function('!navigator.onLine')
                    picker.select_option(choice)
                    assert cancel_choice.is_visible() and 'large.example' in status.inner_text()
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),(lang,width)
                    assert cancel_choice.bounding_box()['height']>=44
                    notice={'ru':'Нет сети','ua':'Немає мережі','en':'Offline'}[lang]
                    status.filter(has_text=notice).wait_for()
                    # Offline submit fires after the picker debounce. Keep the current
                    # project explicit while the selected option shows another site.
                    assert 'large.example' in status.inner_text() and 'second.example' not in status.inner_text()
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),(lang,width,'offline')
                    assert cancel_choice.is_visible() and cancel_choice.bounding_box()['height']>=44
                    assert cancel_choice.bounding_box()['x']+cancel_choice.bounding_box()['width']<=width
                    assert picker.input_value()==choice
                    page.context.set_offline(False)
                    page.wait_for_function('navigator.onLine')
                    cancel_choice.click()
                    assert page.url==dashboard and picker.input_value()==str(first)
                    assert cancel_choice.is_hidden() and picker.evaluate('e=>e===document.activeElement')
                    assert page.input_value('[name=report_sort]')=='oldest'
                page.set_viewport_size({'width':375,'height':812})
                picker.focus()
                picker.select_option(choice)
                page.keyboard.press("Escape")
                page.wait_for_timeout(600)
                assert page.url==dashboard and picker.input_value()==str(first)
                assert cancel_choice.is_hidden() and picker.evaluate("e=>e===document.activeElement")
                assert page.input_value("[name=report_sort]")=="oldest"
                with page.expect_navigation() as switched:
                    picker.select_option(choice)
                assert switched.value.ok and picker.input_value()==choice
                assert page.locator('h1').first.inner_text()=='second.example'
                locale='uk' if lang=='ua' else lang
                assert parse_qs(urlsplit(page.url).query)=={'project_id':[choice],'lang':[locale]},page.url
                page.locator('.av-language').wait_for()
                assert page.locator('#service-history [data-service-row]').count()==0
                assert 'large.example' not in page.locator('#project-sources').inner_text()
                add=page.locator('#project-overview .av-first-page a')
                assert add.is_visible() and add.inner_text().startswith({'ru':'Добавить страницу','ua':'Додати сторінку','en':'Add a page'}[lang])
                link=urlsplit(add.get_attribute('href'))
                assert link.fragment=='page-intake' and parse_qs(link.query)['project_id']==[choice]
                links=page.locator('#project-sources a[href],.client-rail a[href]').evaluate_all('links=>links.map(a=>a.href)')
                local=[parse_qs(urlsplit(link).query) for link in links if link.startswith(base+'/aivisiory/')]
                scoped=[q for q in local if 'project_id' in q]
                assert len(scoped)>=5 and all(q['project_id']==[choice] for q in scoped),scoped
                assert page.go_back() is not None or page.url==dashboard
                page.wait_for_function("value=>document.querySelector('#active-project')?.value===value",arg=str(first))
                assert page.input_value('[name=report_sort]')=='oldest'
                print('PASS dashboard cancel, selected domain, offline, filters, focus',engine,lang,flush=True)
                saved=f'{workspace}?lang={lang}&project_id={first}&service_report_id={ids["gsc"][0]}'
                if lang=='ru':
                    page.route('**/service-pages.js',lambda route:route.abort(),times=1)
                assert page.goto(saved).ok
                if lang=='ru':
                    retry=page.locator('#retry-project-pages')
                    retry.wait_for(state='attached')
                    retry.evaluate("e=>{for(let p=e;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}")
                    retry.click()
                page.locator('#service-pages-shared').wait_for(state='attached')
                selector=page.locator('#project-selector')
                second=selector.locator('option',has_text='second.example').get_attribute('value')
                assert second and second!=str(first) and selector.input_value()==str(first)
                verify_links(page,first)
                upload_panel=page.locator("details:has(> label > #audit-file)")
                if not upload_panel.evaluate("e => e.open"):
                    upload_panel.locator(":scope > summary").click()
                assert page.locator('#audit-file').is_visible()
                body=dict(project=str(first),domain='large.example',date='2026-10-01',days=7,
                          market='Imported A',demo=False,sessions=9)
                page.set_input_files('#audit-file',dict(name='project.json',mimeType='application/json',
                                                        buffer=json.dumps(body).encode()))
                page.locator('#audit-source',has_text='2026-10-01').wait_for()
                draft=page.locator('#analysis-html')
                draft_text='draft for A'
                assert not draft.is_visible()
                page.locator('#advanced-copy > summary').click()
                draft.fill(draft_text)
                selector.select_option(second)
                cancel=page.locator('#project-switch-cancel')
                assert cancel.is_visible() and 'large.example' in cancel.inner_text()
                assert 'second.example' in page.locator('#project-switch-status').inner_text()
                for key in ('#seo-menu','#project-audit','#service-workbench','#audit-csv','#saved-report'):
                    assert page.locator(key).count()==1 and not page.locator(key).is_visible(),key
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
                issues=page.evaluate('''async () => {
                    const results=await axe.run({runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}});
                    return results.violations.map(v=>[v.id,v.nodes.map(n=>n.target)]);
                }''')
                assert not issues,(lang,issues)
                page.context.set_offline(True)
                page.wait_for_function('!navigator.onLine')
                selector.locator('xpath=ancestor::form').locator('button[type=submit]').press('Enter')
                notice=page.locator('#project-switch-status')
                assert notice.inner_text().startswith({'ru':'Нет сети','ua':'Немає мережі','en':'Offline'}[lang])
                assert page.url==saved and selector.input_value()==second and not page.locator('#audit-csv').is_visible()
                page.context.set_offline(False)
                page.wait_for_function('navigator.onLine')
                page.locator('#project-switch-status').filter(has_text='second.example').wait_for()
                assert page.url==saved
                cancel.press('Enter')
                assert selector.evaluate('e=>e===document.activeElement') and selector.input_value()==str(first)
                assert draft.input_value()==draft_text and page.locator('#audit-csv').is_visible()
                assert '2026-10-01' in page.locator('#audit-source').inner_text()
                selector.select_option(second)
                with page.expect_navigation() as navigation:
                    selector.locator('xpath=ancestor::form').locator('button[type=submit]').press('Enter')
                assert navigation.value.ok
                assert parse_qs(urlsplit(page.url).query)['project_id']==[second]
                assert 'service_report_id' not in page.url and selector.input_value()==second
                assert page.locator('#project-audit').get_attribute('data-host')=='second.example'
                assert 'Imported A' not in page.locator('#project-audit').inner_text() and draft.input_value()!=draft_text
                verify_links(page,second)
                page.locator('#seo-menu summary').first.press('Enter')
                page.locator('#seo-menu a[data-demo="60"]').click()
                assert page.locator('#report-context b').inner_text()=='second.example'
                assert 'large.example' not in page.locator('#report-results').inner_text()
                page.locator('a.back').click()
                assert selector.input_value()==second
                refused(page.context,saved.replace(f'project_id={first}',f'project_id={second}'),404)
                refused(other,saved,404)
                assert page.goto(saved).ok and selector.input_value()==str(first)
                with page.expect_navigation() as auto:
                    selector.select_option(second)
                assert auto.value.ok and selector.input_value()==second
                query=parse_qs(urlsplit(page.url).query)
                assert query['project_id']==[second] and set(query)=={'project_id','lang'},query
                assert page.locator('#project-audit').get_attribute('data-host')=='second.example'
                verify_links(page,second)
                print('PASS project switch, axe, cancel, draft, audit, 98 links, old report and peer refusal',engine,lang,flush=True)
            fixture.stdin.write('revoke\n')
            fixture.stdin.flush()
            assert fixture.stdout.readline()=='ok\n'
            refused(page.context,saved,403)
            refused(page.context,f'{workspace}?project_id={first}&research=60',403)
            assert page.goto(f'{workspace}?project_id={second}').ok and selector.input_value()==second
            assert not errors,errors
            browser.close()
            print('PASS revoked project blocked, second project available',engine)
    finally:
        fixture.stdin.close()
        if fixture.wait(timeout=10):
            raise RuntimeError('Fixture failed')
