"""Project menu, authenticated imports, private snapshots and scheduling on loopback."""
import csv
import io
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import expect, sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Isolated test required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
script=fixture.replace(r'echo json_encode([$sid,$csrf,$f->projects[0]])."\n";',
                       'fwrite(STDOUT,json_encode([$sid,$csrf,$f->projects[0],$f->projects[1]]).PHP_EOL);')
script=script.replace('// CLI_FIXTURE_SETUP',r"""
 require_once 'src/Seo/PageAnalyzer.php';
 require_once 'src/Seo/PageCheckHistory.php';
 $url='https://large.example/a';
 $f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
    ->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);
 $uid=(int)$f->db->lastInsertId();
 foreach([404,200] as $code){
    $snapshot=AIVisiory\Seo\PageAnalyzer::analyze('<html><head><title>Project test</title></head><body><img src="/picture.png"></body></html>',$url,$code);
    AIVisiory\Seo\PageCheckHistory::save($f->db,$f->tenant,$f->projects[0],$uid,$f->user,$snapshot);
 }
 """,1)
script=script.replace("['service_import_sessions','service_runs']", "['research_history','seo_page_checks','project_urls','service_import_sessions','service_runs']")
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','-r',script],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,csrf,p,second=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            page=browser.new_page(accept_downloads=True,viewport={'width':375,'height':812})
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.set_default_timeout(7000)
            page.add_init_script(path=os.environ['AXE_SCRIPT'])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            root=base+'/aivisiory/analysis-workspace?lang=ru&project_id='
            url=root+str(p)
            def report(n,query=''):
                response=page.goto(url+'&research='+str(n)+'&view=site'+query)
                assert response.ok,(n,response.status,page.inner_text('body')[:140])
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),n
            assert page.goto(url).ok
            page.set_viewport_size(dict(width=1440,height=960))
            page.locator('#client-services > summary').click()
            page.locator('.v-tool-search').fill('91')
            page.locator('#client-services a[data-tool=research][href*="research=91&"]').click()
            assert 'view=site' in page.url
            page.set_viewport_size(dict(width=375,height=812))
            report(85)
            page.fill('#keyword','C++')
            page.fill('#draft','C++ C++17')
            assert 'c++ × 1' in page.inner_text('#feedback')
            report(91)
            assert not page.locator('tbody tr').count()
            action=url+'&study=10&signal=91'
            data='date,url,market,revenue,cost,currency\n2026-01-01,https://large.example/a,US,100,45,USD'
            assert page.request.post(action,form={'signals':data,'label':'X'}).status==403
            def upload(body):
                return page.request.post(action,form={'csrf':csrf,'signals':body,'label':'<b>Local</b>'})
            assert 'invalid=1' in upload(data.replace('large.example','large.example.invalid')).url
            assert upload(data).ok
            assert upload(data.replace('01-01','01-02').replace('100,45','90,50')).ok
            report(91)
            assert page.locator('tbody td').all_text_contents()[4:8]==['40','2026-01-01','55','-15']
            assert page.locator('main p b').count()==0
            assert page.locator('#site-table.cards').count()==1
            page.set_viewport_size(dict(width=1440,height=960))
            page.wait_for_selector('#site-table:not(.cards)')
            page.set_viewport_size(dict(width=375,height=812))
            page.wait_for_selector('#site-table.cards')
            page.locator('.layout-toggle').click()
            page.set_viewport_size(dict(width=1440,height=960))
            page.set_viewport_size(dict(width=375,height=812))
            assert page.locator('#site-table.cards').count()==0
            page.locator('.layout-toggle').press('Enter')
            assert page.locator('#site-table.cards').count()==1
            assert page.locator('tbody td').nth(10).inner_text()=='Ухудшение'
            assert '55 → 40' in page.inner_text('.study-focus')
            report(91,'&outcome=better')
            assert not page.locator('tbody tr').count()
            report(91,'&outcome=worse&site_sort=c10')
            assert page.locator('tbody tr').count()==1
            assert 'outcome=worse' in page.locator('.grid-tools a').first.get_attribute('href')
            assert page.goto(root+str(second)+'&research=91&view=site').ok
            assert not page.locator('tbody tr').count()
            assert upload(data.replace('USD','EUR')).ok
            report(91)
            assert page.locator('tbody td').nth(7).inner_text()=='—'
            # Two immutable uploads, with both outcomes, a zero delta and three result pages.
            for day in (1,2):
                rows=['date,url,market,revenue,cost,currency']
                rows.extend(f'2026-02-{day:02},https://large.example/batch-{i:03}/,US,{80 if day==1 else 2*i},30,USD'
                            for i in range(1,58))
                version=upload('\n'.join(rows))
                assert version.ok and 'invalid=1' not in version.url
            report(91)
            origin=page.evaluate('performance.timeOrigin')
            form=page.locator('#site-filters')
            result=page.locator('#site-results')
            records=result.locator('tbody tr')
            search=form.locator('[name=find]')
            stats=page.locator('.signal-stats strong')
            expect(form).to_have_attribute('data-live','1')
            assert stats.all_text_contents()==['57','39','57','17','39']
            assert records.count()==25
            page.locator('#import-signals textarea').evaluate("el=>el.value='private-draft-marker'")
            def update(trigger,expected):
                with page.expect_response(lambda r:'site_fragment=1' in r.url) as response:
                    trigger()
                res=response.value
                assert res.ok and res.request.method=='GET',(res.status,res.url)
                body=res.text()
                assert 'id="site-results"' in body and '<html' not in body and '<form' not in body
                assert 'private-draft-marker' not in res.url and 'csrf' not in res.url
                assert body.count('<tr role="row" class=')<=25
                expect(result).to_have_attribute('aria-busy','false')
                expect(records).to_have_count(expected)
                assert page.evaluate('performance.timeOrigin')==origin and 'site_fragment' not in page.url
                return parse_qs(urlsplit(res.url).query)
            update(lambda:search.fill('/batch-057/'),1)
            assert stats.all_text_contents()==['1','0','1','1','0']
            assert '50 → 84' in result.locator('.study-focus').inner_text()
            assert result.locator('#site-table.cards').count()==1
            update(lambda:search.fill('missing_%'),0)
            assert stats.all_text_contents()==['0']*5
            update(lambda:search.fill(''),25)
            update(form.locator('[name=review]').check,25)
            assert stats.all_text_contents()==['39','39','39','0','39']
            update(form.locator('[name=review]').uncheck,25)
            update(lambda:form.locator('[name=outcome]').select_option('better'),17)
            update(lambda:form.locator('[name=outcome]').select_option(''),25)
            result.locator('.layout-toggle').click()
            sort=result.locator('[data-site-sort=c4]')
            q=update(sort.click,25)
            assert q['site_sort']==['c4'] and q['site_dir']==['asc']
            assert records.first.locator('td').nth(4).inner_text()=='-28'
            update(sort.click,25)
            assert records.first.locator('td').nth(4).inner_text()=='84'
            options=result.locator('.av-table-options')
            options.locator('summary').click()
            options.locator('input[type=checkbox]').first.uncheck()
            # A transient failure keeps the draft, page window and hidden columns.
            page.route('**/*site_fragment=1*',lambda route:route.fulfill(status=503,body=''),times=1)
            result.locator('button.grid-more').press('Enter')
            retry=page.locator('#site-status button')
            expect(retry).to_have_text('Повторить')
            assert records.count()==25 and result.locator('tbody td[hidden]').count()==25
            assert page.input_value('#import-signals textarea')=='private-draft-marker'
            q=update(lambda:retry.press('Enter'),50)
            expect(records.nth(25)).to_be_focused()
            assert q['site_page']==['2'] and 'site_blocks' not in q and q['site_dir']==['desc']
            assert result.locator('tbody td[hidden]').count()==50
            assert result.locator('#site-table.cards').count()==0
            assert result.locator('.site-pager b').inner_text()=='1–50 / 57'
            with page.expect_download() as export:
                result.locator('#export-visible').click()
            output=list(csv.reader(io.StringIO(export.value.path().read_text(encoding='utf-8-sig'))))
            assert len(output)==51 and all(len(row)==10 for row in output)
            assert all('↕' not in v and '↓' not in v for v in output[0])
            assert output[1][1]=='https://large.example/batch-057/'
            update(result.locator('button.grid-more').click,57)
            assert not result.locator('button.grid-more').count()
            assert [int(n) for n in records.locator('td:nth-child(5)').all_text_contents()]==list(range(84,-29,-2))
            assert page.input_value('#import-signals textarea')=='private-draft-marker'
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
            assert page.request.get(url+'&research=91&view=site&site_fragment=1&site_snapshot=invalid').status==409
            for bad in ('site_sort=unknown','site_blocks=2','find[]=unsafe','site_page=0'):
                assert page.request.get(url+'&research=91&view=site&site_fragment=1&'+bad).status==422
            for locale,label in [('ru','Улучшение'),('uk','Покращення'),('en','Improved')]:
                translated=page.request.get(root.split('?',1)[0],params={
                    'project_id':p,'research':91,'view':'site','lang':locale,'find':label.lower(),'site_fragment':1})
                assert translated.ok and translated.text().count('<tr role="row" class=')==17,(locale,translated.status)
                assert 'data-language="'+locale+'"' in translated.text() and label in translated.text()
            fallback=page.request.get(url+'&research=91&view=site&site_sort=c4&site_blocks=2')
            assert fallback.ok and fallback.text().count('<tr role="row" class=')==50
            print('PASS live report search, summary, sort, CSV, paging, columns and drafts',flush=True)
            for day in range(1,8):
                body=f'date,url,market,visits\n2026-01-{day:02},https://large.example/a,US,{100+day}'
                assert page.request.post(url+'&study=10&signal=87',form={'csrf':csrf,'label':'US','signals':body}).ok
            report(87)
            assert 'MAE 1 · n=6' in page.inner_text('tbody')
            report(87,'&outcome=worse')
            page.locator('#report-results a').first.click()
            assert 'MAE 1 · n=6' in page.inner_text('tbody')
            for kind in (10,11,13,14,19,20):
                study=url+'&study='+str(kind)
                assert page.goto(study).ok
                raw=page.input_value('#save [name=rows]').replace('2026-03','2025-03').replace('Assistant','Google AI Overview')
                assert page.request.post(study,form={'csrf':csrf,'label':'saved','rows':raw}).ok
            for n in range(44,93):
                report(n)
                if n in [44,52,60,73,80,91]:
                    assert page.locator('tbody tr').count(),n
                    assert page.locator('.overview-plot progress').count()>=2,n
                    assert 'DEMO' not in page.locator('.overview-plot h2').inner_text(),n
                if n in [89,90,92]:
                    assert 'https://large.example/a' in page.inner_text('article:first-of-type')
                if n in [44,91,92]:
                    issues=page.evaluate("async()=> (await axe.run()).violations.map(v=>v.id)")
                    assert not issues,(n,issues)
            report(90,'&answer=fixed')
            assert page.locator('article').count()>=1
            report(90,'&find=foreign.example')
            assert not page.locator('article').count()
            assert page.goto(url+'&research=44').ok and 'saved' in page.inner_text('body')
            assert page.goto(url+'&research=44&view=demo').ok
            assert 'DEMO' in page.inner_text('#report-context')
            assert not errors,errors
            print('PASS 49 project routes, 6 studies, selection, delta, currencies, tenant scope, CSRF, XSS, mobile and axe')
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=12)!=0:
            raise RuntimeError('Fixture cleanup failed')
