"""Latest comparable HTML pairs, rendered from a real MySQL database on loopback."""
import json
import os
from pathlib import Path
import subprocess
from urllib.parse import parse_qs, urlsplit
from playwright.sync_api import sync_playwright, expect
from local_browser_fixture import fixture

if not __debug__ or os.getenv('AIVISIORY_ENV') != 'test' or os.getenv('AIVISIORY_DISPOSABLE_DB') != 'YES':
    raise RuntimeError('A disposable MySQL database is required')
base = 'http://127.0.0.1:' + str(int(os.environ['PUBLIC_TEST_PORT']))
setup = r"""
 $p=$f->projects[0];
 $db=$f->db;
 $urlStmt=$db->prepare("INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES (?,?,?,?)");
 $save=$db->prepare("INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,checked_at,http_status,issues,passed,report_json) VALUES(?,?,?,?,?,200,?,?,?)");
 $write=static function(int $i,int $which,int $urlId,string $url)use($save,$f,$p):void{
  $tests=match($which){
   0=>['title'=>'PASS','h1'=>'PASS'],
   1=>['title'=>'ISSUE','meta'=>'ISSUE','h1'=>'PASS','links'=>'ISSUE'],
   default=>['title'=>'PASS','meta'=>'ISSUE','h1'=>'ISSUE','alt'=>'ISSUE']
  };
  if($i===9&&$which===2)$tests['title']='ISSUE';
  $rows=[];foreach($tests as $k=>$v)$rows[]=['id'=>$k,'status'=>$v,'evidence'=>'test'];
  if($i===6&&$which===2)$rows[1]['id']='title';
  $issues=count(array_filter($tests,static fn($v)=>$v==='ISSUE'));
  $passed=count($tests)-$issues;
  $r=['source'=>'LIVE_HTML','url'=>($i===7&&$which===1?'https://large.example/other':$url),
     'checks'=>$rows,'issues'=>$issues,'passed'=>$passed,'http_status'=>200,'checks_total'=>count($rows)];
  if($which===2){
   if($i===10)$r['checks_total']=999;
   if($i===11)$r['issues']=(string)$issues;
   if($i===12)$r['checks'][0]['evidence']=[];
  }
  $save->execute([$f->tenant,$p,$urlId,$f->user,sprintf('2026-11-%02d 08:00:00',$which+1),$issues,$passed,json_encode($r)]);
 };
 for($i=1;$i<=57;$i++){
  $url=sprintf('https://large.example/product-%03d/',$i);
  $urlStmt->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
  $urlId=(int)$db->lastInsertId();
  foreach(($i===8?[2]:[0,1,2]) as $which)$write($i,$which,$urlId,$url);
 }
"""
cleanup = r"""
 foreach(['seo_page_checks','project_urls'] as $table)
  $f->db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$f->tenant,$f->projects[0]]);
"""
mutation = r"""
  $write(57,2,$urlId,$url);
"""
script = fixture.replace('// CLI_FIXTURE_SETUP', setup).replace(' $f->cleanup();', cleanup+' $f->cleanup();')
script = script.replace('  $counts=[];',mutation+'  $counts=[];')
with subprocess.Popen([os.environ['PHP_BIN'],'-r',script],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
    try:
        sid, _, project = json.loads(proc.stdout.readline())
        with sync_playwright() as pw:
            browser=pw.chromium.launch(executable_path=os.environ['CHROME_BIN'])
            p=browser.new_page()
            errors=[]
            p.on('pageerror',lambda error:errors.append(str(error)))
            p.route('**/*',lambda r:r.continue_() if r.request.url.startswith(base+'/') else r.abort())
            p.set_default_timeout(8000)
            path=base+'/aivisiory/seo-action-workspace?progress=1&project_id='+str(project)
            assert p.request.get(path+'&changes_fragment=1').status in (401,403)
            p.context.add_cookies([dict(name='PHPSESSID',value=sid,url=base)])
            root=p.locator('[data-grid="changes_"]')
            rows=root.locator('tbody tr')
            for lang,width in [('ru',1366),('uk',390),('en',320)]:
                p.set_viewport_size({'width':width,'height':840})
                result=p.goto(path+'&lang='+lang)
                assert result.status==200,(result.status,p.locator('body').inner_text()[:120])
                assert rows.count()==25
                expect(p.locator('main details.av-help-note')).to_have_count(1)
                if width==1366:
                    assert root.locator('.table-scroll').evaluate('n=>n.scrollWidth <= n.clientWidth')
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth')
                if lang=='ru':
                    assert 'product-009' in rows.first.inner_text()
                    assert root.locator('.changes-summary strong').all_text_contents()==['57','51','50','51','51']
                    # Add a newer check after page one. Later pages must use the original upper bound.
                    proc.stdin.write('insert\n');proc.stdin.flush();proc.stdout.readline()
                if os.environ.get('AIV_CHANGES_SHOTS'):
                    out=Path(os.environ['AIV_CHANGES_SHOTS'])
                    p.evaluate('window.scrollTo(0,0)')
                    p.screenshot(path=str(out/(lang+'-changes.png')))
                for n in [50,57]:
                    root.locator('[data-grid-more]').click()
                    expect(rows).to_have_count(n)
                assert len(set(rows.evaluate_all('els=>els.map(n=>n.dataset.rowId)')))==57
                assert not root.locator('[data-grid-more]').count()
                def cells(i):
                    return rows.filter(has_text=f'product-{i:03}').locator('td').all_text_contents()
                assert cells(1)[1:8]==['3','2026-11-03 08:00:00','2026-11-02 08:00:00','1','1','1','1']
                assert cells(6)[1]=='—' and cells(6)[4:8]==['—']*4
                for invalid in [10,11,12]:
                    assert cells(invalid)[1]=='—' and cells(invalid)[4:8]==['—']*4
                assert cells(7)[1]=='3' and cells(7)[4:8]==['—']*4
                assert cells(8)[3:8]==['—']*5
                assert cells(57)[4]==('1' if lang=='ru' else '0')
                for key in ['fixed','new','checked','before','url','remaining','removed','issues']:
                    locator=root.locator('[data-grid-sort="'+key+'"]')
                    locator.click()
                    expect(root.locator('th[aria-sort=ascending] a')).to_have_attribute('data-grid-sort',key)
                    locator.click()
                    expect(root.locator('th[aria-sort=descending] a')).to_have_attribute('data-grid-sort',key)
                root.locator('input[type=search]').fill('product-055')
                expect(rows).to_have_count(1)
                assert 'product-055' in rows.first.inner_text()
                assert root.locator('.changes-summary strong').all_text_contents()==['1','1','1','1','1']
                query=parse_qs(urlsplit(rows.first.locator('a').first.get_attribute('href')).query)
                assert query['project_id']==[str(project)] and query['lang']==[lang] and 'url_id' in query and 'check_id' in query
                directory=base+'/aivisiory/analysis-workspace?factor_index=1&lang='+lang+'&project_id='+str(project)+'&url_id='+query['url_id'][0]
                assert p.request.get(directory+'&check_id='+query['check_id'][0]).status==422
                catalog=p.request.get(directory).json()
                assert catalog['unavailable'] and not catalog['check_id'] and catalog['counts'] is None
                for field in ['id','source','name']:
                    edges=[]
                    for direction in ['asc','desc']:
                        items=p.request.get(directory+'&factor_sort='+field+'&factor_dir='+direction).json()['items']
                        assert len({f['factor_id'] for f in items})==25
                        edges.append(items[0]['factor_id'])
                    assert edges[0]!=edges[1],(field,edges)
                assert edges[0] and edges[1]
                root.locator('input[type=search]').fill('%_')
                expect(root.locator('[data-grid-result]')).to_have_attribute('data-total','0')
                assert not errors, errors
                print('PASS page comparison',lang,width,'57 URLs, 8 sortable columns, search, partial and missing checks')
            for bad in ['changes_sort=bad','changes_dir=bad','changes_as_of[]=1','changes_page=500']:
                assert p.request.get(path+'&changes_fragment=1&'+bad).status==422
            assert p.request.get(path+'&changes_fragment=1&project_id=999999').status==403
            browser.close()
    finally:
        proc.stdin.close()
        assert proc.wait(timeout=15)==0
