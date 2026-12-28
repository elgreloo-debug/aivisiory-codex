"""Lose a committed response, then submit the unchanged input from the real service form."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Test fixture required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
fixture=fixture.replace("['service_import_sessions','service_runs']","['service_import_sessions','service_runs','project_urls']")
# The fixture itself disables CLI-only cookie/cache headers and checks cleanup.
with subprocess.Popen([os.environ['PHP_BIN'],'-r',fixture],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as child:
    try:
        sid,_,project=json.loads(child.stdout.readline())
        attempts=[]
        def intercept(route):
            req=route.request
            if not req.url.startswith(base+'/'):
                return route.abort()
            if req.method=='POST' and 'application/json' in req.headers.get('content-type','') and req.post_data_json.get('report_kind')=='service':
                attempts.append(req.post_data_json['request_key'])
                if len(attempts)==1:
                    response=route.fetch()
                    assert response.ok
                    return route.abort('connectionreset')
            route.continue_()
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            page=browser.new_page(viewport={'width':360,'height':800})
            page.set_default_timeout(8000)
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',intercept)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            assert page.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang=ru').ok
            page.locator('#project-start[data-stage="empty"]').wait_for()
            page.locator('#intake-form textarea').fill('https://large.example/alpha\nhttps://large.example/beta')
            page.locator('#intake-form [data-mode=preview]').click()
            page.locator('#save-urls').click()
            page.locator('#project-start[data-stage="ready"]').wait_for()
            page.locator('nav.line a.button[href="#project-pages"]').click()
            options=page.locator('#url-list .select-url')
            assert options.count()==2
            for option in options.all():
                option.press('Enter')
                assert page.locator('#service-page-context bdi').text_content()==option.get_attribute('data-url')
            assert page.locator('nav.line a.button[href="#check-page"]').count()==1
            page.reload()
            page.locator('#project-start[data-stage="ready"]').wait_for()
            details=page.locator('#service-workbench > details').first
            if not details.evaluate('e=>e.open'):
                details.locator('summary').first.press('Enter')
            page.select_option('#service-select','decline_detection')
            raw=page.locator('#service-data')
            if not raw.is_visible():
                page.locator('#service-data-label').press('Enter')
            data={'history':[{'date':'2026-01-01','value':100},{'date':'2026-01-02','value':80}]}
            raw.fill(json.dumps(data))
            raw.blur()
            run=page.locator('#service-run')
            run.press('Enter')
            page.locator('#service-message[role=alert]').wait_for()
            assert page.locator('#project-start[data-stage="ready"]').count()==1
            assert len(attempts)==1 and json.loads(raw.input_value())==data and run.is_enabled()
            run.press('Enter')
            page.locator('#service-permalink:visible').wait_for()
            assert len(attempts)==2 and attempts[0]==attempts[1]
            child.stdin.write('read\n')
            child.stdin.flush()
            assert json.loads(child.stdout.readline())[-1]==1
            assert page.locator('#report-overview a[href="#service-content"]').count()==1
            from urllib.parse import parse_qs, urlparse
            saved_id=int(parse_qs(urlparse(page.url).query)['service_report_id'][0])
            refresh=page.locator('#report-overview a[href$="#report-overview"]')
            assert refresh.count()==1
            with page.expect_navigation(wait_until='load') as nav:
                refresh.click()
            response=nav.value
            assert response is not None and response.ok, ('summary did not load by GET',response.status if response else None)
            query=parse_qs(urlparse(page.url).query)
            assert query.get('project_id')==[str(project)] and query.get('lang')==['ru']
            assert 'service_report_id' not in query
            overview=page.locator('#report-overview')
            assert overview.count()==1, ('missing overview',response.status,errors)
            assert overview.get_attribute('data-state')!='unavailable', ('server could not read summary',errors)
            overview.locator('summary').wait_for()
            assert page.locator(f'#report-overview li a[href*="service_report_id={saved_id}#"]').count()==1
            assert not page.locator('#project-start').count()
            assert not errors,errors
            browser.close()
        print('PASS committed response lost, draft retained, explicit retry, one saved report')
    finally:
        child.stdin.close()
        if child.wait(timeout=10):
            raise RuntimeError('cleanup failed')
