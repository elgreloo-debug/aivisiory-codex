"""Inventory all registered customer HTML routes at mobile width on the local server."""
import json
import os
import subprocess
from pathlib import Path
from urllib.parse import parse_qs,urlsplit
from playwright.sync_api import sync_playwright
from cabinet_keyboard import check_header

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable environment required')
engine=os.getenv('UI_ENGINE','chromium')
assert engine in ('chromium','webkit','firefox')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
routes={r['id']:r['path'] for r in json.loads(Path('config/routes.json').read_text())
        if r['zone']=='customer' and not r['path'].startswith('/api/')}
assert len(routes)==16
for path in ['account-security','analysis-workspace','project-effectiveness','project-seo-comparison',
             'seo-action-workspace','seo-reports','project-archives','project-history','project-delete',
             'account-delete','large-datasets','local-page-workspace','page-check-history']:
    routes[path]='/'+path
with subprocess.Popen([os.environ['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,other),project,report,url_id=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
            page=browser.new_page(viewport={'width':360,'height':800})
            axe=Path(os.environ['AXE_SCRIPT'])
            assert axe.is_file()
            page.add_init_script(path=axe)
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r: r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            page.set_default_timeout(6000)
            guest=browser.new_context()
            peer=browser.new_context()
            peer.add_cookies([dict(name='PHPSESSID',value=other,url=base)])
            errors=[]
            page.on('pageerror',lambda error: errors.append(str(error)))
            for lang in ['en','ru','ua']:
                for key,path in routes.items():
                    path=path.replace('{id}',str(report if key=='page_report' else project))
                    url=f'{base}/aivisiory{path}?lang={lang}&project_id={project}'
                    if key=='page-check-history':
                        url+='&url_id='+str(url_id)
                    denied=guest.request.get(url,max_redirects=0)
                    assert denied.status in (401,403,303),(lang,key,denied.status)
                    if denied.status==303:
                        assert urlsplit(denied.headers['location']).path=='/aivisiory/login'
                    assert 'large.example' not in denied.text()
                    if key in ('project-effectiveness','page-check-history'):
                        api=page.request.get(url,max_redirects=0)
                        assert api.ok and isinstance(api.json(),dict) and 'no-store' in api.headers['cache-control'],key
                        continue
                    if key=='project':
                        # A conflicting query cannot override the project in the path.
                        url=url.replace(f'project_id={project}','project_id=999999999')
                    response=page.goto(url)
                    if key=='large-datasets' and os.getenv('AIVISIORY_LARGE_DATASET_ENABLED')!='YES':
                        assert response.status==404 and not page.locator('#dataset-upload').count()
                        continue
                    assert response.status==200 and 'no-store' in response.headers.get('cache-control',''),(lang,key,response.status)
                    state=page.evaluate('''() => {
                        const ids=Array.from(document.querySelectorAll('[id]'),e=>e.id);
                        return [document.documentElement.lang,document.querySelectorAll('main').length,
                                document.querySelectorAll('main h1').length,document.documentElement.scrollWidth,
                                !!document.title,new Set(ids).size===ids.length]
                    }''')
                    assert state==['uk' if lang=='ua' else lang,1,1,360,True,True],(lang,key,state)
                    assert page.locator('#vision-menu [aria-current]').count()==1,(key,lang)
                    if key in ('dashboard','analysis-workspace','page_report','pages','history','monitoring'):
                        selector='header #active-project' if key=='dashboard' else 'header #project-selector'
                        picker=page.locator(selector)
                        assert picker.count()==1 and picker.is_visible(),(lang,key,selector)
                        purpose=page.locator('main h1 + p')
                        assert purpose.is_visible() and purpose.inner_text().strip(),(lang,key)
                        assert picker.bounding_box()['y'] < purpose.bounding_box()['y'],(lang,key)
                    page.evaluate('document.fonts.ready.then(() => true)')
                    for width in (320,375,768,820,1024,1440):
                        page.set_viewport_size({'width':width,'height':800})
                        layout=page.evaluate('''() => {
                            const title=document.querySelector('main h1').getBoundingClientRect();
                            return [document.documentElement.scrollWidth,title.left,title.right,title.height];
                        }''')
                        assert layout[0]<=width and 0<=layout[1]<layout[2]<=width and layout[3]>0,(lang,key,width,layout)
                    page.set_viewport_size({'width':360,'height':800})
                    if key=='page_report':
                        page.evaluate('window.scrollTo(0, 700)')
                        page.wait_for_function('window.scrollY > 500')
                        assert picker.is_visible() and 0 <= picker.bounding_box()['y'] < 220
                        page.evaluate('window.scrollTo(0, 0)')
                    if key=='dashboard':
                        # The organic competitors report is also listed in the nested services menu.
                        # Verify each top-level shortcut once and keep it scoped to this project.
                        for key_name,value in [('research','47'),('actions','1')]:
                            item=page.locator(f'#vision-menu > a[href*="{key_name}={value}"]')
                            assert item.count()==1,(lang,key_name)
                            target=parse_qs(urlsplit(item.get_attribute('href')).query)
                            assert target[key_name]==[value] and target['project_id']==[str(project)],(lang,key_name)
                        graph=page.locator('.v-pair svg[role=img]').first.get_attribute('aria-label')
                        first_date='11/01/2026' if lang=='en' else '01.11.2026'
                        first_point=graph.split('UTC — ',1)[1].split('. ',1)[0]
                        assert graph.startswith(first_date+' 12:00:00 UTC — '),graph
                        assert ' 4 · ' in first_point and first_point.endswith(' 6'),graph
                    if key=='large-datasets':
                        page.set_viewport_size({'width':320,'height':750})
                        field=page.locator('#upload-file')
                        field.set_input_files(dict(name='long-name-'*12+'data.csv',mimeType='text/csv',buffer=b'query,clicks'))
                        assert field.evaluate('''e=>e.files.length===1 && e.getBoundingClientRect().right<=320
                            && document.documentElement.scrollWidth<=320'''),(lang,key,'file input')
                        field.set_input_files([])
                        page.set_viewport_size({'width':360,'height':800})
                    if key in ('dashboard','page_report'):
                        page.locator('.v-toggle').click()
                        assert page.locator('#vision-menu').is_visible()
                        page.keyboard.press('Escape')
                        assert not page.locator('#vision-menu').is_visible()
                        page.set_viewport_size({'width':1366,'height':950})
                        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),(lang,key)
                        assert page.locator('#vision-menu [aria-current=page]').is_visible()
                        if key=='dashboard':
                            assert page.locator('.v-ring b').inner_text()=='129'
                            assert page.locator('.v-rate').inner_text()=='68%'
                            assert page.locator('.v-pair svg polyline').count()==2
                        else:
                            assert page.locator('.v-audit .v-p1 .v-num').inner_text()=='5'
                            assert page.locator('.v-audit .v-row progress').count()>0
                        page.set_viewport_size({'width':360,'height':800})
                    if key in ('dashboard', 'analysis-workspace'):
                        check_header(page, state[0], key)
                    if key=='seo-action-workspace':
                        assert not page.locator('#verification').is_visible()
                    issues=page.evaluate('''async () => {
                        const options={runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']},
                                       resultTypes:['violations']};
                        const results=await axe.run(options);
                        return results.violations.map(v=>[v.id,v.nodes.map(n=>n.target)]);
                    }''')
                    assert not issues,(lang,key,issues)
                    if key=='page_report':
                        assert peer.request.get(url,max_redirects=0).status==404
                        params=parse_qs(urlsplit(page.url).query)
                        assert params['report_id']==[str(report)] and params['project_id']==[str(project)]
                    if key in ('project','page_report','pages','history','monitoring','analysis-workspace'):
                        assert json.loads(page.locator('#workspace-config').text_content())['project']==project,key
                    targets={'large-datasets':'#dataset-upload','projects':'#project-search','history':'#report-list','pages':'#url-list',
                             'monitoring':'#monitor-form','settings':'#locale','support':'[name=subject]',
                             'batch_imports':'#batch-import-form','competitors':'a[href*="/project-seo-comparison"]',
                             'reports':'a[href*="/seo-reports"]','recommendations':'a[href*="/seo-reports"]'}
                    if key in targets:
                        assert page.locator(targets[key]).count(),(lang,key)
                print('PASS',engine,os.getenv('AIVISIORY_LARGE_DATASET_ENABLED','NO'),lang,len(routes),'customer routes, guest denial, accessibility and private report links',flush=True)
            assert not errors
            browser.close()
    finally:
        proc.stdin.close()
        if proc.wait(timeout=10):
            raise RuntimeError('Route fixture failed')
