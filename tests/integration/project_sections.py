"""Switch between authorized projects without leaking old report or page identifiers."""
import json
import os
import subprocess
from urllib.parse import urlsplit, parse_qs, urlencode
from playwright.sync_api import sync_playwright
from cabinet_prototype import check_destinations

assert __debug__ and os.environ['AIVISIORY_ENV']=='test' and os.environ['AIVISIORY_DISPOSABLE_DB']=='YES'
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
engine=os.environ['UI_ENGINE']
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/history_links.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,_=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_context(viewport={'width':375,'height':667}).new_page()
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(7000)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            for lang in ['ru','uk','en']:
                check_destinations(page,base,project,lang,engine)
                for section,params in [
                    ('analysis-workspace',{'google':'1'}),
                    ('seo-reports',{}),('seo-reports',{'actions':'1'}),
                    ('seo-action-workspace',{'plan':'1'}),('seo-action-workspace',{'progress':'1'}),
                    ('seo-preview',{}),('analysis-workspace',{'study':'10'}),
                    ('analysis-workspace',{'research':'44','view':'site'}),
                    ('analysis-workspace',{'focus_service':'metadata'})]:
                    path=f'{base}/aivisiory/{section}'
                    url=path+'?'+urlencode(dict(lang=lang,project_id=project,**params))
                    response=page.goto(url)
                    assert response.ok,(url,response.status)
                    page.locator('.av-language').wait_for(state='attached')
                    picker=page.locator('.av-switch select').first
                    choice=picker.locator('option',has_text='second.example').get_attribute('value')
                    assert picker.input_value()==str(project) and choice!=str(project)
                    picker.focus()
                    picker.select_option(choice)
                    page.keyboard.press("Escape")
                    page.wait_for_timeout(600)
                    assert page.url==url and picker.input_value()==str(project),(url,page.url,picker.input_value())
                    assert picker.evaluate("e=>document.activeElement===e")
                    assert not page.locator("main[data-project-pending]").count()
                    if 'google' in params or section=='seo-preview':
                        page.context.set_offline(True)
                        page.wait_for_function('!navigator.onLine')
                        picker.select_option(choice)
                        page.wait_for_timeout(600)
                        assert picker.input_value()==str(project),(url,'stale domain offline')
                        page.context.set_offline(False)
                        page.wait_for_function('navigator.onLine')
                        page.wait_for_timeout(550)
                        assert page.url==url and picker.input_value()==str(project)
                    with page.expect_navigation() as change:
                        picker.select_option(choice)
                    assert change.value.ok,(url,change.value.status)
                    page.locator('.av-language').wait_for(state='attached')
                    assert picker.input_value()==choice,(url,page.url)
                    assert urlsplit(page.url).path==urlsplit(path).path,(url,page.url)
                    expected={k:[v] for k,v in dict(project_id=choice,lang=lang,**params).items()}
                    assert parse_qs(urlsplit(page.url).query)==expected,(url,page.url)
                    if 'google' in params:
                        assert page.inner_text('#heading')=='second.example'
                        assert page.locator('#gsc dl,#ga4 dl').count()==0
                        help_box=page.locator('#google-access-help')
                        help_box.locator('summary').click()
                        assert help_box.locator('li').count()==3
                        assert {'ru':'одного часа','uk':'однієї години','en':'one hour'}[lang] in help_box.inner_text()
                    if 'focus_service' in params:
                        assert page.input_value('#service-select')==params['focus_service']
                        assert page.input_value('#selected-url-id')=='0'
                    links=page.locator('.client-rail a[href],.av-language a[href]').evaluate_all('a=>a.map(x=>x.href)')
                    scopes=[parse_qs(urlsplit(link).query)['project_id'] for link in links if 'project_id=' in link]
                    assert scopes and all(ids==[choice] for ids in scopes),(url,scopes)
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),url
                    assert not errors,errors
                    print('PASS',engine,lang,section,params,flush=True)
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
