<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$n=0;
function dp(bool $ok,string $name):void{global $n;$n++;if(!$ok)throw new RuntimeException($name);}
try{
 $url='https://example.org/dir/page';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);$uid=(int)$db->lastInsertId();$input=['html'=>"<html><head><link rel='canonical' href='/a'><link rel='canonical' href='/b'><meta name='robots' content='index,noindex'></head><body><h1>Fixture</h1></body></html>"];
 foreach(['en','ru','uk'] as $lang){$key=bin2hex(random_bytes(16));$saved=Store::save($db,$f->tenant,$f->user,$p,'page_seo',$input,$key,$lang,$uid);$rid=$saved['report_id'];$r=Store::get($db,$f->tenant,$f->user,$p,$rid);$before=$r['result']['detail']['declaration_factor_observations'];foreach(['A31','A35'] as $id)dp($before[$id]['status']==='NEEDS_REVIEW','persisted '.$id);dp(Store::save($db,$f->tenant,$f->user,$p,'page_seo',$input,$key,$lang,$uid)['replayed'],'idempotency');
  foreach([[$f->tenant,$f->other,$p],[$f->tenant,$f->user,$f->projects[1]]] as [$t,$u,$other]){try{Store::get($db,$t,$u,$other,$rid);throw new LogicException('access unexpectedly allowed');}catch(RuntimeException $e){dp(in_array($e->getMessage(),['FORBIDDEN','LOCAL_REPORT_NOT_FOUND'],true),'access isolated');}}
  $repaired=$input;$repaired['html']="<html><head><link rel='canonical' href='/a'><meta name='robots' content='noindex'></head><body><h1>Fixture</h1></body></html>";$new=Store::save($db,$f->tenant,$f->user,$p,'page_seo',$repaired,bin2hex(random_bytes(16)),$lang,$uid);$next=Store::get($db,$f->tenant,$f->user,$p,$new['report_id']);foreach(['A31','A35'] as $id)dp($next['result']['detail']['declaration_factor_observations'][$id]['status']==='OBSERVED','repaired persisted '.$id);dp(Store::get($db,$f->tenant,$f->user,$p,$rid)['result']['detail']['declaration_factor_observations']===$before,'history immutable');
 }
 echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Real disposable MySQL persistence, replay, owner/project isolation, repaired reanalysis and immutable history in three locales.']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();$db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$p]);$f->cleanup();
}
