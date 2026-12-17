"""Invoked by client_services_fixture.php on a fresh loopback server."""
import os
import re
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright
address=os.environ['DASHBOARD_ADDRESS']
if not re.fullmatch(r'127\.0\.0\.1:[0-9]+',address):
    raise ValueError('Only a local test server is allowed')
base='http://'+address
root=base+'/aivisiory/dashboard?'
project=os.environ['PROJECT']
with sync_playwright() as pw:
    b=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
    p=b.new_page()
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
        p.click('#service-history summary')
        verify(p.locator('#service-history form :is(input:not([type=hidden]),select)').evaluate_all('els=>els.length===6&&els.every(e=>e.labels.length>0)'),'labels')
        verify(p.evaluate('document.body.scrollWidth<=innerWidth'),'mobile layout')
        p.select_option('[name=service_kind]','decline_detection')
        p.select_option('[name=service_state]','NEEDS_DATA')
        p.select_option('[name=service_order]','oldest')
        p.fill('[name=service_from]','2026-01-01')
        p.fill('[name=service_to]','2026-01-12')
        navigate('#service-history button')
        verify(listed()==ids[1:11:2],'combined filters')
        verify(p.input_value('[name=report_url]')=='demo','keep SEO filter')
        navigate('#service-history [rel=next]')
        verify(listed()==[ids[11]],'inclusive end date')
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
        navigate('#service-history button')
        verify(listed()==[ids[0]],'find by id')
        verify(visit(q+'&service_number='+ids[12])==200 and not listed() and p.locator('.service-count').inner_text().endswith(' 0'),'other user excluded')
        verify(visit(q+'&service_page=999999')==200 and listed()==ids[:2][::-1],'page clamp')
        verify(visit(q+'&service_kind=page_seo')==200 and not listed(),'no matches')
        verify(visit(q+'&service_from=2026-01-01&service_to=2026-01-01')==200 and listed()==ids[:1],'inclusive start')
        for bad in ['project_search[]=a','project_search=x&search_page=-1','project_search='+'x'*254,'service_number=0','service_number[]=1','service_number=1e2','service_kind=bad%20id','service_state=x','service_order=x','service_from=2026-02-30','service_from=2026-03-02&service_to=2026-03-01','service_page=-1','keep_service_page[]=1']:
            verify(visit(q+'&'+bad)==400 and p.locator('[role=alert]').count()==1,'invalid '+bad)
        verify(visit('project_id='+os.environ['OTHER'])==200 and not listed(),'other project')
        print(lang,checks,'passed',flush=True)
    p.context.clear_cookies()
    p.context.add_cookies([dict(name='PHPSESSID',value=os.environ['READER'],url=base)])
    verify(visit(q)==200 and listed()==[ids[12]],'reader sees own')
    verify(visit(q+'&service_number='+ids[0])==200 and not listed(),'reader cannot find owner report')
    verify(visit(q+'&project_search=shop')==200 and not p.locator('#project-search li').count(),'no search results outside membership')
    verify(not errors,'browser errors '+str(errors))
    print('PASS',checks,flush=True)
    b.close()
