"""Synthetic project and two cookie sessions from client_dashboard_fixture.php."""
import os
import re
from playwright.sync_api import expect, sync_playwright

env=os.environ
assert re.fullmatch(r'127\.0\.0\.1:[0-9]+',env['DASHBOARD_ADDRESS'])
base='http://'+env['DASHBOARD_ADDRESS']
root=base+'/aivisiory/'
project=env['PROJECT']
route=root+'seo-action-workspace?plan=1&lang=ru&project_id='
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=env['CHROME_BIN'])
    p=browser.new_page(viewport={'width':360,'height':800})
    p.set_default_timeout(6000)
    p.set_default_navigation_timeout(25000)
    p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
    if env.get('AXE_SCRIPT'):
        p.add_init_script(path=env['AXE_SCRIPT'])
    errors=[]
    p.on('pageerror',lambda err:errors.append(str(err)))
    def login(key):
        p.context.clear_cookies()
        p.context.add_cookies([dict(name='PHPSESSID',value=env[key],url=base)])
    login('SID')
    assert p.goto(root+'dashboard?lang=ru').status==200
    p.click('.start-project .go-audit')
    assert p.url.endswith('#create-site') and p.locator('#hostname').is_visible()
    assert p.evaluate('document.body.scrollWidth<=innerWidth')
    for view in ('seo-preview?', 'analysis-workspace?research=44&','analysis-workspace?study=10&'):
        assert p.goto(root+view+'lang=ru&project_id='+project).status==200,view
        if 'research' in view:
            p.locator('.grid-tools a').nth(1).click()
            assert 'sort=' in p.url
    for denied in ('ARCHIVED','REVOKED'):
        assert p.request.get(route+env[denied]).status==403,denied
        assert p.request.get(route+env[denied]+'&plan_fragment=1').status==403,denied
    for invalid in ('plan_fragment=1&blocks=2','plan_fragment[]=1','plan_fragment=1&sort=bad','plan_fragment=1&search[]=bad'):
        assert p.request.get(route+project+'&'+invalid).status==422,invalid
    assert p.goto(route+env['OTHER']).status==200 and not p.locator('article').count()
    from urllib.parse import parse_qs
    selected=root+'analysis-workspace?lang=ru&project_id='+project+'&url_id='+env['URLID']
    assert p.goto(selected).status==200
    assert p.locator('#workspace-page-picker').input_value()==env['URLID']
    assert p.request.get(selected.replace('project_id='+project+'&','project_id='+env['OTHER']+'&')).status==422
    languages=p.locator('.av-language')
    languages.locator('summary').click()
    for lang in ('en','uk'):
        link=languages.locator(f'.locale-switch a[lang="{lang}"]')
        assert link.is_visible() and link.inner_text()=={'en':'English','uk':'Українська'}[lang]
        assert parse_qs(link.get_attribute('href').split('?',1)[1].split('#')[0])['url_id']==[env['URLID']]
    languages.locator('summary').click()
    assert p.locator('#selected-url').inner_text()=='https://large.example/saved'
    menu=p.locator('#seo-menu')
    assert menu.locator('[data-kind=core]').count()==35
    def links_keep(expected):
        return menu.locator('a[data-service]').evaluate_all(
            "(links,id)=>links.length===39 && links.every(a=>new URL(a.href).searchParams.get('url_id')===id)",expected)
    assert links_keep(env['URLID'])
    p.locator('#page-factor-index > summary').click()
    p.wait_for_selector('#factor-open:visible')
    assert p.locator('#factor-index-rows a').count()==25
    assert p.locator('#factor-matches').get_attribute('data-total')=='349'
    p.click('#factor-lookup-more')
    p.wait_for_selector('#factor-index-rows li:nth-child(50) a')
    assert p.locator('#factor-index-rows a').count()==50
    factor=p.locator('#factor-lookup')
    factor.fill('A01')
    p.locator('#factor-matches[data-total="1"]').wait_for()
    assert p.locator('#factor-index-rows a').count()==1
    path=p.locator('#factor-index-rows a').first.get_attribute('href')
    assert path.endswith('#factor-A01') and 'url_id='+env['URLID'] in path
    p.locator('#factor-index-rows a').first.click()
    p.wait_for_selector('#factor-catalog[open] #factor-A01[open]')
    assert p.url.endswith(path)
    assert p.locator('#factor-catalog-list > details').count()==1
    assert p.goto(selected).status==200
    assert p.evaluate('document.documentElement.scrollWidth<=window.innerWidth')
    print('PASS page menu, 349 factors, evidence link and page identity')
    # A response for A must neither overwrite B nor present a link for A under B.
    picker=p.locator('#workspace-page-picker')
    other_id=picker.locator('option').evaluate_all('(opts,id)=>opts.find(o=>o.value&&o.value!==id).value',env['URLID'])
    for status in (200,429):
        pending=[]
        def delay(r):
            pending.append(r)
        p.route('**/aivisiory/page-check',delay)
        with p.expect_request('**/aivisiory/page-check'):
            p.click('#check-published')
        picker.select_option(other_id)
        assert links_keep(other_id)
        assert len(pending)==1
        pending[0].fulfill(status=status,json={'status':'SAVED_CHECK','check_id':int(env['SAVED_CHECK']),
                                              'report':{'url':'https://large.example/saved'}})
        p.wait_for_selector('#check-published:enabled')
        assert p.locator('#check-feedback').inner_text()=='' and picker.input_value()==other_id, status
        p.unroute('**/aivisiory/page-check',delay)
        picker.select_option(env['URLID'])
    print('PASS published check ignored stale success and refusal after a page change')
    calls=[]
    def check_page(r):
        calls.append(parse_qs(r.request.post_data))
        if len(calls)==1:
            r.fulfill(status=429,json={'error':'SEO_CHECK_RATE_LIMIT'})
        else:
            r.fulfill(json={'status':'SAVED_CHECK','check_id':int(env['SAVED_CHECK']),'report':{'url':'https://large.example/saved'}})
    p.route('**/aivisiory/page-check',check_page)
    p.click('#check-published')
    p.locator('#check-feedback',has_text='15 минут').wait_for()
    p.click('#check-published')
    p.locator('#check-feedback a').click()
    assert len(calls)==2 and all(v['url_id']==[env['URLID']] and v['project_id']==[project] and v['csrf'] for v in calls)
    p.locator('#action-h1').wait_for()
    p.unroute('**/aivisiory/page-check',check_page)
    invalid=dict(project_id=env['OTHER'],url_id=env['URLID'],csrf=calls[0]['csrf'][0])
    assert p.request.post(root+'page-check',form=invalid).status==403
    report_url=root+'analysis-workspace?lang=ru&project_id='+project+'&service_report_id='+env['REPORT']
    assert p.goto(report_url).status==200
    p.click('.service-next a[href*="plan=1"]')
    assert p.locator('#service-step .step-action').inner_text()
    assert p.request.get(route+project+'&from_report='+env['FOREIGN']).status!=200
    p.click('#service-step > a')
    assert p.locator('.service-next h4').inner_text()=='Следующий шаг'
    p.goto(root+'dashboard?lang=ru&project_id='+project)
    p.click('#project-plan')
    assert p.locator('article').count()==25,p.locator('body').inner_text()[:300]
    assert p.locator('article').first.locator('.critical').count()==1
    assert '/plan-11/' in p.locator('article').first.inner_text()
    assert p.evaluate('document.body.scrollWidth<=innerWidth')
    for width in (320,390,768,1360):
        p.set_viewport_size({'width':width,'height':840})
        assert p.evaluate('document.body.scrollWidth<=innerWidth'),width
    if env.get('AXE_SCRIPT'):
        violations=p.evaluate('''async()=> (await axe.run(document,{runOnly:{type:"tag",values:["wcag2a","wcag2aa","wcag21aa"]}})).violations.map(x=>[x.id,x.nodes[0].target])''')
        assert not violations,violations
    p.set_viewport_size({'width':360,'height':800})
    assert p.locator('[data-tab=fixed] strong').inner_text()=='1'
    assert p.request.get(route+project+'&blocks=2').text().count('<article id="task-')==50
    plan=p.locator('#plan-results')
    cards=plan.locator('article')
    tools=p.locator('#plan-filters')
    expect(tools.locator('form')).to_have_attribute('data-live','1')
    filters=tools.locator('form')
    search=filters.locator('[name=search]')
    marker=p.evaluate('performance.timeOrigin')
    def update(trigger,expected):
        with p.expect_response(lambda r:'plan_fragment=1' in r.url) as part:
            trigger()
        res=part.value
        assert res.ok and res.request.method=='GET',(res.status,res.url)
        body=res.text()
        assert '<!doctype' not in body.lower() and 'id="plan-results"' in body
        assert 'id="service-step"' not in body and 'id="plan-filters"' not in body
        assert body.count('<article id="task-')<=25
        expect(plan).to_have_attribute('aria-busy','false')
        expect(cards).to_have_count(expected)
        assert p.evaluate('performance.timeOrigin')==marker and 'plan_fragment' not in p.url
        return parse_qs(res.url.split('?',1)[1])
    kept=cards.first.locator('[name=due_on]')
    kept.fill('2030-04-25')
    q=update(plan.locator('button.grid-more').click,50)
    assert q['page']==['2'] and 'blocks' not in q and kept.input_value()=='2030-04-25'
    assert len(set(cards.evaluate_all('(list)=>list.map(a=>a.id)')))==50
    kept.fill('')
    added=plan.locator('article[data-page="2"] form:has(option[value=NOT_STARTED][selected])').first
    assert added.locator('[name=csrf]').input_value() and added.locator('[name=project_id]').input_value()==project
    with p.expect_navigation(),p.expect_response(lambda r:'/action-progress?' in r.url and r.request.method=='POST') as saved:
        added.locator('button').click()
    assert saved.value.ok and 'blocks=2' in p.url
    expect(cards).to_have_count(50)
    marker=p.evaluate('performance.timeOrigin')
    if not tools.evaluate('el=>el.open'):
        tools.locator('summary').click()
    q=update(lambda:search.fill('/plan-1/'),7)
    assert q['search']==['/plan-1/'] and all('/plan-1/' in text for text in cards.all_inner_texts())
    q=update(lambda:filters.locator('[name=sort]').select_option('date'),7)
    assert q['sort']==['date'] and q['search']==['/plan-1/']
    assert 'sort=date' in p.locator('.locale-switch a[lang=en]').get_attribute('href')
    update(lambda:search.fill('missing_%'),0)
    update(lambda:search.fill(''),25)
    update(lambda:filters.locator('[name=filter]').select_option('fixed'),1)
    assert plan.locator('.impact').count()==1 and not plan.locator('article form').count()
    assert p.locator('[data-tab=fixed]').get_attribute('aria-current')=='page'
    update(lambda:filters.locator('[name=filter]').select_option('open'),25)
    update(lambda:filters.locator('[name=sort]').select_option('priority'),25)
    assert '/plan-11/' in cards.first.inner_text()
    p.locator('footer a[rel=next]').click()
    assert 'page=2' in p.url
    p.locator('[data-tab=fixed]').click()
    assert p.locator('article').count()==1 and not p.locator('article form').count()
    assert 'http_status' in p.locator('article').inner_text()
    assert '404' in p.locator('.plan-change dd').first.inner_text()
    assert '200' in p.locator('.plan-change dd').last.inner_text()
    p.clock.set_fixed_time("2032-01-01T12:00:00Z")
    p.click('.impact summary')
    panel=p.locator('.impact')
    for i,value in enumerate(['0','3','12','8','','','1.5','2','10','17']):
        panel.locator('input').nth(i).fill(value)
    panel.locator('button').click()
    assert '4 / 5' in panel.locator('[role=status]').inner_text()
    assert 'Рост 4' in panel.locator('.impact-row span').nth(1).inner_text()
    assert '7 п. п.' in panel.inner_text()
    panel.locator('input').last.fill('101')
    panel.locator('button').click()
    assert panel.locator('input:invalid').count()==1 and not panel.locator('[role=status]').inner_text()
    p.locator('article a[href*="auto_verify=1"]').click()
    p.locator('[data-selected-finding=http_status]').wait_for()
    p.goto(route+project+'&filter=retry')
    assert p.locator('article').count()==1 and '/plan-2/' in p.locator('article').inner_text()
    assert p.locator('[data-retry]').count()==1
    assert p.locator('article select').input_value()=='DONE'
    p.locator('article .task-proof summary').press('Enter')
    assert p.locator('[data-proof]').inner_text() and p.locator('[data-verify]').inner_text()
    p.goto(route+project+'&search=/plan-2/')
    assert p.locator('[data-retry]').count()==1
    p.goto(route+project+'&search=/plan-1/')
    assert p.locator('article').count()==7
    card=p.locator('article').filter(has=p.locator('[data-finding=h1]'))
    form=card.locator('form')
    def values():
        return form.evaluate('f=>Object.fromEntries(new FormData(f))')
    before=values()
    endpoint=root+'action-progress?lang=ru'
    assert p.request.post(endpoint,form={**before,'due_on':'2027-02-29'}).status==422
    assert p.request.post(endpoint,form={**before,'csrf':'bad'}).status==403
    form.locator('select').select_option('IN_PROGRESS')
    form.locator('input[type=date]').fill('2020-02-29')
    with p.expect_navigation():
        form.locator('button').click()
    assert values()['due_on']=='2020-02-29'
    p.goto(root+'dashboard?lang=ru&project_id='+project)
    assert '/plan-1/' in p.inner_text('.v-today') and '2020-02-29' in p.inner_text('.v-today')
    p.click('.v-today .v-primary')
    p.wait_for_url(re.compile(r'[?&]filter=late&.*#task-[0-9]+-h1$'), wait_until='load')
    p.locator('article:target [data-finding=h1]').wait_for(state='visible')
    assert 'filter=late' in p.url and p.locator('article:target [data-finding=h1]').count()==1
    assert p.goto(root+'dashboard?lang=ru&project_id='+env['OTHER']).ok
    assert '/plan-1/' not in p.inner_text('.v-today')
    p.goto(route+project+'&search=/plan-1/')
    assert p.request.post(endpoint,form=before).status==409
    p.goto(route+project+'&sort=date')
    assert '/plan-1/' in p.locator('article').first.inner_text()
    p.locator('[data-tab=late]').click()
    assert p.locator('article').count()==1
    assert card.locator('.av-issue-links a').count()==2
    card.locator('a[href$="#action-h1"]').click()
    status=p.locator('#action-h1 select')
    assert status.input_value()=='IN_PROGRESS'
    assert p.evaluate('document.activeElement.id')=='action-h1'
    with p.expect_response(lambda r:'/action-progress?' in r.url and r.request.method=='POST') as saved:
        status.select_option('DONE')
    assert saved.value.status==200
    p.goto(route+project+'&filter=DONE&search=/plan-1/')
    assert values()['due_on']=='2020-02-29'
    assert p.locator('[data-tab=late] strong').inner_text()=='0'
    assert p.locator('[data-tab=fixed] strong').inner_text()=='1'
    with p.expect_navigation():
        form.locator('input[type=date]').fill('')
        form.locator('button').click()
    assert values()['due_on']==''
    p.locator('[data-tab=pending]').click()
    p.locator('[data-tab=pending][aria-current=page]').wait_for()
    pending=card.filter(has_text='/plan-1/')
    pending.locator('[data-impact]').wait_for(state='visible')
    assert pending.count()==1 and 'заголовку' in pending.locator('[data-impact]').inner_text()
    assert not p.locator('[data-retry]').count()
    pending.locator('.plan-recheck').click()
    p.locator("#recheck-run:focus").wait_for()
    assert 'finding=h1' in p.url
    login('READER')
    for lang in ('en','ua'):
        p.goto(route.replace('lang=ru','lang='+lang)+project+'&search=/plan-1/')
        assert values()['status']=='NOT_STARTED' and not values()['due_on']
        assert p.evaluate('document.body.scrollWidth<=innerWidth')
    assert not errors,errors
    print('PASS project plan: 13 URLs, priority, paging, status, dates, conflicts, verification, access and locales')
    browser.close()
