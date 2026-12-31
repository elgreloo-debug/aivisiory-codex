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
routes={'google':'/analysis-workspace',**routes}
focus={'pages':'#project-pages','history':'#project-reports','monitoring':'#monitor-panel',
       'reports':'#recent-reports','project':'#project-audit','projects':'#project-search',
       'transactions':'#payment-status'}
showcase=os.getenv('AIV_SHOWCASE')=='1'
auth=('login','register','forgot-password','resend-verification','reset-password','verify-email')
if showcase:
    routes.update({k:'/'+k for k in (*auth,'ai-demo','seo-preview')})
    routes.update({'welcome':'/dashboard','pick-project':'/analysis-workspace','google-setup':'/analysis-workspace',
                   'ticket':'/dashboard/support','create':'/dashboard','plan-fixed':'/seo-action-workspace'})
    routes.update({f'site-{n}':'/analysis-workspace' for n in range(44,93)})
    routes.update({f'import-{n}':'/analysis-workspace' for n in range(10,22)})
env=dict(os.environ,AIV_GALLERY='1')
with subprocess.Popen([env['PHP_BIN'],'-d','display_errors=stderr','tests/integration/customer_routes.php'],
                      env=env,stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        (sid,_),project,report,url_id,*extra=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=env['CHROME_BIN'])
            page=browser.new_page()
            page.set_default_timeout(20000)
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            titles={}
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            def check_switch(width,key):
                bar=page.locator('.av-switch')
                bar.locator('.av-add').wait_for(state='visible')
                assert bar.count()==1,key
                select=bar.locator('select')
                assert select.is_visible() and select.locator('option').count()>=(1 if showcase else 2),key
                add=bar.locator('.av-add')
                assert add.get_attribute('aria-label')=='Добавить проект',key
                assert add.locator('span').is_visible()==(width>=768),(key,width)
                a,b=select.bounding_box(),add.bounding_box()
                assert a['width']>=80 and b['x']>=a['x']+a['width']-1 and b['x']+b['width']<=width+1,(key,width,a,b)
            assert page.goto(base+'/aivisiory/dashboard?lang=ru').ok
            page.locator('header.top .av-add').click()
            assert page.locator('#hostname').evaluate('n=>n===document.activeElement')
            if not showcase:
                page.select_option('#active-project',label='second.example')
                page.locator('#projects button').click()
                assert page.locator('#active-project option:checked').inner_text()=='second.example'
                page.locator('.av-language > summary').click()
                page.locator('.av-language a[lang=uk]').click()
                assert page.locator('html').get_attribute('lang')=='uk'
                assert page.locator('#active-project option:checked').inner_text()=='second.example'
            assert page.goto(base+'/aivisiory/dashboard?lang=ru').ok
            page.locator('.av-language > summary').click()
            page.locator('.av-language a[lang=en]').click()
            assert page.locator('html').get_attribute('lang')=='en'
            page.locator('.av-language > summary').click()
            page.locator('.av-language a[lang=ru]').click()
            page.locator('.account-links > summary').click()
            page.locator('.account-links .av-more-links').click()
            page.get_by_text('Демо кабинета',exact=True).click()
            page.locator('#latest .row').first.click()
            page.locator('#advice summary').first.click()
            assert page.locator('#advice details[open] p').is_visible()
            for fragment in ('home','audit'):
                page.evaluate('hash=>location.hash=hash',fragment)
                page.wait_for_selector('#gauge' if fragment=='audit' else '#latest')
                for width in (1536,1280,390,320):
                    page.set_viewport_size(dict(width=width,height=844))
                    check_switch(width,fragment)
                    if showcase and width in (1536,390):
                        page.screenshot(path=str(out/f'demo-{fragment}-{width}.jpg'),quality=86,full_page=True)
                    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'),(fragment,width)
            assert not errors,errors
            for key,path in routes.items():
                url=base+'/aivisiory'+path.replace('{id}',str(report if key=='page_report' else project))
                url+=f'?lang=ru&project_id={project}'
                if key.isdigit():
                    url+='&'+('study' if int(key)<44 else 'research')+'='+key
                url+={'seo-action-workspace':'&plan=1','site':'&research=44&view=site','google':'&google=1'}.get(key,'')
                if showcase:
                    if key in auth:
                        page.context.clear_cookies()
                        url=base+'/aivisiory'+path+'?lang=ru'
                        if key in ('reset-password','verify-email'):
                            url+='&token='+'0'*64
                    if key in ('welcome','pick-project','google-setup','create'):
                        url=base+'/aivisiory'+path+'?lang=ru'+('&google=1' if key=='google-setup' else '')
                    if key=='plan-fixed':url+='&plan=1&filter=fixed'
                    if key=='site':url+='&find=no-matches.example'
                    if key.startswith('site-'):url+='&research='+key[5:]+'&view=site'
                    if key.startswith('import-'):url+='&study='+key[7:]+'&open_import=1&version='+str(extra[0][key[7:]])
                    if key.isdigit() and int(key)>=44:url+='&view=demo'
                response=page.goto(url)
                assert response.ok,(key,response.status)
                assert page.locator('link[href*="vision.css"]').count(),key
                if key not in auth:
                    page.locator('.av-mast .av-initial').wait_for()
                    assert page.locator('.av-mast .av-name').text_content()=='Анна Соколова',key
                    assert page.locator('.av-mast .av-balance strong').inner_text()==('$75.00' if showcase else '$27.40'),key
                if key=='dashboard' and os.getenv('AIVISIORY_LARGE_DATASET_ENABLED')=='YES':
                    assert page.locator('.client-rail a[href*="large-datasets?"]').count()==1
                if showcase:
                    if key in auth:
                        page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                    if key=='analysis-workspace':
                        picker=page.locator('#workspace-page-picker')
                        initial=picker.input_value()
                        assert picker.locator('option').count()>1
                        picker.select_option(index=1)
                        assert picker.input_value()==page.locator('#selected-url-id').input_value()
                        assert picker.locator('option:checked').inner_text()==page.locator('#selected-url').inner_text()
                        picker.select_option(initial)
                    if key=='create':
                        page.locator('#create-site').evaluate("n=>{n.open=true;n.scrollIntoView()}")
                        focus[key]='#create-site'
                    if key=='ticket':
                        page.locator('a[href*="ticket_id="]').first.click()
                    if key=='ai-demo':
                        page.fill('#observation','На странице каталога отсутствует описание для поисковой выдачи.')
                        page.fill('#objective','Повысить CTR каталога кофе')
                        page.click('#submit-demo')
                    if key=='local-page-workspace':
                        page.fill('#project',str(project))
                        page.fill('#url','https://large.example/catalog')
                        page.fill('#html','<html lang="ru"><head><title>Каталог кофе</title></head><body><h1>Кофе в зернах</h1><p>Кофе свежей обжарки с доставкой.</p></body></html>')
                        page.click('#run')
                    if key.startswith('site-'):
                        assert page.locator('main .report-overview').count()==1,key
                    if key.startswith('import-'):focus[key]='#import'
                if key=='competitors':
                    assert page.goto(base+f'/aivisiory/analysis-workspace?lang=ru&project_id={project}&research=47&view=demo').ok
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
                    if key not in auth:check_switch(w,key)
                    page.evaluate('window.scrollTo(0,0)')
                    if key in focus:
                        page.evaluate('s=>document.querySelector(s)?.scrollIntoView()',focus[key])
                    if w!=320:
                        full=showcase and key not in focus and page.evaluate('document.documentElement.scrollHeight<=6000')
                        page.screenshot(path=str(out/f'{key}-{w}.jpg'),quality=86,full_page=full)
                    if key in ('dashboard','seo-reports'):
                        menu=page.locator('.av-mast .account-links')
                        menu.locator('summary').click()
                        assert menu.locator('a[href$="#profile"]').is_visible()
                        rect=menu.locator('.av-pop').bounding_box()
                        assert rect['x']>=0 and rect['x']+rect['width']<=w,(key,w,rect)
                        if key=='dashboard' and w!=320:page.screenshot(path=str(out/f'profile-menu-{w}.jpg'),quality=94)
                        page.keyboard.press('Escape')
                        assert not menu.evaluate('el=>el.open')
                    excess=page.evaluate('document.documentElement.scrollWidth-innerWidth')
                    if excess>0:
                        errors.append((key,w,excess))
                titles[key]=page.locator('h1').first.inner_text()[:100]
                print('OK',key,titles[key],flush=True)
            assert not errors,errors
            browser.close()
            if showcase:
                from showcase_index import build
                build(out,titles)
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=10)==0
