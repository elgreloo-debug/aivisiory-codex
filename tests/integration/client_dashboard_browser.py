"""Invoked by client_dashboard_fixture.php on a fresh loopback server."""
import os
import re
from urllib.parse import parse_qs, urlencode, urlsplit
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
    for lang,code in [('en','en'),('ru','ru'),('ua','uk')]:
        p.set_viewport_size({'width':360,'height':800})
        q='lang='+lang+'&project_id='+project
        verify(visit(q)==200,'project status')
        verify(p.locator('html').get_attribute('lang')==code,'locale')
        verify(p.locator('#active-project').input_value()==project,'deep link past page one')
        verify(p.locator('.summary strong').all_text_contents()==['53','53','2'],'actual counts')
        today=p.locator('.v-today')
        verify(today.locator('li').count()==7 and today.locator('[aria-current=step]').count()==1,'one current step')
        verify('/saved' in today.inner_text() and today.locator('.v-primary').count()==1,'latest site action')
        original=today.locator('.v-primary').get_attribute('href')
        verify('project_id='+project in original,'project-bound action')
        def current_lists():
            return p.locator('#project-highlights a.v-row').evaluate_all('(rows)=>rows.map(a=>a.href)')
        highlights=current_lists()
        verify(p.locator('a.av-latest').evaluate('a=>a.href')==highlights[0],'latest date opens newest report')
        verify(len(highlights)==4 and len(set(highlights))==2,'one latest check per URL per list')
        verify(all('lang='+code in href and 'project_id='+project in href for href in highlights),'project links')
        verify('/saved' in p.locator('#project-highlights section:last-child .v-row').first.inner_text(),'largest current issue count first')
        verify(visit(q+'&report_url=not-a-match')==200 and today.locator('.v-primary').get_attribute('href')==original,'filters do not change advice')
        verify(current_lists()==highlights,'highlights stable with empty history')
        visit(q)
        verify(p.locator('#recent-reports tbody tr').count()==20,'page size')
        history=sorted(p.locator('#recent-reports tbody tr').evaluate_all(
            'rows=>rows.map(r=>[r.cells[1].textContent,+r.dataset.checkId,r.querySelector("a").href])'))
        plot=p.locator('.av-history-plot')
        ticks=plot.locator('text[y="154"]').all_text_contents()
        verify(len(set(ticks))==len(ticks)>=2,'distinct chart ticks')
        verify(plot.evaluate('s=>s.parentElement.scrollWidth<=s.parentElement.clientWidth+1'),'chart width')
        for index in (0,len(history)//2,len(history)-1):
            p.select_option('#av-report-date',str(index))
            verify(p.locator('.av-point-report').evaluate('a=>a.href')==history[index][2],'selected report URL')
        shares=p.locator('.v-key small').all_text_contents()
        verify(sum(round(float(v.replace(',','.').strip('%'))*10) for v in shares)==1000,'result percentages')
        verify(p.locator('.service-reports li').count()==1,'private results')
        verify(p.locator('.archive-project form').first.evaluate('f=>!f.checkValidity()'),'archive confirmation')
        verify(p.locator('[onsubmit]').count()==0,'no inline scripts')
        verify(p.locator('select').evaluate_all('els=>els.every(e=>e.labels.length>0)'),'labels')
        verify(p.evaluate('document.body.scrollWidth<=innerWidth'),'mobile width')
        verify(p.locator('#recent-reports tr:nth-child(3) td').first.inner_text()=='https://large.example/Проект/Блог','untranslated URLs')
        for suffix in ('pdf','csv'):
            url=p.locator('.service-reports a[href*="format='+suffix+'"]').get_attribute('href')
            verify('report_id='+os.environ['REPORT']+'&' in url,'own id')
            download=p.request.get(base+url)
            verify(download.status==200 and (download.body().startswith(b'%PDF') if suffix=='pdf' else 'text/csv' in download.headers['content-type']),suffix+str(download.status))
            denied=p.request.get(base+url.replace('report_id='+os.environ['REPORT'],'report_id='+os.environ['FOREIGN']))
            verify(denied.status in (403,404),'private export '+str(denied.status))
        token=p.locator('input[name=csrf]').first.input_value()
        saved=p.locator('#recent-reports tbody tr').first.locator('a').first
        verify('check_id='+os.environ['SAVED_CHECK']+'&' in saved.get_attribute('href'),'newest saved id')
        navigate('#recent-reports tbody tr:first-child a:first-child')
        verify(p.locator('#project_id').count()==1 and p.locator('#project_id').input_value()==project,'saved project beyond 50')
        p.locator('#result > ul.result-list > li:has(> strong):has(> p.fact)').first.wait_for()
        text=p.locator('#result').inner_text()
        verify('https://large.example/saved' in text and 'Example title' in text,'preserve saved data')
        verify(p.locator('#result > ul.result-list > li:has(> strong):has(> p.fact)').count()==8,'all eight HTML checks')
        verify({'en':'Use one main','ru':'Используйте один','uk':'Використовуйте один'}[code] in text,'localized H1 advice')
        verify(code=='ru' or not any(x in text for x in ('Используйте','отсутствует','Добавьте','Язык HTML')),'untranslated advice')
        navigate('#manage-actions')
        status=p.locator('#action-h1 select')
        status.wait_for()
        verify(p.locator('html').get_attribute('lang')==code,'workspace language')
        verify(p.locator('#actions .item').count()==7,'saved issues without stored action plan')
        verify(p.evaluate('document.body.scrollWidth<=innerWidth'),'mobile workspace')
        focus=p.locator('#next-actions')
        links=focus.locator('ol a')
        verify(links.count()==3 and focus.locator('h2').inner_text()=={'ru':'С чего начать','en':'Where to start','uk':'З чого почати'}[code],'three localized next steps')
        target=links.first.get_attribute('href')[1:]
        p.select_option('#status-filter','DONE')
        links.first.press('Enter')
        verify(p.evaluate('document.activeElement.id')==target and p.locator('#status-filter').input_value()=='all','reveal a filtered action')
        p.click('#snapshot summary')
        verify(p.locator('#snapshot li').count()==8,'all saved findings')
        p.click('#snapshot a[href="#action-h1"]')
        verify(p.evaluate("document.activeElement.id==='action-h1'"),'jump to task')
        p.click('#verification-load')
        p.locator('#verification-load:enabled').wait_for()
        verify(p.locator('#verification-summary strong').all_text_contents()==['1','7','0'],'comparison '+p.locator('#verification-message').inner_text()+str(errors))
        verify(p.locator('#verification-details article').count()==8,'before and after')
        p.select_option('#verification-filter','verified')
        verify(p.locator('#actions [data-fixed="http_status"]').count()==1 and not p.locator('#actions select').count(),'verified evidence stays visible and read only')
        p.select_option('#verification-filter','unverified')
        verify(p.locator('#actions select').count()==7,'unresolved tasks')
        p.click('#filters-reset')
        for value in ('IN_PROGRESS','DONE'):
            with p.expect_response(lambda r:'/action-progress?' in r.url and r.request.method=='POST') as saved_action:
                status.select_option(value)
            verify(saved_action.value.status==200,'save '+value)
            p.locator('#action-h1 select:enabled:focus').wait_for()
            verify(status.input_value()==value,'status and focus')
        verify(p.locator('#verification-summary strong').first.inner_text()=='1','manual completion is independent')
        p.reload()
        verify(status.input_value()=='DONE','progress survived reload')
        verify(focus.locator('.plan-counts span').first.inner_text().endswith('· 6') and not focus.locator('[href="#action-h1"]').count(),'done excluded')
        focus.locator('a[href="#verification"]').press('Enter')
        verify(p.evaluate('document.activeElement.id')=='verification-load','verify without running a live check')
        p.select_option('#status-filter','DONE')
        verify(p.locator('#actions .item').count()==1,'filter done')
        p.click('#filters-reset')
        verify(p.locator('#actions .item').count()==7,'clear filters')
        scope=dict(project_id=project,url_id=os.environ['URLID'],check_id=os.environ['BASELINE'],lang=lang)
        endpoint=base+'/aivisiory/action-progress?lang='+code
        body=dict(scope,csrf=token,status='DONE',finding_id='h1')
        verify(p.request.post(endpoint,form=dict(body,csrf='invalid')).status==403,'CSRF')
        verify(p.request.post(endpoint,form=body).status==409,'historical write denied')
        verify(p.request.post(endpoint,form=dict(body,check_id=os.environ['SAVED_CHECK'],status='UNKNOWN')).status==422,'invalid status')
        for key in ('REVOKED','ARCHIVED','OTHER'):
            denied=dict(body,project_id=os.environ[key],check_id=os.environ['SAVED_CHECK'])
            verify(p.request.post(endpoint,form=denied).status==403,'project write isolation '+key)
            verify(p.request.get(base+'/aivisiory/fix-verification?'+urlencode(dict(scope,project_id=os.environ[key]))).status==403,'comparison isolation '+key)
        p.goto(base+'/aivisiory/seo-action-workspace?'+urlencode(scope))
        verify(status.is_disabled() and focus.is_hidden(),'historical read only')
        navigate('#latest-report')
        verify(status.input_value()=='DONE' and status.is_enabled(),'return to current')
        navigate('main nav a')
        verify(p.locator('#active-project').input_value()==project,'back to the same project')
        detail=p.locator('.service-reports a').first.get_attribute('href')
        verify(p.request.get(base+detail).status==200,'service report')
        verify('12.5 / 100' in p.locator('.project-grade').inner_text(),'mean latest per URL, invalid omitted')
        with p.expect_response(lambda res:'report_fragment=1' in res.url) as batch:
            p.locator('#recent-reports .grid-more').click()
        verify(batch.value.status==200 and batch.value.text().count('data-check-id=')==20,'one report batch')
        p.locator('#recent-reports tbody tr').nth(39).wait_for(state='attached')
        verify(p.locator('.av-history-select option').count()==41,'graph selector updated')
        verify(p.locator('#recent-reports tbody tr').count()==40,'expand report window')
        visit(q)
        navigate('#recent-reports nav a')
        verify(p.locator('#recent-reports tbody tr').count()==20 and 'report_page=2' in p.url,'second report page')
        verify(current_lists()==highlights,'highlights stable with pagination')
        if p.locator('.av-language').count(): p.locator('.av-language > summary').click()
        navigate('.locale-switch [lang="'+('ru' if code=='en' else 'en')+'"]')
        verify(p.locator('#active-project').input_value()==project and p.locator('#recent-reports tbody tr').count()==20 and 'report_page=2' in p.url,'language retains page')
        visit(q)
        p.fill('[name=report_url]','Проект')
        p.select_option('[name=report_status]','issues')
        p.select_option('[name=report_sort]','oldest')
        p.fill('[name=report_from]','2026-01-03')
        p.fill('[name=report_to]','2026-01-07')
        p.locator('#recent-reports form button').click()
        p.locator('#recent-reports tbody tr').nth(3).wait_for(state='detached')
        verify(p.locator('#recent-reports tbody tr').count()==3,'inclusive dates')
        verify(current_lists()==highlights,'highlights stable with date and issue filters')
        verify(p.locator('#recent-reports tbody tr').first.inner_text().find('2026-01-03')>=0,'oldest first')
        navigate('#recent-reports tbody tr:first-child a:last-child')
        navigate('main nav a[href*="/dashboard?"]')
        verify(p.locator('#recent-reports tbody tr').count()==3 and p.input_value('[name=report_url]')=='Проект','SEO return filters')
        verify(p.input_value('[name=report_sort]')=='oldest' and p.input_value('[name=report_to]')=='2026-01-07','SEO return ordering')
        verify(p.locator('#recent-reports').evaluate('e=>e===document.activeElement'),'SEO return focus')
        if p.locator('.av-language').count(): p.locator('.av-language > summary').click()
        navigate('.locale-switch [lang="'+('uk' if code=='ru' else 'ru')+'"]')
        verify(p.locator('[name=report_url]').input_value()=='Проект' and p.locator('#recent-reports tbody tr').count()==3,'language retains filters')
        navigate('.report-reset')
        verify(p.locator('#recent-reports tbody tr').count()==20,'reset')
        verify(visit(q+'&'+urlencode({'report_url':'і'*200}))==200 and p.locator('#recent-reports [role=status]').count()==1,'Unicode filter')
        for bad in ['report_from=2026-02-30','report_to=2026-01-02&report_from=2026-01-03','report_url[]=x','report_status=bad','report_sort=x','report_page=-1',urlencode({'report_url':'і'*201})]:
            verify(visit(q+'&'+bad)==400 and p.locator('[role=alert]').count()==1,'invalid filter '+bad[:30])
        navigate('main a')
        verify(p.locator('#active-project').input_value()==project,'error recovery')
        for key in ('REVOKED','ARCHIVED'):
            blocked=base+'/aivisiory/seo-preview?lang='+lang+'&project_id='+os.environ[key]
            verify(p.request.get(blocked).status==404,'preview unavailable '+key)
            verify(visit('lang='+lang+'&project_id='+os.environ[key])==404 and 'large.example' not in p.content(),key)
        verify(visit('lang='+lang+'&project_page=1')==200 and p.locator('#active-project option').count()==21 and p.locator('.start-project .go-audit').count()==1 and p.locator('#active-project').input_value()=='','welcome and first 20 projects')
        p.locator('.project-switcher .av-project-find').click()
        matches=p.locator('#av-project-dialog .av-project-hits button')
        more_projects=p.locator('#av-project-dialog .av-project-next')
        more_projects.wait_for(state='visible')
        # Layout regression only. Supply the measured visible height independently
        # of the layout viewport, then restore the browser's native getter.
        term=p.locator('#av-project-term')
        original_y=term.bounding_box()['y']
        try:
            p.evaluate('''() => {
                Object.defineProperty(visualViewport,'height',{configurable:true,value:439.65625});
                visualViewport.dispatchEvent(new Event('resize'));
            }''')
            verify(more_projects.evaluate('e=>e.getBoundingClientRect().bottom<=visualViewport.height'),
                   'project continuation button below visible area')
            verify(abs(term.bounding_box()['y']-original_y)<1,'search moved after visible height changed')
            verify(p.locator('.av-project-hits').evaluate('e=>e.clientHeight>=44 && e.scrollHeight>e.clientHeight'),
                   'no usable project list scroll area')
        finally:
            p.evaluate('''() => {
                delete visualViewport.height;
                visualViewport.dispatchEvent(new Event('resize'));
            }''')
        verify(more_projects.evaluate('e=>e.getBoundingClientRect().bottom>440'),'project list height did not recover')
        for target in (20,40,53):
            if target>20:more_projects.click()
            matches.nth(target-1).wait_for(state='attached')
            verify(matches.count()==target and len(set(matches.all_text_contents()))==target,'project picker incremental and unique')
        verify(more_projects.is_hidden() and {'site54.test','site55.test'}.isdisjoint(matches.all_text_contents()),'picker honors revoked and archived access')
        p.fill('#av-project-term','https://site53.test/path?ignored=yes')
        matches.filter(has_text='site53.test').first.wait_for(state='attached')
        verify(matches.all_text_contents()==['site53.test'],'URL search by host')
        matches.first.click()
        verify(p.locator('#active-project option:checked').inner_text()=='site53.test' and p.locator('#active-project option').count()==21,'remote choice retained within 20 projects')
        p.locator('#active-project').press('Escape')
        verify(p.input_value('#active-project')=='','cancel remote choice')
        endpoint=root+'project_menu=1&projects_only=1&lang='+lang
        for key in ('ARCHIVED','REVOKED'):
            items=p.request.get(endpoint+'&project_id='+os.environ[key]).json()['projects']
            verify(len(items)==20 and all(row['id']!=os.environ[key] for row in items),'pinned choice restricted by membership')
        verify(p.request.get(endpoint+'&search_page=0').status==400,'invalid project picker page')
        catalog=p.locator('[data-grid="project_"]')
        verify(catalog.locator('tbody tr').count()==20,'initial project page')
        for target in (40,53):
            catalog.locator('button[data-grid-more]').click()
            catalog.locator('tbody tr').nth(target-1).wait_for(state='attached')
            verify(catalog.locator('tbody tr').count()==target,'append project page')
        verify(catalog.locator('[data-grid-more]').count()==0,'last project page')
        p.select_option('#active-project',os.environ['OTHER'])
        navigate('.project-switcher button')
        verify('/saved' not in today.inner_text() and today.get_attribute('data-step') in ('2','3'),'no carry-over to empty project')
        verify(p.locator('.summary strong').all_text_contents()==['53','0','0'] and p.locator('.service-reports').count()==0,'empty project')
        # A browser can restore an unsubmitted choice over a different server-rendered report.
        p.set_viewport_size({'width':{'en':1366,'ru':390,'uk':320}[code],'height':844})
        verify(visit(q+'&queue=issues&report_sort=oldest')==200,'filtered project')
        picker=p.locator('#active-project')
        other=os.environ['OTHER']
        def check_selection(expected,host):
            verify(picker.input_value()==expected and p.locator('h1').first.inner_text()==host,'project matches report')
            verify(p.locator('body[data-picking]').count()==0,'no restored pending selection')
            verify(p.evaluate('document.documentElement.scrollWidth<=innerWidth'),'switcher fits')
            target=p.locator('.client-rail .cr-brand').first.get_attribute('href')
            verify(parse_qs(urlsplit(target).query).get('project_id')==[expected],'sidebar matches report')
            verify(p.locator('html').get_attribute('lang')==code,'switch preserves language')
        picker.select_option(other)
        picker.press('Escape')
        check_selection(project,'large.example')
        picker.select_option(other)
        navigate('.project-switcher button')
        check_selection(other,'second.example')
        verify('report_sort=' not in p.url and 'queue=' not in p.url,'reset project filters')
        p.go_back()
        check_selection(project,'large.example')
        verify('queue=issues' in p.url and 'report_sort=oldest' in p.url,'restore original filters')
        p.go_forward()
        check_selection(other,'second.example')
        p.set_viewport_size({'width':1280,'height':860})
        verify(visit(q)==200 and p.evaluate('document.body.scrollWidth<=innerWidth'),'desktop width')
        p.keyboard.press('Tab')
        verify(p.locator('.skip-reports').evaluate('el=>el===document.activeElement'),'skip link')
        p.keyboard.press('Enter')
        verify(p.locator('#recent-reports').evaluate('el=>el===document.activeElement'),'report focus')
        navigate('#recent-reports > p a')
        archive=p.locator('[data-grid="archive_"]')
        rows=archive.locator('tbody tr')
        verify(rows.count()==50,'SEO archive first page')
        first=rows.first.locator('a').first.get_attribute('href')
        archive.locator('button[data-grid-more]').click()
        rows.nth(52).wait_for(state='attached')
        verify(rows.count()==53,'expand SEO archive')
        p.goto(p.url+'&archive_page=2')
        verify(rows.count()==3 and first!=rows.first.locator('a').first.get_attribute('href'),'older reports')
        archive.locator('a[rel=prev]').click()
        rows.nth(49).wait_for(state='attached')
        verify(rows.first.locator('a').first.get_attribute('href')==first,'archive return')
        print(lang,checks,'passed',flush=True)
    p.context.clear_cookies()
    verify(p.request.get(root+'project_id='+project,max_redirects=0).status==303,'anonymous dashboard')
    p.context.add_cookies([dict(name='PHPSESSID',value=os.environ['READER'],url=base)])
    verify(visit('project_id='+project)==200,'reader dashboard')
    verify(p.locator('.archive-project,.create-project').count()==0,'no manager actions')
    verify('service_report_id='+os.environ['FOREIGN'] in p.content() and p.locator('.service-reports li').count()==1,'reader own report')
    navigate('#recent-reports tbody tr:first-child a:last-child')
    verify(status.input_value()=='NOT_STARTED','separate user progress')
    # Deliberately unordered input. Keep the ranking check independent of fixture SEO scores.
    def ranked(route):
        payload=route.fetch().json()
        tasks=payload['action_plan']
        for step in tasks:
            step.update(priority='low',status='NOT_STARTED')
        tasks[0].update(priority='critical',status='DISMISSED')
        tasks[1].update(priority='high')
        tasks[2].update(priority='high',status='IN_PROGRESS')
        tasks[3].update(priority='critical')
        tasks[4].update(priority='high')
        payload['completion'].update(in_progress=1,dismissed=1,remaining=len(tasks)-1)
        route.fulfill(json=payload)
    def recurring(route):
        payload=route.fetch().json()
        payload['timeline']={'latest':{ids[4]:{'reappeared':True,'transition_count':2,'last_checked_at':'2026-01-01'}}}
        route.fulfill(json=payload)
    p.route('**/action-progress?*',ranked)
    p.route('**/fix-verification?*',recurring)
    p.reload()
    links.first.wait_for()
    ids=p.locator('#actions article').evaluate_all('nodes=>nodes.map(n=>n.id.slice(7))')
    def order():
        return links.evaluate_all('nodes=>nodes.map(n=>n.hash.slice(8))')
    verify(order()==[ids[3],ids[2],ids[1]],'priority, work in progress, dismissed excluded')
    p.click('#verification-load')
    p.locator('#verification-load:enabled').wait_for()
    verify(order()==[ids[3],ids[4],ids[2]],'recurrence breaks ties after verification')
    verify(not errors,'browser errors '+str(errors))
    print('PASS',checks,flush=True)
    b.close()
