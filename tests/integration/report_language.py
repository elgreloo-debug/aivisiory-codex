"""Single and multi-page reports must remain open after a locale change."""
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs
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
            context=browser.new_context(viewport={'width':375,'height':667})
            page=context.new_page()
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            context.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            def check_comparison(locale):
                result=page.locator('#page-set-content')
                result.wait_for()
                assert result.locator('p[data-source="USER_SUPPLIED_PAGE_SET"]').count()==1
                assert 'USER_SUPPLIED_PAGE_SET' not in result.inner_text()
                assert all(path in result.inner_text() for path in ['/review','/compare-tea'])
                labels={'ru':'Символов','uk':'Символів','en':'Characters'}
                details=result.locator('.set-document > p[data-method]')
                assert details.count()==2
                assert all(labels[locale] in line for line in details.all_text_contents())
                if lang!='ru':
                    graph=result.locator('details h4').all_text_contents()
                    assert any({'ru':'Сопоставимые данные','uk':'Зіставні дані','en':'Comparable data'}[locale] in h for h in graph),graph
                    assert 'in_sample_outlinks' not in result.text_content()
                    assert 'sample_target_url_ids' not in result.text_content()
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')

            destination=context.new_page()
            destination.set_default_timeout(7000)

            def check_sidebar(locale, selected):
                labels={'ru':('Анализ страниц','SEO-аудит'),'uk':('Аналіз сторінок','SEO-аудит'),
                        'en':('Page analysis','SEO audit')}
                for label,fragment in zip(labels[locale],['','project-audit']):
                    anchor=page.locator('.client-rail').get_by_text(label,exact=True).locator('xpath=ancestor-or-self::a[not(@data-tool)][1]')
                    href=anchor.evaluate('a=>a.href')
                    parts=urlsplit(href)
                    assert parts.path=='/aivisiory/analysis-workspace' and parts.fragment==fragment,href
                    assert parse_qs(parts.query)=={'lang':[locale],'project_id':[str(project)],'url_id':[str(selected)]},href
                    destination.goto("about:blank")
                    assert destination.goto(href,wait_until='domcontentloaded').ok
                    assert destination.input_value('#selected-url-id')==str(selected),href
                    assert destination.inner_text('#selected-url')==page.inner_text('#selected-url'),href
                    if fragment:
                        assert destination.locator('#'+fragment).count()==1

            reports=set()
            for lang,target in [('ru','uk'),('ua','en'),('en','ru')]:
                assert page.goto(f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&url_id={page_id}').ok
                page.locator('.av-language').wait_for()
                page.locator('#analysis-html').evaluate("""e=>{for(let p=e;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}""")
                page.fill('#analysis-html',f'<html><head><title>Sample {lang}</title></head><body><h1>Tea</h1></body></html>')
                page.locator('#analyze-save').click()
                page.wait_for_url('**/*report_id=*')
                current=parse_qs(urlsplit(page.url).query)
                report=current['report_id'][0]
                assert report not in reports
                reports.add(report)
                page.locator('.av-language > summary').click()
                link=page.locator(f'.av-language a[lang={target}]')
                query=parse_qs(urlsplit(link.get_attribute('href')).query)
                assert query.get('report_id')==[report] and query['project_id']==[str(project)],(lang,current,query)
                link.click()
                page.locator(f'html[lang={target}]').wait_for()
                assert parse_qs(urlsplit(page.url).query)['report_id']==[report]
                assert page.locator('#selected-url-id').input_value()==str(page_id)
                assert page.locator('#report-content').inner_text().strip()
                check_sidebar(target,page_id)
                print('PASS',engine,lang,target,'fresh report, project and page',flush=True)

                # Switch from a single report to a two-page comparison, then change locale.
                panel=page.locator('#service-pages-shared')
                panel.evaluate("e=>{for(let p=e.parentElement;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true}")
                panel.locator('summary').click()
                panel.locator('form input').fill('/compare-tea')
                panel.locator('form button').click()
                panel.locator('li').filter(has_text='/compare-tea').locator('button').click()
                page.wait_for_function("document.querySelector('#selected-url').textContent.endsWith('/compare-tea')")
                second=int(page.input_value('#selected-url-id'))
                assert second!=page_id
                check_sidebar(target,second)
                page.locator('#page-set-panel > details').evaluate('e=>{for(let p=e;p;p=p.parentElement)if(p.tagName==="DETAILS")p.open=true}')
                anchor='<a href="/compare-tea">Tea</a>' if lang=='ua' else ''
                pages=[dict(url_id=int(uid),html=f'<html><head><title>Tea</title></head><body><h1>{name}</h1>{anchor if name=="Review" else ""}</body></html>')
                       for uid,name in [(page_id,'Review'),(second,'Comparison')]]
                page.set_input_files('#set-csv-file',dict(name='tea.json',mimeType='application/json',
                                                         buffer=json.dumps(dict(pages=pages)).encode()))
                page.click('#set-run')
                page.wait_for_url('**/*set_report_id=*')
                assert page.locator('#page-set-content .set-document').count()==2
                comparison=parse_qs(urlsplit(page.url).query)['set_report_id']
                page.locator('.av-language > summary').click()
                code='uk' if lang=='ua' else lang
                page.locator(f'.av-language a[lang={code}]').click()
                page.locator(f'html[lang={code}]').wait_for()
                query=parse_qs(urlsplit(page.url).query)
                assert query.get('set_report_id')==comparison and 'report_id' not in query
                assert query['project_id']==[str(project)]
                check_comparison(code)
                print('PASS',engine,target,code,'two-page comparison after switch',flush=True)
            assert page.goto(f'{base}/aivisiory/dashboard?lang=ru&project_id={project}').ok
            page.locator('.av-language').wait_for()
            page.select_option('[name=report_sort]','oldest')
            page.fill('[name=report_from]','2026-01-01')
            page.locator('#recent-reports form button').first.click()
            page.wait_for_url('**/*report_sort=oldest*')
            page.locator('.av-language > summary').click()
            page.locator('.av-language a[lang=en]').click()
            page.locator('html[lang=en]').wait_for()
            assert page.input_value('[name=report_sort]')=='oldest'
            assert page.input_value('[name=report_from]')=='2026-01-01'
            assert parse_qs(urlsplit(page.url).query)['project_id']==[str(project)]
            print('PASS',engine,'date and order after language switch')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
