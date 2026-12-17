"""Check a submitted daily series on loopback Apache with an isolated MySQL database."""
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
        locales=[('en','Consecutive daily decreases'),('ru','Снижение день за днём'),('ua','Зниження день за днем')]
        failures=[]
        for lang,label in locales:
            assert p.goto(f'{base}/aivisiory/analysis-workspace?project_id={project}&lang={lang}').ok
            p.click('#service-workbench > details > summary')
            p.click('#service-data-label')
            p.select_option('#service-select','decline_detection')
            p.locator('#service-profile-fields select').first.select_option('1')
            for values,sampled,show in [([100,90,80,70,60],False,True),([100,90,90,80,70],False,False),
                                        ([100,90,95,80,70],False,False),([100,90,80,70,60],True,False)]:
                data=dict(history=[dict(date=f'2026-01-0{i+1}',value=v) for i,v in enumerate(values)],
                    content_context=dict(page_url='https://large.example/a',metric='clicks',unit='count',
                    timezone='UTC',period='day',complete=True,source='USER_DECLARED'),_source_context=dict(sampled=sampled))
                p.fill('#service-data',json.dumps(data))
                with p.expect_response(lambda r:r.request.method=='POST' and 'local-reports' in r.url) as saved:
                    p.click('#service-run')
                assert saved.value.ok, saved.value.status
                p.wait_for_selector('#service-form[aria-busy=false]',state='attached')
                note=p.locator('#service-content .decline-series')
                assert bool(note.count())==show,(lang,values,sampled)
                if show:
                    assert label in note.inner_text() and '100 → 60' in note.inner_text()
                    assert saved.value.json()['saved']['result']['detail']['alerts']==[]
                report=saved.value.json()['report_id']
                for target,title in (locales if show else [(lang,label)]):
                    page=p.context.new_page()
                    page.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
                    url=f'{base}/aivisiory/analysis-workspace?project_id={project}&service_report_id={report}&lang={target}'
                    assert page.goto(url).ok
                    history=page.locator('#service-content .supplemental-evidence').all_inner_texts()
                    page.close()
                    pdf=p.context.request.get(f'{base}/aivisiory/api/local-reports?project_id={project}&report_id={report}&report_kind=service&format=pdf&lang={target}',max_redirects=0)
                    assert pdf.ok and pdf.body().startswith(b'%PDF-')
                    raw=subprocess.check_output(['pdftotext','-raw','-','-'],input=pdf.body()).decode()
                    for surface,text in [('history',' '.join(history)),('pdf',raw)]:
                        text=' '.join(text.split())
                        if (title in text)!=show or (show and '100 → 60' not in text):
                            failures.append((lang,target,surface,values,sampled))
            print(lang,'checked')
        assert not failures, failures
        b.close()
    proc.stdin.close()
    assert proc.wait(timeout=30)==0
