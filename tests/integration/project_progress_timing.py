"""Time four read-only requests over 500 synthetic pairs of 90 checks each.
One warm-up and three measurements per scenario. Enforce correctness, no fixed time threshold.
"""
import os, json, re, statistics, subprocess, time, http.client
if not __debug__ or os.environ.get('AIVISIORY_ENV')!='test' or os.environ.get('AIVISIORY_DISPOSABLE_DB')!='YES': raise RuntimeError('Isolated test required')
from local_browser_fixture import fixture
setup=r"""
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
  for($m=0;$m<86;$m++) $tests['extra_'.$m]=($m+$i+$which)%7===0?'ISSUE':'PASS';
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
 $db->beginTransaction();for($i=1;$i<=500;$i++){
  $url=sprintf('https://large.example/product-%05d/',$i);
  $urlStmt->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
  $urlId=(int)$db->lastInsertId();
  foreach([1,2] as $which)$write($i,$which,$urlId,$url);
 }
 $db->commit();"""
cleanup=r"""
 foreach(['seo_page_checks','project_urls'] as $table)
  $f->db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$f->tenant,$f->projects[0]]);
"""
script=fixture.replace('// CLI_FIXTURE_SETUP',setup).replace(' $f->cleanup();',cleanup+' $f->cleanup();')
out=[]
with subprocess.Popen([os.environ['PHP_BIN'],'-r',script], stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as proc:
 try:
  sid, _, project=json.loads(proc.stdout.readline())
  for route,prefix,size,sort in [('seo-action-workspace','changes_',25,'new')]:
   identifiers=set()
   for key,query in [('first',''),('append',prefix+'page=2'),('search',prefix+'q=00002'),('sort',prefix+'sort='+sort+'&'+prefix+'dir=desc')]:
    times=[]
    for t in range(4):
     conn=http.client.HTTPConnection('127.0.0.1',int(os.environ['PUBLIC_TEST_PORT']),timeout=35)
     path=f'/aivisiory/{route}?lang=ru&progress=1&project_id={project}&{prefix}fragment=1&{query}'
     start=time.perf_counter()
     conn.request('GET',path,headers={'Cookie':'PHPSESSID='+sid,'Accept':'text/html'})
     r=conn.getresponse(); body=r.read(); elapsed=(time.perf_counter()-start)*1000
     conn.close()
     assert r.status==200,(route,key,r.status)
     rows=re.findall(br'<tr data-row-id="(\d+)"',body)
     assert len(rows)==len(set(rows))==(1 if key=='search' else size),(key,len(rows))
     assert b'data-total="500"' in body if key!='search' else (b'product-00002/' in body and b'data-total="1"' in body)
     if key=='first': identifiers=set(rows)
     if key=='append': assert not identifiers.intersection(rows)
     if t: times.append(elapsed)
    out.append(dict(route=route,case=key,rows=len(rows),bytes=len(body),median_ms=round(statistics.median(times),1),max_ms=round(max(times),1)))
    print('PASS timing',json.dumps(out[-1]),flush=True)
 finally:
  proc.stdin.close()
  assert proc.wait(timeout=30)==0
