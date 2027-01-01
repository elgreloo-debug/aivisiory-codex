"""Exercise three locally calculated report details through the same saved report route as a customer."""
import json
import os
import subprocess
from urllib.parse import parse_qs,urlsplit
from playwright.sync_api import sync_playwright,expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Requires a disposable test database')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
setup=r"""
 require_once 'src/ServiceWorkbench/Store.php';
 $history=[];$orders=[];$ranks=[];
 for($i=0;$i<86;$i++){
  $history[]=['date'=>gmdate('Y-m-d',strtotime('2026-01-01 UTC')+86400*$i),'value'=>$i%2?5:100];
  if($i>=43)continue;
  $url='https://large.example/item-'.sprintf('%03d',$i);
  $ranks[]=['url'=>$url,'title'=>'Coffee '.$i,'position'=>$i+1,'snippet'=>'Results','features'=>['Organic']];
  $orders[]=['id'=>'sale'.$i,'revenue_cents'=>100+$i,'occurred_at'=>'2026-01-02T12:00:00Z','touchpoints'=>[
   ['id'=>'event'.$i,'occurred_at'=>'2026-01-01T12:00:00Z','channel'=>'Organic','url'=>$url]
  ]];
 }
 $reports=[];
 foreach(['rank_tracking'=>['observed_at'=>'2026-01-01T12:00:00Z','keyword'=>'coffee','location'=>'Kyiv','rows'=>$ranks],
          'decline_detection'=>['history'=>$history],
          'revenue_attribution'=>['start'=>'2026-01-01','end'=>'2026-01-03','currency'=>'UAH','orders'=>$orders]] as $service=>$payload){
  $saved=AIVisiory\ServiceWorkbench\Store::save($f->db,$f->tenant,$f->user,$f->projects[0],$service,$payload,bin2hex(random_bytes(16)));
  $reports[$service]=$saved['report_id'];
 }
"""
script=fixture.replace('// CLI_FIXTURE_SETUP',setup).replace('$sid,$csrf,$f->projects[0]', '$sid,$reports,$f->projects[0]')
with subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,reports,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p=browser.new_page()
            p.set_default_timeout(7500)
            errors=[]
            p.on('pageerror',lambda e:errors.append(str(e)))
            p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            for (service,ident),(lang,width) in zip(reports.items(),[('ru',1366),('uk',390),('en',320)],strict=True):
                p.set_viewport_size({'width':width,'height':860})
                url=f'{base}/aivisiory/analysis-workspace?lang={lang}&project_id={project}&service_report_id={ident}'
                res=p.goto(url)
                assert res.ok,(service,res.status)
                grid=p.locator('[data-grid="detail_"]')
                expect(grid).to_have_count(1)
                if service=='rank_tracking':
                    section=p.locator('section[data-report-detail]')
                    assert 'Независимая проверка' in section.text_content() and 'USER_IMPORTED SERP' not in section.text_content()
                grid.evaluate('g=>{for(let n=g;n;n=n.parentElement){if(n.tagName==="DETAILS")n.open=true}}')
                rows=grid.locator('tbody tr')
                expect(rows).to_have_count(20)
                for count in (40,43):
                    grid.locator('[data-grid-more]').click()
                    expect(rows).to_have_count(count)
                assert len(set(rows.all_inner_texts()))==43
                assert not grid.locator('[data-grid-more]').count()
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                grid.locator('input[type=search]').fill('2026-03-27' if service=='decline_detection' else 'item-042')
                expect(rows).to_have_count(1)
                grid.locator('input[type=search]').fill('')
                expect(rows).to_have_count(20)
                first=grid.locator('[data-grid-sort]').first
                first.click()
                expect(grid.locator('th[aria-sort] a')).to_have_attribute('data-grid-sort',first.get_attribute('data-grid-sort'))
                assert p.request.get(url+'&detail_fragment=1&detail_only=1').status==422
                assert p.request.get(url+'&detail_fragment=1&detail_sort=invalid').status==422
                assert not errors,errors
                print('PASS saved details',service,lang,width,'20+20+3')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=20)==0
