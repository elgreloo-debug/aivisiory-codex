<?php
declare(strict_types=1);
require_once __DIR__.'/support/LargeDatasetFixture.php';
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Store,MetadataCanonical};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$checks=0;
function metadataStoreCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
function metadataStoreDenied(callable $fn,string $expected):void{try{$fn();throw new LogicException('unexpected success '.$expected);}catch(RuntimeException|DomainException $e){metadataStoreCheck($e->getMessage()===$expected,'expected '.$expected);}}
$cases=json_decode(file_get_contents(__DIR__.'/fixtures/metadata_canonical_20261106.json'),true,512,JSON_THROW_ON_ERROR);
foreach(['en','ru','uk','ua'] as $lang){
 $f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$url='https://large.example/a';
 try{
  $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();
  foreach($cases as $case){
   $html='<html><head><title>Україна</title><meta name="description" content="Опис">';foreach($case['targets'] as $value)$html.='<link rel="canonical" href="'.htmlspecialchars($value,ENT_QUOTES,'UTF-8').'">';$html.='</head><body>Atlas</body></html>';
   $data=['html'=>$html];$key=bin2hex(random_bytes(16));$saved=Store::save($db,$f->tenant,$f->user,$p,'metadata',$data,$key,$lang,$urlId);$id=$saved['report_id'];$row=Store::get($db,$f->tenant,$f->user,$p,$id);$snapshot=$row['result'];
   metadataStoreCheck($snapshot['version']===MetadataCanonical::VERSION&&$snapshot['detail']['diagnostics']['version']===MetadataCanonical::VERSION,'new method persisted');
   $byCode=array_column($snapshot['checks'],null,'code');metadataStoreCheck($byCode['CANONICAL_TARGET']['status']===$case['status']&&$byCode['CANONICAL_CONFLICT']['status']===$case['conflict'],'oracle persisted '.$case['name']);
   metadataStoreCheck($snapshot['detail']['metadata_input_sha256']===hash('sha256',$html),'HTML digest persisted');
   $replay=Store::save($db,$f->tenant,$f->user,$p,'metadata',$data,$key,$lang,$urlId);metadataStoreCheck($replay['report_id']===$id&&$replay['replayed'],'idempotent replay');
   metadataStoreDenied(fn()=>Store::save($db,$f->tenant,$f->user,$p,'metadata',['html'=>$html.' '],$key,$lang,$urlId),'IDEMPOTENCY_CONFLICT');
   metadataStoreDenied(fn()=>Store::get($db,$f->tenant,$f->other,$p,$id),'LOCAL_REPORT_NOT_FOUND');
   metadataStoreDenied(fn()=>Store::get($db,$f->tenant,$f->user,$f->projects[1],$id),'LOCAL_REPORT_NOT_FOUND');
   $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);
   metadataStoreDenied(fn()=>Store::get($db,$f->tenant,$f->user,$p,$id),'FORBIDDEN');
   metadataStoreDenied(fn()=>Store::save($db,$f->tenant,$f->user,$p,'metadata',$data,bin2hex(random_bytes(16)),$lang,$urlId),'FORBIDDEN');
   $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);
   $again=Store::save($db,$f->tenant,$f->user,$p,'metadata',$data,bin2hex(random_bytes(16)),$lang,$urlId);
   metadataStoreCheck($again['report_id']!==$id,'new analysis new row');
   metadataStoreCheck(Store::get($db,$f->tenant,$f->user,$p,$id)['result']===$snapshot,'previous result immutable');
   metadataStoreCheck(Store::get($db,$f->tenant,$f->user,$p,$again['report_id'])['result']['metrics']===$snapshot['metrics'],'reanalysis metrics stable');
  }
 }finally{
  foreach($f->projects as $project)foreach(['service_alerts','service_runs','project_urls'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);
  $f->cleanup();
 }
}
echo "PASS $checks metadata MySQL/ACL/replay assertions; own fixtures removed\n";
