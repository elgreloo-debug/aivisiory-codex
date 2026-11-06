<?php
declare(strict_types=1);
require_once __DIR__.'/support/LargeDatasetFixture.php';
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$checks=0;
function contentStoreCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
function contentStoreDenied(callable $fn,string $expected):void{try{$fn();throw new LogicException('unexpected success');}catch(RuntimeException|DomainException $e){contentStoreCheck($e->getMessage()===$expected,'expected '.$expected);}}
$cases=json_decode(file_get_contents(__DIR__.'/fixtures/content_local_20261106.json'),true,512,JSON_THROW_ON_ERROR)['cases'];
foreach(['en','ru','uk','ua'] as $lang){
 $f=new LargeDatasetFixture();$foreign=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$url='https://large.example/a';
 try{
  $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();
  foreach($cases as $case){
   $data=['html'=>$case['html']];$key=bin2hex(random_bytes(16));$saved=Store::save($db,$f->tenant,$f->user,$p,'content',$data,$key,$lang,$urlId);$id=$saved['report_id'];$r=Store::get($db,$f->tenant,$f->user,$p,$id)['result'];
   contentStoreCheck($r['service']==='content'&&$r['detail']['metadata_input_sha256']===hash('sha256',$case['html']),'stored source binding');
   foreach($case['factors'] as $factor=>$expected){$actual=$r['detail']['metadata_factor_observations'][$factor];contentStoreCheck($actual['status']===$expected['status'],'stored factor status');foreach($expected as $field=>$value)if($field!=='status')contentStoreCheck($actual['evidence'][$field]===$value,'stored independent observation');}
   $diagnostics=array_column($r['checks'],null,'code');foreach($case['diagnostics'] as $code=>$status)contentStoreCheck($diagnostics[$code]['status']===$status,'stored diagnostic');
   $replay=Store::save($db,$f->tenant,$f->user,$p,'content',$data,$key,$lang,$urlId);contentStoreCheck($replay['replayed']&&$replay['report_id']===$id,'replay same report');
   contentStoreDenied(fn()=>Store::save($db,$f->tenant,$f->user,$p,'content',['html'=>$case['html'].' '],$key,$lang,$urlId),'IDEMPOTENCY_CONFLICT');
   $again=Store::save($db,$f->tenant,$f->user,$p,'content',$data,bin2hex(random_bytes(16)),$lang,$urlId);
   contentStoreCheck($again['report_id']!==$id&&Store::get($db,$f->tenant,$f->user,$p,$id)['result']===$r,'new analysis preserves original');
   contentStoreCheck(Store::get($db,$f->tenant,$f->user,$p,$again['report_id'])['result']['metrics']===$r['metrics'],'repeat metrics');
   if($case['name']==='healthy'){
    contentStoreDenied(fn()=>Store::get($db,$f->tenant,$f->other,$p,$id),'LOCAL_REPORT_NOT_FOUND');
    contentStoreDenied(fn()=>Store::get($db,$f->tenant,$f->user,$f->projects[1],$id),'LOCAL_REPORT_NOT_FOUND');
    contentStoreDenied(fn()=>Store::get($db,$foreign->tenant,$foreign->user,$foreign->projects[0],$id),'LOCAL_REPORT_NOT_FOUND');
    contentStoreDenied(fn()=>Store::save($db,$foreign->tenant,$foreign->user,$foreign->projects[0],'content',$data,bin2hex(random_bytes(16)),$lang,$urlId),'FORBIDDEN');
    $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);
    contentStoreDenied(fn()=>Store::get($db,$f->tenant,$f->user,$p,$id),'FORBIDDEN');
    contentStoreDenied(fn()=>Store::save($db,$f->tenant,$f->user,$p,'content',$data,bin2hex(random_bytes(16)),$lang,$urlId),'FORBIDDEN');
    $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);
   }
  }
 }finally{
  foreach($f->projects as $project)foreach(['service_alerts','service_runs','project_urls'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);
  $f->cleanup();$foreign->cleanup();
 }
}
echo "PASS $checks content MySQL/oracle/tenant/ACL/replay checks; own fixtures removed\n";
