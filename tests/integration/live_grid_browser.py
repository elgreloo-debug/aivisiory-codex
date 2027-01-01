"""Exercise MySQL paging in real dashboard fragments over HTTP, with no external requests."""
import os
import json
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.environ.get('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('Test environment required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
def recent_windows(p,lang):
    """Keep appended reports across reloads and retry a failed sort from the start."""
    original=p.url
    rows=p.locator('#recent-reports tbody tr')
    more=p.locator('#recent-reports [data-report-more]')
    current=p.locator('#recent-reports [aria-current=page]')
    def ids():
        return rows.evaluate_all('rs=>rs.map(r=>r.dataset.checkId)')
    loaded=ids()
    for count,blocks in [(40,2),(57,3)]:
        with p.expect_response(lambda r:'report_fragment=1' in r.url) as response:
            more.press('Enter')
        assert response.value.status==200 and response.value.text().count('data-check-id=')==count-len(loaded)
        expect(rows).to_have_count(count)
        expect(rows.nth(len(loaded))).to_be_focused()
        assert ids()[:len(loaded)]==loaded and len(set(ids()))==count
        loaded=ids()
        assert f'report_blocks={blocks}' in p.url
        expect(current).to_have_text(f'1–{blocks} / 3')
        p.reload()
        assert ids()==loaded
        expect(current).to_have_text(f'1–{blocks} / 3')
    assert not more.count()
    for selector in ('#recent-reports tbody tr:first-child a:last-child','main nav a[href*="/dashboard?"]'):
        with p.expect_navigation(wait_until='domcontentloaded'):
            p.click(selector)
    assert ids()==loaded
    p.goto(original)
    p.route('**/dashboard?*report_fragment=1*',lambda route:route.fulfill(status=503,body=''),times=1)
    p.select_option('#recent-reports [name=report_sort]','oldest')
    feedback=p.locator('#recent-reports .av-report-feedback')
    expect(feedback).to_contain_text({'en':'Could not refresh','ru':'Не удалось','uk':'Не вдалося'}[lang])
    with p.expect_response(lambda r:'report_fragment=1' in r.url) as retry:
        more.press('Enter')
    assert 'report_page=' not in retry.value.url
    expect(rows.first).to_be_focused()
    assert ids()==loaded[::-1][:20] and 'report_blocks=' not in p.url
    print('PASS',lang,'57 reports, restore, return, failed sort retry',flush=True)

def preview_races(p,root,rows,request):
    """Return delayed GET and POST responses in reverse order without starting a job."""
    first,second=rows.nth(0),rows.nth(1)
    address=second.locator('td.url').text_content()
    result=p.locator('#result')
    p.evaluate(r"""
      () => {
        const original=window.fetch;
        const state=window.previewRace={original,delay:true};
        const ok=data=>new Response(JSON.stringify(data),{status:200});
        window.fetch=(path,options={})=>{
          const url=new URL(path,location.href);
          if(url.pathname.endsWith('/page-check-enqueue')){
            state.write=options.signal;
            return new Promise(resolve=>{state.finishWrite=()=>resolve(ok({job_id:911}));});
          }
          if(url.pathname.endsWith('/page-check-job')){
            state.poll=true;
            return Promise.resolve(ok({job:{id:911,status:'failed'}}));
          }
          if(url.pathname.endsWith('/page-check-history')){
            const id=url.searchParams.get('url_id');
            if(state.delay){
              state.delay=false;
              state.read=options.signal;
              // Ignore abort deliberately. The response may already have been decoded.
              return new Promise(resolve=>{state.finishRead=()=>resolve(ok({history:[]}));});
            }
            if(url.searchParams.has('check_id')){
              const url=document.getElementById('url-'+id).textContent;
              return Promise.resolve(ok({id:48,checked_at:'2026-02-01 11:00:00',
                report:{url,checks:[],passed:1,issues:0}}));
            }
            return Promise.resolve(ok({history:[{id:48,checked_at:'2026-02-01 11:00:00',http_status:200,passed:1,issues:0}]}));
          }
          if(url.pathname.endsWith('/page-check-diff')){
            return Promise.resolve(ok({status:'OK',comparison:{},
              older:{checked_at:'2026-02-01 09:00:00'},newer:{checked_at:'2026-02-01T14:00:00+03:00'}}));
          }
          return original(path,options);
        };
      }
    """)
    try:
        history=first.locator('button.history')
        history.click()
        second.locator('button.diff').click()
        expect(result).to_contain_text('2026-02-01 09:00:00 UTC')
        expect(result).to_contain_text('2026-02-01 11:00:00 UTC')
        assert p.evaluate('()=>{previewRace.finishRead();return previewRace.read.aborted;}')
        expect(history).to_be_enabled()
        expect(result.locator('.result-url')).to_have_text(address)
        expect(result).to_contain_text('2026-02-01 09:00:00 UTC')
        check=first.locator('button.url-check')
        check.click()
        second.locator('button.history').click()
        expect(result.locator('.history-open')).to_contain_text('2026-02-01 11:00:00 UTC')
        assert p.evaluate('()=>{previewRace.finishWrite();return !previewRace.write?.aborted;}')
        expect(check).to_be_enabled()
        result.locator('.history-open').first.click()
        expect(result.locator('#manage-actions')).to_be_visible()
        expect(result.locator('.result-url')).to_have_text(address)
        expect(result).to_contain_text('2026-02-01 11:00:00 UTC')
        search=root.locator('input[type=search]')
        request(lambda:search.fill('no-selected-page.invalid'))
        expect(rows).to_have_count(0)
        expect(result.locator('.result-url,#manage-actions')).to_have_count(0)
        request(lambda:search.fill(''))
        expect(rows).to_have_count(20)
        assert not p.evaluate('Boolean(previewRace.poll)')
    finally:
        p.evaluate('()=>{window.fetch=previewRace.original;delete window.previewRace;}')

setup = r"""
 $p=$f->projects[0];
 $db=$f->db;
 $insert=$db->prepare("INSERT INTO project_urls (tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)");
 $check=$db->prepare("INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,checked_at,http_status,issues,passed,report_json) VALUES(?,?,?,?,?,200,?,?,?)");
 for($i=1;$i<=57;$i++){
   $url='https://large.example/'.sprintf('%02d',$i).($i===1?'/Київ_%25':'/');
   $insert->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
   $id=$db->lastInsertId();$issues=$i%10;
   $data=['source'=>'LIVE_HTML','url'=>$url,'checks'=>array_fill(0,10,[]),'passed'=>10-$issues,'issues'=>$issues];
   $check->execute([$f->tenant,$p,$id,$f->user,sprintf('2026-02-01 14:%02d:00',$i),$issues,10-$issues,json_encode($data)]);
 }
 for($i=1;$i<=24;$i++){
   $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$f->tenant,"site$i.example"]);
   $extra=(int)$db->lastInsertId();$f->projects[]=$extra;
   if($i<24)$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$f->tenant,$extra,$f->user]);
 }
"""
cleanup = r"""
 foreach(['seo_page_checks','project_urls'] as $table)
  $f->db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$f->tenant,$f->projects[0]]);
"""
script = fixture.replace('// CLI_FIXTURE_SETUP', setup).replace(' $f->cleanup();', cleanup+' $f->cleanup();')
with subprocess.Popen([os.environ['PHP_BIN'], '-r', script], stdin=subprocess.PIPE,
                      stdout=subprocess.PIPE, text=True) as proc:
    sid, _, project = json.loads(proc.stdout.readline())
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
        p=browser.new_page()
        p.set_default_timeout(6000)
        p.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base+'/') else r.abort())
        p.context.add_cookies([dict(name='PHPSESSID', value=sid, url=base)])
        errors=[]
        p.on('pageerror',lambda e:errors.append(str(e)))
        for lang,width in [('ru',1366),('uk',390),('en',320)]:
            p.set_viewport_size({'width':width,'height':810})
            for route,prefix,size,total,sorters in [
                ('seo-preview','urls_',20,57,['url','date','score']),
                ('seo-reports','archive_',50,57,['url','date','issues','passed','score']),
                ('dashboard','project_',20,25,['site','added','checks','urls','score'])]:
                path=f'{base}/aivisiory/{route}?lang={lang}&project_id={project}'
                if route=='dashboard':
                    assert p.goto(path).status==200
                    recent_windows(p,lang)
                    assert p.goto(path).status==200
                    assert p.locator('[data-grid="project_"] tbody tr').count()==5
                    queue=p.locator('#av-page-results .av-url[data-page-id]')
                    expect(queue).to_have_count(4)
                    for count in (8,12,16,20,24):
                        with p.expect_response(lambda r:'queue_fragment=1' in r.url) as more_queue:
                            p.locator('#av-page-results .av-page-more').click()
                        assert more_queue.value.json()['html'].count('data-page-id=')==4
                        expect(queue).to_have_count(count)
                    assert len(set(queue.evaluate_all('rows=>rows.map(r=>r.dataset.pageId)')))==24
                    p.locator('#av-page-query').fill('Київ_%25')
                    expect(queue).to_have_count(1)
                    expect(queue.first).to_contain_text('Київ_%25')
                    with p.expect_response(lambda r:'queue_fragment=1' in r.url) as order:
                        p.locator('[data-queue-nav=sort][data-key=date]').click()
                    assert order.value.json()['query']['queue_sort']=='date'
                    expect(p.locator('#av-page-results')).to_have_attribute('aria-busy','false')
                    # The independent history filter must not clear the selected page filter.
                    listing=p.locator('#recent-reports tbody tr')
                    p.locator('#recent-reports [name=report_url]').fill('Київ_%25')
                    expect(listing).to_have_count(1)
                    expect(p.locator('.av-history-select option')).to_have_count(2)
                    expect(queue).to_have_count(1)
                    assert 'queue_search=' in p.url and 'report_url=' in p.url
                    p.locator('#recent-reports [name=report_url]').fill('')
                    expect(listing).to_have_count(20)
                    for key in ('least_done','least_progress','fewest_passed'):
                        column={'least_done':6,'least_progress':5,'fewest_passed':3}[key]
                        header=p.locator('#recent-reports th').nth(column)
                        header.locator('a').click()
                        expect(header).to_have_attribute('aria-sort','descending')
                        header.locator('a').click()
                        expect(header).to_have_attribute('aria-sort','ascending')
                        assert p.locator('#recent-reports [name=report_sort]').input_value()==key
                    print('PASS',lang,'6 page batches, 2 independent filters and all progress sorts',flush=True)
                    path=path.split('&project_id=')[0]
                assert p.goto(path).status==200,(path,p.locator('body').inner_text()[:100])
                root=p.locator(f'[data-grid="{prefix}"]')
                rows=root.locator('tbody tr')
                expect(root).to_have_attribute('data-ready','1')
                expect(rows).to_have_count(size)
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(route,width)
                if os.getenv('AIV_GRID_SCREENSHOTS'):
                    root.locator('input[type=search]').evaluate("el=>el.scrollIntoView({block:'center'})")
                    p.screenshot(path=os.path.join(os.environ['AIV_GRID_SCREENSHOTS'],f'{lang}-{route}.png'))
                def request(trigger):
                    with p.expect_response(lambda r:prefix+'fragment=1' in r.url) as response:
                        trigger()
                    res=response.value
                    assert res.status==200 and '<!doctype' not in res.text().lower(),(res.status,res.url)
                    assert res.text().count('data-row-id=')<=size
                    expect(root).not_to_have_attribute('aria-busy','true')
                    return parse_qs(urlsplit(res.url).query)
                if prefix=='urls_':
                    root.locator('input.batch-url').first.check()
                more=root.locator('button[data-grid-more]')
                for page in range(2,(total-1)//size+2):
                    query=request(more.click)
                    assert query[prefix+'page']==[str(page)]
                    expect(rows).to_have_count(min(total,size*page))
                expect(more).to_have_count(0)
                assert len(set(rows.evaluate_all('list=>list.map(r=>r.dataset.rowId)')))==total
                if prefix=='urls_':
                    expect(root.locator('input.batch-url').first).to_be_checked()
                    root.locator('input.batch-url').last.check()
                    assert p.locator('#select-visible').evaluate('el=>el.indeterminate')
                    action=rows.last.locator('button.history')
                    action.scroll_into_view_if_needed()
                    expect(action).to_be_in_viewport()
                    assert not errors,errors
                    writes=[]
                    p.on('request',lambda r:writes.append(r.url) if r.method=='POST' else None)
                    with p.expect_response(lambda r:'page-check-history' in r.url) as resp:
                        action.click()
                    assert resp.value.status==200 and not writes
                    expect(p.locator('#result .history-open').first).to_contain_text('UTC')
                    preview_races(p,root,rows,request)
                    assert not writes
                for key in sorters:
                    sort=root.locator(f'[data-grid-sort="{key}"]')
                    for direction in ('asc','desc'):
                        q=request(sort.click)
                        assert q[prefix+'dir']==[direction] and q[prefix+'sort']==[key],(prefix,key,q)
                        expect(rows).to_have_count(size)
                        if key in ('issues','passed','checks','urls'):
                            col=sort.evaluate('a=>a.parentElement.cellIndex')
                            nums=[int(v) for v in rows.evaluate_all('(r,c)=>r.map(t=>t.cells[c].innerText.match(/\\d+/)?.[0]||0)',col)]
                            assert nums==sorted(nums,reverse=direction=='desc')
                search=root.locator('input[type=search]')
                needle='second.example' if prefix=='project_' else 'київ_%25'
                request(lambda:search.fill(needle))
                expect(rows).to_have_count(1)
                expect(rows).to_contain_text(['second.example' if prefix=='project_' else 'Київ_%25'])
                request(lambda:search.fill('site24.example' if prefix=='project_' else 'not-present.invalid'))
                expect(rows).to_have_count(0)
                request(lambda:search.fill(''))
                expect(rows).to_have_count(size)
                assert p.request.get(path+'&'+prefix+'fragment=1&'+prefix+'sort=unknown').status in (400,422)
                assert p.request.get(path+'&'+prefix+'fragment=1&'+prefix+'blocks=5').status in (400,422)
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                assert not errors,errors
                print('PASS',lang,route,'MySQL search, sort, append, limits',flush=True)
        browser.close()
    proc.stdin.close()
    assert proc.wait(timeout=30)==0
