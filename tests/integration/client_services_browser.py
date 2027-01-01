"""Invoked by client_services_fixture.php on a fresh loopback server."""
import os
import re
import secrets
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright, expect
address=os.environ['DASHBOARD_ADDRESS']
if not re.fullmatch(r'127\.0\.0\.1:[0-9]+',address):
    raise ValueError('Only a local test server is allowed')
base='http://'+address
root=base+'/aivisiory/dashboard?'
project=os.environ['PROJECT']
with sync_playwright() as pw:
    b=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
    p=b.new_context().new_page()
    p.set_default_timeout(8000)
    p.context.add_cookies([dict(name='PHPSESSID',value=os.environ['SID'],url=base)])
    p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
    errors=[]
    p.on('pageerror',lambda e:errors.append(str(e)))
    def navigate(selector):
        with p.expect_navigation(wait_until='domcontentloaded'):
            p.click(selector)

    def visit(q):
        resp=p.goto(root+q)
        return resp.status

    checks=0
    def verify(value,reason):
        global checks
        if not value:raise AssertionError(reason)
        checks+=1
    ids=os.environ['SERVICE_IDS'].split(',')
    def listed():
        return [a.inner_text().split('#')[-1] for a in p.locator('.service-reports div a').all()]
    for lang,code in [('en','en'),('ru','ru'),('ua','uk')]:
        p.set_viewport_size({'width':360,'height':800})
        q='lang='+lang+'&project_id='+project
        verify(visit(q+'&report_url=demo')==200,'dashboard')
        verify(p.locator('html').get_attribute('lang')==code,'locale')
        p.fill('#domain-search','shop')
        navigate('#project-search button')
        verify(p.locator('#project-search li').count()==10 and p.locator('#project-search [role=status]').inner_text().endswith(' 23'),'project count and ACL')
        verify(p.locator('#project-search').evaluate('e=>document.activeElement===e'),'search focus')
        verify(p.input_value('#active-project')==project and p.input_value('[name=report_url]')=='demo','search keeps context')
        navigate('#project-search [rel=next]')
        verify(p.locator('#project-search li a').first.inner_text()=='shop11.test','ordered projects')
        if p.locator('.av-language').count(): p.locator('.av-language > summary').click()
        navigate('.locale-switch [lang="'+('ru' if code=='en' else 'en')+'"]')
        verify(p.input_value('#domain-search')=='shop' and p.locator('#project-search li a').first.inner_text()=='shop11.test','language keeps search page')
        navigate('#project-search [rel=next]')
        verify(p.locator('#project-search li a').all_text_contents()==['shop21.test','shop22.test','shop23.test'],'archive and revoked excluded')
        navigate('#project-search li:last-child a')
        verify(p.locator('#active-project option:checked').inner_text()=='shop23.test' and not listed(),'open selected project')
        p.fill('#domain-search','large.example')
        navigate('#project-search button')
        navigate('#project-search li a')
        verify(p.input_value('#active-project')==project,'find past first 20')
        for term in ('%','_','!','Проєкт'):
            verify(visit(q+'&'+urlencode({'project_search':term}))==200 and not p.locator('#project-search li').count(),'literal search')
        navigate('.clear-search')
        verify(p.input_value('#domain-search')=='','clear search')
        visit(q+'&report_url=demo')
        verify(listed()==ids[7:12][::-1],'first five')
        verify(p.locator('.service-count').inner_text().endswith(' 12'),'private total')
        verify(p.locator('[name=service_kind] option').last.text_content().endswith('(12)'),'private count by service '+str(p.locator('[name=service_kind] option').all_text_contents()))
        p.fill('#service-history [name=service_q]','#'+ids[0])
        expect(p.locator(".service-reports li")).to_have_count(1)
        verify(listed()==ids[:1] and 'report_url=demo' in p.url,'live exact service number and SEO filter')
        verify(p.input_value('#recent-reports input[name=keep_service_q]')=='#'+ids[0],'SEO form keeps live service search')
        verify('service_q=%23'+ids[0] in p.locator('.service-reports div a').first.get_attribute('href'),'query retained on report link')
        p.fill('#service-history [name=service_q]','%')
        expect(p.locator(".service-reports")).to_have_count(0)
        verify(p.locator('.service-count').inner_text().endswith(' 0'),'wildcard does not match all reports')
        p.fill('#service-history [name=service_q]','')
        expect(p.locator(".service-reports li")).to_have_count(5)
        verify(not p.locator('#recent-reports input[name=keep_service_q]').count(),'SEO form clears previous search')
        p.evaluate("document.getElementById('service-history-filter').closest('details').open=true")
        p.select_option('[name=service_order]','id_asc')
        p.wait_for_url("**/*service_order=id_asc*")
        verify(listed()==ids[:5],'live order by report number')
        verify(p.evaluate("""()=>{const a=document.querySelector('#service-history [data-service-more]');
                       a.querySelector('[aria-hidden]').click();return a.getAttribute('aria-busy')==='true'}"""),'show more icon and busy state')
        expect(p.locator(".service-reports li")).to_have_count(10)
        verify(listed()==ids[:10] and 'service_blocks=2' in p.url,'more reports without duplicates')
        verify(p.locator('#service-history [aria-current=page]').inner_text()=='1–2 / 3','range reflects both loaded blocks')
        p.reload()
        verify(listed()==ids[:10] and p.input_value('[name=report_url]')=='demo','restore after reload')
        visit(q+'&report_url=demo')
        navigate('#service-history [rel=next]')
        verify(listed()==ids[2:7][::-1],'second page')
        verify(p.locator('#service-history').evaluate('e=>e===document.activeElement'),'focus')
        navigate('#service-history [rel=next]')
        verify(listed()==ids[:2][::-1],'old reports')
        for suffix in ['pdf','csv']:
            href=p.locator('.service-reports a[href*="format='+suffix+'"]').last.get_attribute('href')
            verify('report_id='+ids[0]+'&' in href,'oldest export link')
            response=p.request.get(base+href)
            verify(response.status==200 and (response.body().startswith(b'%PDF') if suffix=='pdf' else 'text/csv' in response.headers['content-type']),'oldest export')
        navigate('#service-history [rel=prev]')
        verify(listed()==ids[2:7][::-1],'previous')
        p.click('#service-history details:has(> #service-history-filter) > summary')
        verify(p.locator('#service-history form :is(input:not([type=hidden]),select)').evaluate_all('els=>els.length===6&&els.every(e=>e.labels.length>0)'),'labels')
        verify(p.evaluate('document.body.scrollWidth<=innerWidth'),'mobile layout')
        p.select_option('[name=service_kind]','decline_detection')
        p.select_option('[name=service_state]','NEEDS_DATA')
        p.select_option('[name=service_order]','oldest')
        p.fill('[name=service_from]','2026-01-01')
        p.fill('[name=service_to]','2026-01-12')
        # A live history.replaceState can also satisfy expect_navigation. Wait for
        # that render separately from the native GET form's document navigation.
        expect(p.locator('#recent-reports [name=keep_service_to]')).to_have_value('2026-01-12')
        verify(listed()==ids[1:11:2],'live combined filters '+str(listed())+' '+p.url)
        navigate('#service-history button')
        verify(listed()==ids[1:11:2],'combined filters '+str(listed())+' '+p.url)
        verify(p.input_value('[name=report_url]')=='demo','keep SEO filter')
        navigate('#service-history [rel=next]')
        verify(listed()==[ids[11]],'inclusive end date')
        navigate('.service-reports div a')
        verify(p.locator('#service-content').count()==1,'open service report')
        verify(p.locator('.service-next h4').inner_text()=={'en':'Next step','ru':'Следующий шаг','uk':'Наступний крок'}[code],'localized next step')
        verify('project_id='+project in p.locator('.service-next a[href*="plan=1"]').get_attribute('href'),'project plan scope')
        brief=p.locator('.service-next .report-brief')
        brief.locator('summary').click()
        value=brief.locator('textarea').input_value()
        verify(p.locator('#service-content h3').first.inner_text() in value,'brief bound to saved report')
        verify(p.locator('.service-next > p').first.inner_text() in value,'brief contains next action')
        verify(p.evaluate('document.body.scrollWidth<=innerWidth'),'mobile service report width')
        back=p.locator('header nav a').first
        back.focus()
        with p.expect_navigation(wait_until='domcontentloaded'):
            p.keyboard.press('Enter')
        verify(listed()==[ids[11]] and p.input_value('[name=report_url]')=='demo','return retains both histories')
        verify(p.locator('#service-history').evaluate('e=>e===document.activeElement'),'service return focus')
        if p.locator('.av-language').count(): p.locator('.av-language > summary').click()
        navigate('.locale-switch [lang="'+('ru' if code=='en' else 'en')+'"]')
        verify(listed()==[ids[11]] and p.input_value('[name=service_state]')=='NEEDS_DATA','language retains filters and page')
        navigate('#recent-reports button')
        verify(listed()==[ids[11]],'SEO submit keeps services')
        navigate('.report-reset')
        verify(listed()==[ids[11]],'SEO reset keeps services')
        navigate('.service-reset')
        verify(listed()==ids[7:12][::-1],'service reset')
        verify(visit(q+'&service_order=issues')==200 and listed()[0]==ids[3],'most issues')
        p.fill('[name=service_number]',ids[0])
        expect(p.locator('#recent-reports [name=keep_service_number]')).to_have_value(ids[0])
        navigate('#service-history button')
        verify(listed()==[ids[0]],'find by id')
        verify(visit(q+'&service_number='+ids[12])==200 and not listed() and p.locator('.service-count').inner_text().endswith(' 0'),'other user excluded')
        verify(visit(q+'&service_page=999999')==200 and listed()==ids[:2][::-1],'page clamp')
        verify(visit(q+'&service_kind=page_seo')==200 and not listed(),'no matches')
        verify(visit(q+'&service_from=2026-01-01&service_to=2026-01-01')==200 and listed()==ids[:1],'inclusive start')
        for bad in ['project_search[]=a','project_search=x&search_page=-1','project_search='+'x'*254,'service_number=0','service_number[]=1','service_number=1e2','service_kind=bad%20id','service_state=x','service_order=x','service_from=2026-02-30','service_from=2026-03-02&service_to=2026-03-01','service_page=-1','keep_service_page[]=1']:
            verify(visit(q+'&'+bad)==400 and p.locator('[role=alert]').count()==1,'invalid '+bad)
            alert=p.locator('[role=alert]')
            verify(alert.is_visible() and bool(alert.inner_text().strip()),'visible nonempty error '+bad)
            verify(p.locator('html').get_attribute('lang')==code,'error page locale '+bad)
        verify(visit('project_id='+os.environ['OTHER'])==200 and not listed(),'other project')
        advice={'en':'Check the source export','ru':'Проверьте исходную выгрузку','uk':'Перевірте вихідне вивантаження'}[code]
        for amount in ('80','81'):
            ref=os.environ['CONTENT_'+amount]
            query=urlencode(dict(project_id=os.environ['CONTENT_PROJECT'],lang=lang,service_number=ref))
            verify(visit(query)==200 and listed()==[ref],'content history')
            pdf=p.request.get(base+p.locator('.service-reports a[href*="format=pdf"]').get_attribute('href'))
            verify(pdf.status==200 and pdf.body().startswith(b'%PDF'),'content PDF')
            if os.environ.get('CONTENT_TEST_DIR'):
                from pathlib import Path
                (Path(os.environ['CONTENT_TEST_DIR'])/f'{amount}-{lang}.pdf').write_bytes(pdf.body())
            navigate('.service-reports div a')
            panel=p.locator('#service-content')
            verify('shop01.test/article' in panel.inner_text(),'content page identity')
            verify(panel.locator('.recommendation').count()==int(amount=='80'),'20 percent threshold')
            if amount=='80':
                button=panel.locator('.recommendation summary')
                button.press('Enter')
                verify(advice in panel.inner_text(),'localized P05 advice')
                verify(button.evaluate('e=>e===document.activeElement'),'P05 disclosure focus')
                ax=p.context.new_cdp_session(p)
                try:
                    nodes=ax.send('Accessibility.getFullAXTree')['nodes']
                    disclosure=[n for n in nodes if n.get('role',{}).get('value')=='DisclosureTriangle'
                                and button.inner_text().strip() in n.get('name',{}).get('value','')]
                    verify(len(disclosure)==1 and any(prop['name']=='expanded' and prop['value']['value']
                           for prop in disclosure[0]['properties']),'P05 accessible state '+str(disclosure)[:160])
                finally:
                    ax.detach()
            navigate('header nav a:first-child')
            verify(listed()==[ref] and p.input_value('[name=service_number]')==ref,'return to P05')
        print(lang,checks,'passed',flush=True)
    long_ids=os.environ['LONG_SERVICE_IDS'].split(',')
    long_query=urlencode(dict(lang='ru',project_id=os.environ['LONG_SERVICE_PROJECT'],service_order='id_asc',report_url='demo'))
    verify(visit(long_query)==200 and listed()==long_ids[:5],'long history first page')
    for end,count in enumerate([10,15,20,25,30,31],2):
        with p.expect_response(lambda r: 'service_fragment=1' in r.url) as batch:
            p.click('#service-history [data-service-more]')
        verify(batch.value.json()['html'].count('data-service-row=')==min(5,31-5*(end-1)),'fetch next block only')
        expect(p.locator('.service-reports li')).to_have_count(count)
        verify(listed()==long_ids[:count],'append in order past 25, end '+str(end))
        verify(p.locator('#service-history [aria-current=page]').inner_text()==f'1–{end} / 7','loaded range '+str(end))
    verify(not p.locator('#service-history [data-service-more],#service-history [rel=next],#service-history [rel=prev]').count(),'end of full list')
    verify(p.input_value('#recent-reports [name=keep_service_page]')=='3' and p.input_value('#recent-reports [name=keep_service_blocks]')=='5','bounded return window')
    p.fill('#service-history [name=service_q]','#'+long_ids[-1])
    expect(p.locator('.service-reports li')).to_have_count(1)
    verify(listed()==long_ids[-1:] and not p.locator('#recent-reports [name=keep_service_blocks]').count(),'fresh filter resets loaded pages')
    p.fill('#service-history [name=service_q]','')
    expect(p.locator('.service-reports li')).to_have_count(5)
    verify(listed()==long_ids[:5] and p.input_value('[name=report_url]')=='demo','reset after final page preserves SEO')
    # A repeat in another tab shifts the live MySQL offsets while the dashboard is open.
    project_id=int(os.environ['LONG_SERVICE_PROJECT'])
    other=p.context.new_page()
    other.goto(base+f'/aivisiory/analysis-workspace?project_id={project_id}&lang=ru')
    csrf=other.locator('#workspace-config').evaluate('el=>JSON.parse(el.textContent).csrf')
    recent=long_ids[::-1]
    for lang in ('ru','uk','en'):
        query=urlencode(dict(lang=lang,project_id=project_id,report_url='demo',service_kind='decline_detection'))
        verify(visit(query)==200 and listed()==recent[:5],'newest before repeat')
        resp=other.request.post(base+'/aivisiory/api/local-reports',data=dict(
            project_id=project_id,csrf=csrf,service='decline_detection',report_kind='service',
            lang=lang,request_key=secrets.token_hex(16),
            data=dict(history=[dict(date='2026-01-01',value=100),dict(date='2026-01-02',value=70)])))
        verify(resp.status==201,'repeat status '+str(resp.status))
        recent.insert(0,str(resp.json()['report_id']))
        more=p.locator('#service-history [data-service-more]')
        more.press('Enter')
        expect(p.locator('#service-history-results')).to_have_attribute('data-total',str(len(recent)))
        expect(p.locator('#service-history-results')).to_have_attribute('data-first','1',timeout=3000)
        verify(listed()==recent[:5],'restart with most recent report')
        expect(p.locator('.service-reports div a').first).to_be_focused()
        notice={'ru':'История изменилась','uk':'Історія змінилася','en':'History changed'}[lang]
        expect(p.locator('[data-service-status]')).to_contain_text(notice)
        first=p.locator('.service-reports li').first
        verify('service_report_id='+recent[0] in first.locator('div a').get_attribute('href'),'repeat report link')
        for fmt in ('pdf','csv'):
            verify('report_id='+recent[0]+'&' in first.locator(f'a[href*="format={fmt}"]').get_attribute('href'),'repeat '+fmt)
        verify('report_url=demo' in p.url and 'service_kind=decline_detection' in p.url,'keep both filters')
        more.press('Enter')
        expect(p.locator('.service-reports li')).to_have_count(10)
        verify(listed()==recent[:10],'append after repeat without gaps or duplicates')
        expect(p.locator('.service-reports div a').nth(5)).to_be_focused()
    other.close()
    p.context.clear_cookies()
    p.context.add_cookies([dict(name='PHPSESSID',value=os.environ['READER'],url=base)])
    verify(visit(q)==200 and listed()==[ids[12]],'reader sees own')
    verify(visit(q+'&service_number='+ids[0])==200 and not listed(),'reader cannot find owner report')
    fragment=root+q+'&service_fragment=1'
    own=p.request.get(fragment+'&service_q=%23'+ids[12])
    verify(own.status==200 and 'service_report_id='+ids[12] in own.json()['html'],'reader sees own fragment')
    hidden=p.request.get(fragment+'&service_q=%23'+ids[0])
    verify(hidden.status==200 and 'service_report_id=' not in hidden.json()['html'],'fragment excludes owner reports')
    for bad in ['service_q[]=x','service_q='+'x'*201,'service_order=invalid','service_blocks=6']:
        verify(p.request.get(fragment+'&'+bad).status==400,'fragment rejects '+bad)
    verify(p.request.post(fragment).status==405,'fragment read only')
    verify(visit(q+'&project_search=shop')==200 and not p.locator('#project-search li').count(),'no search results outside membership')
    verify(not errors,'browser errors '+str(errors))
    print('PASS',checks,flush=True)
    b.close()
