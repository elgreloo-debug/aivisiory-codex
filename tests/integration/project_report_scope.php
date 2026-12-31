<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\Store;
require 'src/ServiceWorkbench/Store.php';
require 'tests/support/LargeDatasetFixture.php';
// Run only in the disposable MySQL profile. The fixture checks the database name.
function expectScopeError(callable $operation,string $reason):void{
 try{$operation();}
 catch(RuntimeException|DomainException $e){
  if($e->getMessage()!==$reason)throw $e;
  return;
 }
 throw new RuntimeException("Missing rejection $reason");
}
function verifyScope(bool $condition,string $message):void{
 if(!$condition)throw new RuntimeException($message);
}
$fixture=new LargeDatasetFixture();
$db=$fixture->db;$t=$fixture->tenant;$u=$fixture->user;
try{
 $db->beginTransaction();
 $reports=[];$ids=[];$keys=[];
 foreach(['large.example','second.example'] as $i=>$host){
  $p=$fixture->projects[$i];
  $url="https://$host/shop/";
  $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);
  $uid=$ids[$i]=(int)$db->lastInsertId();
  foreach(['ru','ua','en'] as $lang){
   foreach([true,false] as $initial){
    $blocked=$initial===($i===0);
    $html='<!doctype html><html><head><title>Store</title></head><body><h1>Store</h1></body></html>';
    $data=['html'=>$html,'http_evidence'=>['status'=>200,'observed_at'=>'2026-11-20T12:00:00Z','headers'=>['x-robots-tag'=>$blocked?'OAI-SearchBot: noindex':'googlebot: noindex']],
      'page_capture'=>['url'=>$url,'robots'=>['url'=>"https://$host/robots.txt",'body'=>"User-agent: *\nAllow: /",'status'=>200],
       'content_review'=>['observed'=>['url'=>$url,'origin'=>'manual_capture','observed_at'=>'2026-11-20T12:00:00Z',
       'records'=>['visits'=>['layout'=>['width'=>390,'height'=>844,'right'=>$blocked?412:360]]]]]]];
    // Both projects deliberately submit the same keys for matching paths.
    $key=$keys[$lang][(int)$initial]??=bin2hex(random_bytes(16));
    $run=fn()=>Store::saveWithinTransaction($db,$t,$u,$p,'page_seo',$data,$key,$lang,[],$uid);
    $saved=$run();$repeat=$run();
    $id=$saved['report_id'];
    verifyScope(!$saved['replayed']&&$repeat['replayed']&&$repeat['report_id']===$id&&!in_array($id,$reports,true),'replay or new run');
    $result=Store::get($db,$t,$u,$p,$id)['result'];
    verifyScope($result['url']===$url&&$result['billing_status']==='NOT_BILLABLE','url or billing');
    verifyScope($result['version']===AIVisiory\Seo\PageCapture::VERSION,'capture version');
    $changed=$data;
    $changed['html']=str_replace('Store','Changed',$html);
    expectScopeError(fn()=>Store::saveWithinTransaction($db,$t,$u,$p,'page_seo',$changed,$key,$lang,[],$uid),'IDEMPOTENCY_CONFLICT');
    $checks=array_column($result['checks'],null,'code');
    foreach(['G02'=>$blocked,'P11'=>!$blocked,'P18'=>$blocked,'I09'=>null,'I18'=>null] as $code=>$issue){
     verifyScope($checks[$code]['status']===($issue===null?'NOT_MEASURED':($issue?'NEEDS_REVIEW':'OBSERVED')),$code);
    }
    $reports[]=$id;
   }
   echo "PASS $host $lang independent scoped results, new run, replay, missing data\n";
  }
 }
 foreach($fixture->projects as $i=>$p){
  $foreign=$ids[1-$i];
  expectScopeError(fn()=>Store::get($db,$t,$u,$p,$reports[(1-$i)*6]),'LOCAL_REPORT_NOT_FOUND');
  expectScopeError(fn()=>Store::get($db,$t,$fixture->other,$p,$reports[$i*6]),'LOCAL_REPORT_NOT_FOUND');
  expectScopeError(fn()=>Store::saveWithinTransaction($db,$t,$u,$p,'page_seo',['html'=>$html],bin2hex(random_bytes(16)),'en',[],$foreign),'FORBIDDEN');
 }
 echo "PASS cross-project and cross-user report isolation, foreign URL rejection and idempotency conflicts\n";
 verifyScope(count($reports)===12,'count');
}finally{$fixture->cleanup();}
