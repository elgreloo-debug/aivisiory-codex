"""Invoked by client_dashboard_fixture.php on a fresh loopback server."""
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
    for lang,code in [('en','en'),('ru','ru'),('ua','uk')]:
        p.set_viewport_size({'width':360,'height':800})
        q='lang='+lang+'&project_id='+project
        verify(visit(q)==200,'project status')
        verify(p.locator('html').get_attribute('lang')==code,'locale')
        verify(p.locator('#active-project').input_value()==project,'deep link past page one')
        verify(p.locator('.summary strong').all_text_contents()==['53','53','2'],'actual counts')
        verify(p.locator('#recent-reports tbody tr').count()==20,'page size')
        verify(p.locator('.service-reports li').count()==1,'private results')
        verify(p.locator('.archive-project form').first.evaluate('f=>!f.checkValidity()'),'archive confirmation')
        verify(p.locator('[onsubmit]').count()==0,'no inline scripts')
        verify(p.locator('select').evaluate_all('els=>els.every(e=>e.labels.length>0)'),'labels')
        verify(p.evaluate('document.body.scrollWidth<=innerWidth'),'mobile width')
        verify(p.locator('#recent-reports tr:nth-child(2) td').first.inner_text()=='https://large.example/Проект/Блог','untranslated URLs')
        for suffix in ('pdf','csv'):
            url=p.locator('.service-reports a[href*="format='+suffix+'"]').get_attribute('href')
            verify('report_id='+os.environ['REPORT']+'&' in url,'own id')
            download=p.request.get(base+url)
            verify(download.status==200 and (download.body().startswith(b'%PDF') if suffix=='pdf' else 'text/csv' in download.headers['content-type']),suffix+str(download.status))
            denied=p.request.get(base+url.replace('report_id='+os.environ['REPORT'],'report_id='+os.environ['FOREIGN']))
            verify(denied.status in (403,404),'private export '+str(denied.status))
        saved=p.locator('#recent-reports tbody tr').first.locator('a').first
        verify('check_id='+os.environ['SAVED_CHECK']+'&' in saved.get_attribute('href'),'newest saved id')
        navigate('#recent-reports tbody tr:first-child a:first-child')
        verify(p.locator('#project_id').count()==1 and p.locator('#project_id').input_value()==project,'saved project beyond 50')
        p.locator('#result .result-list li').first.wait_for()
        text=p.locator('#result').inner_text()
        verify('https://large.example/saved' in text and 'Example title' in text,'preserve saved data')
        verify(p.locator('#result .result-list li').count()==8,'all eight HTML checks')
        verify({'en':'Use one main','ru':'Используйте один','uk':'Використовуйте один'}[code] in text,'localized H1 advice')
        verify(code=='ru' or not any(x in text for x in ('Используйте','отсутствует','Добавьте','Язык HTML')),'untranslated advice')
        navigate('main nav a')
        verify(p.locator('#active-project').input_value()==project,'back to the same project')
        detail=p.locator('.service-reports a').first.get_attribute('href')
        verify(p.request.get(base+detail).status==200,'service report')
        navigate('#recent-reports nav a')
        verify(p.locator('#recent-reports tbody tr').count()==20 and 'report_page=2' in p.url,'second report page')
        navigate('.locale-switch [lang="'+('ru' if code=='en' else 'en')+'"]')
        verify(p.locator('#active-project').input_value()==project and p.locator('#recent-reports tbody tr').count()==20 and 'report_page=2' in p.url,'language retains page')
        visit(q)
        p.fill('[name=report_url]','Проект')
        p.select_option('[name=report_status]','issues')
        p.select_option('[name=report_sort]','oldest')
        p.fill('[name=report_from]','2026-01-03')
        p.fill('[name=report_to]','2026-01-07')
        navigate('#recent-reports button')
        verify(p.locator('#recent-reports tbody tr').count()==3,'inclusive dates')
        verify(p.locator('#recent-reports tbody tr').first.inner_text().find('2026-01-03')>=0,'oldest first')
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
        verify(visit('lang='+lang+'&project_page=1')==200 and p.locator('#active-project option').count()==21,'first project page')
        navigate('.project-pages a')
        verify(p.locator('#active-project option').count()==21,'middle project page')
        navigate('.project-pages a:last-child')
        verify(p.locator('#active-project option').count()==14,'remaining projects')
        p.select_option('#active-project',os.environ['OTHER'])
        navigate('.project-switcher button')
        verify(p.locator('.summary strong').all_text_contents()==['53','0','0'] and p.locator('.service-reports').count()==0,'empty project')
        p.set_viewport_size({'width':1280,'height':860})
        verify(visit(q)==200 and p.evaluate('document.body.scrollWidth<=innerWidth'),'desktop width')
        p.keyboard.press('Tab')
        verify(p.locator('.skip-reports').evaluate('el=>el===document.activeElement'),'skip link')
        p.keyboard.press('Enter')
        verify(p.locator('#recent-reports').evaluate('el=>el===document.activeElement'),'report focus')
        navigate('#recent-reports > p a')
        verify(p.locator('article').count()==50,'SEO archive first page')
        first=p.locator('article a').first.get_attribute('href')
        navigate('a[rel=next]')
        verify(p.locator('article').count()==3 and first!=p.locator('article a').first.get_attribute('href'),'older reports')
        navigate('a[rel=prev]')
        verify(p.locator('article a').first.get_attribute('href')==first,'archive return')
        print(lang,checks,'passed',flush=True)
    p.context.clear_cookies()
    verify(p.request.get(root+'project_id='+project,max_redirects=0).status==303,'anonymous dashboard')
    p.context.add_cookies([dict(name='PHPSESSID',value=os.environ['READER'],url=base)])
    verify(visit('project_id='+project)==200,'reader dashboard')
    verify(p.locator('.archive-project,.create-project').count()==0,'no manager actions')
    verify('service_report_id='+os.environ['FOREIGN'] in p.content() and p.locator('.service-reports li').count()==1,'reader own report')
    verify(not errors,'browser errors '+str(errors))
    print('PASS',checks,flush=True)
    b.close()
