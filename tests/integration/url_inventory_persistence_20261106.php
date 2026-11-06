<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$data=json_decode(file_get_contents(__DIR__.'/../fixtures/url_inventory_20261106/case.json'),true,32,JSON_THROW_ON_ERROR)['input'];$n=0;
function up(bool $ok,string $name):void{global $n;$n++;if(!$ok)throw new RuntimeException($name);}
try{foreach(['en','ru','uk'] as $lang){$key=bin2hex(random_bytes(16));$id=Store::save($db,$f->tenant,$f->user,$p,'technical_seo',['url_inventory'=>$data],$key,$lang)['report_id'];$old=Store::get($db,$f->tenant,$f->user,$p,$id);up($old['result']['detail']['inventory']['duplicate_occurrences']===2,'persist independent count');up(Store::save($db,$f->tenant,$f->user,$p,'technical_seo',['url_inventory'=>$data],$key,$lang)['replayed'],'replay');
 foreach([[$f->other,$p],[$f->user,$f->projects[1]]] as [$u,$project])try{Store::get($db,$f->tenant,$u,$project,$id);throw new LogicException('access allowed');}catch(RuntimeException $e){up($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','isolation');}
 $clean=$data;$clean['records']=[['url'=>'https://example.org/a']];$new=Store::save($db,$f->tenant,$f->user,$p,'technical_seo',['url_inventory'=>$clean],bin2hex(random_bytes(16)),$lang);$next=Store::get($db,$f->tenant,$f->user,$p,$new['report_id']);up($next['result']['checks'][0]['status']==='OBSERVED','new report repaired inventory');up(Store::get($db,$f->tenant,$f->user,$p,$id)['result']===$old['result'],'history immutable');}
 echo json_encode(['status'=>'PASS','assertions'=>$n]).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);$f->cleanup();}
