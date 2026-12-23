"""Local-only browser and real MySQL tests of the saved traffic panel."""
import json
import os
import subprocess
from playwright.sync_api import sync_playwright
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV')!='test' or os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES':
    raise RuntimeError('Disposable DB required')
base='http://127.0.0.1:'+str(int(os.environ['PUBLIC_TEST_PORT']))
seed=r"""
 $url='https://large.example/daily';
 $f->db->prepare("INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)")
     ->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);
 $id=(int)$f->db->lastInsertId();
 $insert=$f->db->prepare("INSERT INTO impact_daily_metrics(tenant_id,project_id,url_id,source,metric_date,data_state,clicks,organic_sessions) VALUES(?,?,?,?,?,'OK',?,?)");
 foreach(['GA4','GSC'] as $src)for($i=1;$i<=14;$i++)
     $insert->execute([$f->tenant,$f->projects[0],$id,$src,sprintf('2025-01-%02d',$i),$i,3]);
 $f->db->prepare("UPDATE impact_daily_metrics SET impressions=100,position_weighted_sum=400,key_events=2,revenue=11,currency='USD' WHERE tenant_id=?")->execute([$f->tenant]);
 require_once 'src/ServiceWorkbench/Store.php';
 $input=json_decode(file_get_contents('tests/fixtures/service_inputs_v276.json'),true)['inputs']['ai_mentions'];
 foreach(['2025-01-03','2025-01-10'] as $i=>$day){
     $data=['entity'=>$input['entity'],'responses'=>[$input['responses'][0]]];
     $data['responses'][0]['observed_at']=$day.'T10:00:00Z';
     $data['responses'][0]['citations']=$i?[$url]:[];
     AIVisiory\ServiceWorkbench\Store::save($f->db,$f->tenant,$f->user,$f->projects[0],'ai_mentions',$data,bin2hex(random_bytes(16)),'ru',$id);
 }
 fwrite(STDOUT,json_encode([$sid,$f->projects[0],$id,$f->projects[1]]).PHP_EOL);
"""
script=fixture.replace(r'echo json_encode([$sid,$csrf,$f->projects[0]])."\n";',seed).replace(
    "foreach(['service_import_sessions','service_runs']", "foreach(['impact_daily_metrics','project_urls','service_import_sessions','service_runs']")
with subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as child:
    try:
        sid,project,url,other=json.loads(child.stdout.readline())
        with sync_playwright() as pw:
            b=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p=b.new_page(viewport={'width':360,'height':780})
            p.set_default_timeout(5000)
            p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            for lang in ('ru','ua','en'):
                p.goto(f'{base}/aivisiory/seo-action-workspace?project_id={project}&url_id={url}&lang={lang}')
                panel=p.locator('.saved-trend')
                panel.locator('summary').first.click()
                panel.locator('input').fill('2025-01-14')
                panel.locator('button').click()
                panel.get_by_text('28 → 77',exact=False).first.wait_for()
                assert panel.locator('.click-components').count()==1
                panel.locator('#impact-charts summary').click()
                assert panel.locator('tbody tr').count()==7
                assert panel.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
                panel.locator('select').last.select_option('organic_sessions')
                assert not panel.locator('tbody').count()
                panel.locator('button').click()
                panel.get_by_text('21 → 21',exact=False).first.wait_for()
                for option,text in [('impressions','700 → 700'),('ctr','4% → 11%'),('average_position','4 → 4'),('key_events','14 → 14'),('revenue','77 USD → 77 USD'),('page_citations','0/1')]:
                    panel.locator('select').last.select_option(option)
                    panel.locator('button').click()
                    panel.get_by_text(text,exact=False).first.wait_for()
                    assert panel.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
                assert panel.locator('#impact-charts a').count()==2
                panel.locator('select').last.select_option('clicks')
                panel.locator('#impact-days').select_option('14')
                panel.locator('button').click()
                panel.get_by_text('0 / 14',exact=False).first.wait_for()
                assert not panel.locator('tbody').count()
            assert p.request.get(f'{base}/aivisiory/api/impact?project_id={other}&url_id={url}').status==403
            b.close()
            print('PASS saved GSC and organic GA4 trends, three languages, missing days and project boundary')
    finally:
        child.stdin.close()
        if child.wait(timeout=10):raise RuntimeError('Fixture failed')
