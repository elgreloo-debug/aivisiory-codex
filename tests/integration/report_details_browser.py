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
script=script.replace('while(fgets(STDIN)!==false){','''while(($command=fgets(STDIN))!==false){
 $f->db->prepare("UPDATE project_memberships SET revoked_at=IF(?=1,UTC_TIMESTAMP(),NULL) WHERE tenant_id=? AND project_id=? AND user_id=?")
  ->execute([(int)(trim($command)==="revoke"),$f->tenant,$f->projects[0],$f->user]);''')

def membership(command):
    proc.stdin.write(command+'\n')
    proc.stdin.flush()
    json.loads(proc.stdout.readline())

with subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid,reports,project=json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            engine=os.getenv('UI_ENGINE','chromium')
            browser=getattr(pw,engine).launch(**({'executable_path':os.environ['CHROME_BIN']} if engine=='chromium' else {}))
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
                exports=[p.locator('#service-'+kind).get_attribute('href') for kind in ('pdf','csv')]
                assert all('report_id='+str(ident) in link for link in exports)
                draft=p.locator('#service-data')
                draft.evaluate('node=>node.parentElement.open=true')
                draft.fill('Coffee · Київ · Ёжик')
                search=grid.locator('input[type=search]')
                fragment=lambda u:'detail_fragment=1' in u
                p.route(fragment,lambda r:r.fulfill(status=503,body=''),times=1)
                with p.expect_response(lambda r:fragment(r.url) and r.status==503):
                    search.fill('temporary')
                expect(grid).not_to_have_attribute('aria-busy','true')
                expect(rows).to_have_count(20)
                expect(draft).to_have_value('Coffee · Київ · Ёжик')
                membership('revoke')
                try:
                    with p.expect_response(lambda r:fragment(r.url)) as denied:
                        search.fill('item')
                    assert denied.value.status==403,denied.value.status
                    for link in exports:
                        assert link.startswith('/aivisiory/api/local-reports?')
                        response=p.request.get(base+link)
                        assert response.status==403 and 'content-disposition' not in response.headers,(service,link,response.status)
                        response.dispose()
                    expect(rows).to_have_count(0)
                    assert not p.locator('#service-content [data-report-detail]').count(), 'report retained after 403'
                    expect(p.locator('#service-access')).to_be_focused()
                    expect(p.locator('#service-access')).to_have_text({
                        'ru':'Доступ к отчёту закрыт.', 'uk':'Доступ до звіту закрито.', 'en':'Access to this report has ended.'
                    }[lang])
                    expect(p.locator('#service-content a')).to_have_attribute('href','/aivisiory/dashboard?lang='+lang)
                    expect(draft).to_have_value('Coffee · Київ · Ёжик')
                    expect(p.locator('#service-report-list li')).to_have_count(0)
                    for kind in ('pdf','csv','permalink'):
                        expect(p.locator('#service-'+kind)).to_be_hidden()
                        assert p.locator('#service-'+kind).get_attribute('href') is None
                    print('PASS denied exports',engine,service,lang,width,flush=True)
                finally:
                    membership('restore')
                # Reopening after restoration works. An expired session rejects even the next query.
                assert p.goto(url).status==200
                grid.evaluate('g=>{for(let n=g;n;n=n.parentElement){if(n.tagName==="DETAILS")n.open=true}}')
                expect(rows).to_have_count(20)
                p.context.clear_cookies()
                try:
                    with p.expect_response(lambda r:fragment(r.url)) as expired:
                        search.fill('expired')
                    assert expired.value.status==401
                    expect(p.locator('#service-access')).to_be_focused()
                    expect(p.locator('#service-access')).to_have_text({
                        'ru':'Сеанс завершён. Войдите снова.', 'uk':'Сеанс завершено. Увійдіть знову.',
                        'en':'Your session has expired. Sign in again.'
                    }[lang])
                    expect(p.locator('#service-content [data-report-detail], #service-report-list li')).to_have_count(0)
                    print('PASS expired details',engine,service,lang,width,flush=True)
                finally:
                    p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
                assert not errors,errors
                print('PASS saved details',service,lang,width,'20+20+3')
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=20)==0
