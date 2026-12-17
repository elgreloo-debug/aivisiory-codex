"""Check immediate and retrieved workbench advice in the authenticated loopback application."""
import json,os,subprocess
from playwright.sync_api import sync_playwright
from local_browser_fixture import fixture
if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test':
    raise RuntimeError('Test environment required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
with subprocess.Popen([os.environ['PHP_BIN'],'-r',fixture],stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE,text=True) as proc:
    sid,_,project=json.loads(proc.stdout.readline())
    with sync_playwright() as pw:
        b=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        p=b.new_context().new_page()
        p.set_default_timeout(4000)
        p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
        p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
        at='2026-10-01T12:00:00Z'
        url='https://large.example/a'
        period=dict(start='2026-10-01',end='2026-10-02')
        row=dict(date='2026-10-01',query='chair',device='mobile',country='ua',impressions=5,clicks=1,position=2)
        cases={
            'backlinks':('F01 F02 F05',dict(observed_at=at,target_url=url,rows=[
                dict(source_url='https://news.example/source',target_url=url,anchor='Chair',nofollow=False)])),
            'keyword_recommendations':('J15 J18',dict(**period,rows=[dict(keyword='chair',volume=1,difficulty=30)])),
            'ai_mentions':('G20 G21',dict(entity='Large',responses=[
                dict(observed_at=at,provider='offline',model='fixture',prompt='Where?',answer='Large.',citations=[url])])),
            'cannibalization':('B26 E12 P07',dict(**period,rows=[dict(row,url=url),dict(row,url=url+'b')])),
            'mobile':('I01',dict(observed_at=at,viewport_width=360,content_width=410))
        }
        cases['keyword_research']=cases['keyword_recommendations']
        def guidance():
            return {item.locator('h4').inner_text():item.locator('p').first.inner_text()
                    for item in p.locator('#service-content .supplemental-evidence').all()}
        for lang,title in [('en','Next check'),('ru','Следующая проверка'),('ua','Наступна перевірка')]:
            base_url=f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}'
            for service,(codes,data) in cases.items():
                print(lang,service,flush=True)
                assert p.goto(base_url).ok
                p.click('#service-workbench > details > summary')
                p.click('#service-data-label')
                p.select_option('#service-select',service)
                if service in ('keyword_recommendations','mobile'):
                    p.select_option('#service-input-branch','1')
                if service in ('cannibalization','keyword_research'):
                    for field in ('start','end','rows'):
                        assert p.locator('#service-field-'+field).count()==1,field
                p.fill('#service-data',json.dumps(data))
                with p.expect_response(lambda r:r.request.method=='POST' and 'local-reports' in r.url) as saved:
                    p.click('#service-run')
                assert saved.value.ok, saved.value.status
                p.wait_for_selector('#service-form[aria-busy=false]',state='attached')
                before=guidance()
                report=saved.value.json()['report_id']
                assert p.goto(base_url+f'&service_report_id={report}').ok
                after=guidance()
                for code in codes.split():
                    key=title+' · '+code
                    assert before.get(key) and before[key]==after.get(key),(lang,service,code)
        b.close()
    proc.stdin.close()
    assert proc.wait(timeout=30)==0
    print('PASS 18 submissions and 39 localized checks')
