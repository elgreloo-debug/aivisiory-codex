"""Render synthetic cabinet screens. Requires the disposable customer_routes test server."""
import json
import os
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright

if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable database required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
out=Path(os.environ['AIV_GALLERY_DIR'])
out.mkdir(exist_ok=True)
routes={r['id']:r['path'] for r in json.loads(Path('config/routes.json').read_text())
        if r['zone']=='customer' and not r['path'].startswith('/api/')}
for path in ('account-security','analysis-workspace','project-seo-comparison','seo-action-workspace',
             'seo-reports','project-archives','project-history','project-delete','account-delete',
             'large-datasets','local-page-workspace'):
    routes[path]='/'+path
for i in [*range(10,22),*range(44,93)]:
    routes[str(i)]='/analysis-workspace'
routes['site']='/analysis-workspace'
routes['google']='/analysis-workspace'
focus={'pages':'#project-pages','history':'#project-reports','monitoring':'#monitor-panel',
       'reports':'#recent-reports','project':'#project-audit','projects':'#project-search',
       'transactions':'#payment-status'}
env=dict(os.environ,AIV_GALLERY='1')
with subprocess.Popen([env['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      env=env,stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,report,url_id=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=env['CHROME_BIN'])
            page=browser.new_page()
            page.set_default_timeout(7000)
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            assert page.goto(base+'/aivisiory/dashboard?lang=ru').ok
            page.get_by_text('Демо кабинета',exact=True).click()
            page.locator('#latest .row').first.click()
            page.locator('#advice summary').first.click()
            assert page.locator('#advice details[open] p').is_visible()
            for fragment in ('home','audit'):
                page.evaluate('hash=>location.hash=hash',fragment)
                page.wait_for_selector('#gauge' if fragment=='audit' else '#latest')
                for width in (1536,1280,390,320):
                    page.set_viewport_size(dict(width=width,height=844))
                    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'),(fragment,width)
            assert not errors,errors
            for key,path in routes.items():
                url=base+'/aivisiory'+path.replace('{id}',str(report if key=='page_report' else project))
                url+=f'?lang=ru&project_id={project}'
                if key.isdigit():
                    url+='&'+('study' if int(key)<44 else 'research')+'='+key
                url+={'seo-action-workspace':'&plan=1','site':'&research=44&view=site','google':'&google=1'}.get(key,'')
                assert page.goto(url).ok,key
                if key=='competitors':
                    assert page.goto(base+f'/aivisiory/analysis-workspace?lang=ru&project_id={project}&research=47').ok
                if key=='recommendations':
                    assert page.goto(base+f'/aivisiory/seo-reports?lang=ru&project_id={project}&actions=1').ok
                if key.isdigit():
                    assert page.locator('.overview-plot progress').count() in range(1,8),key
                    assert page.locator('.overview-tip a').is_visible(),key
                    assert page.locator('.overview-plot h2').inner_text().startswith('DEMO'),key
                if key.isdigit() and int(key)>=44:
                    assert page.locator('.overview-tip p').inner_text().strip(),key
                    first=page.locator('#report-table tbody tr').first
                    shown=page.locator('.v-preview dd').all_text_contents()
                    assert shown==first.locator('td').all_text_contents()[:4],key
                if key=='seo-action-workspace':
                    assert page.locator('article').count()>0
                if key=='page_report':
                    assert page.locator('.v-center .v-ring b').inner_text().endswith('%')
                    assert page.locator('.recommendation-overview li').count()==page.locator('#report-content .recommendation').count()>0
                for w,h in [(1536,1024),(390,844),(320,740)]:
                    page.set_viewport_size(dict(width=w,height=h))
                    page.evaluate('window.scrollTo(0,0)')
                    if key in focus:
                        page.evaluate('s=>document.querySelector(s)?.scrollIntoView()',focus[key])
                    if w!=320:
                        page.screenshot(path=str(out/f'{key}-{w}.jpg'),quality=86)
                    excess=page.evaluate('document.documentElement.scrollWidth-innerWidth')
                    if excess>0:
                        errors.append((key,w,excess))
                print('OK',key,page.locator('h1').first.inner_text()[:100],flush=True)
            assert not errors,errors
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
