"""365 days in a real MySQL report. Check all pages, suppression and the complete export."""
from datetime import date, timedelta
import json
import os
from pathlib import Path
import subprocess
import sys
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from decline_advice_windows import read_windows

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable test database required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
setup=fixture.replace('// CLI_FIXTURE_SETUP',r"""
 require_once 'src/ServiceWorkbench/Store.php';
 $h=[];$day=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));$v=100.0;
 for($i=0;$i<365;$i++){$h[]=['date'=>$day->modify("+$i days")->format('Y-m-d'),'value'=>$v];$v*=0.5;}
 foreach([[],['_source_context'=>['sampled'=>true]]] as $ext)
  $ids[]=AIVisiory\ServiceWorkbench\Store::save($f->db,$f->tenant,$f->user,$f->projects[0],
      'decline_detection',['history'=>$h]+$ext,bin2hex(random_bytes(16)),'en')['report_id'];
""").replace('$sid,$csrf,$f->projects[0]', '$sid,$ids,$f->projects[0],$f->projects[1]')
dates=[(date(2024,1,1)+timedelta(days=i)).isoformat() for i in range(1,365)]
with subprocess.Popen([os.environ['PHP_BIN'],'-r',setup],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,(report_id,muted),project,other=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            page=browser.new_page(viewport={'width':390,'height':920})
            page.set_default_timeout(16000)
            page.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            page.context.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            errors=[]
            page.on('pageerror',lambda err:errors.append(str(err)))
            path=f'{base}/aivisiory/analysis-workspace?project_id={project}&lang=ru&service_report_id='
            url=path+str(report_id)
            api=f'{base}/aivisiory/api/local-reports?report_kind=service&project_id={project}&report_id={report_id}&lang=ru'
            initial=page.goto(url)
            assert initial.ok and initial.body().count(b'data-decline-date=')==20
            cards=read_windows(page,dates)
            mismatch=cards.evaluate_all("""els=>els.filter(el=>{
                const date=el.dataset.declineDate;
                const a=JSON.parse(el.querySelector('pre').textContent).observations;
                const msg=el.querySelector('strong').textContent;
                return !(a.date===date && msg.includes(a.previous_date) && msg.includes(date) && msg.includes('Снижение показателя'));
            }).map(el=>el.querySelector('strong').textContent)""")
            assert not mismatch,(len(mismatch),mismatch[:2])
            for entry in [cards.first,cards.last]:
                entry.locator('summary').first.press('Enter')
                assert entry.evaluate('d=>d.open')
                expect(entry.locator('a').last).to_have_attribute('href',f'/aivisiory/seo-action-workspace?project_id={project}&lang=ru&plan=1&from_report={report_id}#service-step')
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
            source=page.request.get(api)
            assert source.ok
            data=source.json()['result']
            assert len(data['recommendations'])==len(data['checks'])==364
            assert len({r['recommendation_id'] for r in data['recommendations']})==364
            assert [v['date'] for v in data['detail']['alerts']]==dates
            pdf=page.request.get(api+'&format=pdf',timeout=90000)
            assert pdf.ok and pdf.headers['content-type'].startswith('application/pdf')
            text=subprocess.run(['pdftotext','-','-'],input=pdf.body(),stdout=subprocess.PIPE,check=True,timeout=60).stdout.decode()
            assert all(day in text for day in dates)
            assert 'Observed metric decline' not in text and 'Снижение показателя' in text
            assert page.request.get(api).json()['result']==data
            print('PASS PDF text, all 364 dates, translated titles, original JSON unchanged')
            fragment=url+'&detail_fragment=1&detail_page=19'
            denied=page.request.get(fragment.replace('project_id='+str(project),'project_id='+str(other)))
            assert denied.status in (403,404) and b'data-decline-date' not in denied.body()
            assert page.goto(path+str(muted)).ok
            grid=page.locator('#service-content [data-grid="detail_"]')
            expect(grid.locator('tbody tr')).to_have_count(20)
            expect(grid.locator('details[data-decline-date]')).to_have_count(0)
            expect(page.locator('#service-content a.service-opportunity-link')).to_have_count(0)
            assert not errors
            print('PASS 364 declines, 19 windows, exact evidence, EN to RU, keyboard, complete JSON, suppression, project isolation')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=30)==0
