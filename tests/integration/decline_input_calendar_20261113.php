<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$n=0;$tz=date_default_timezone_get();
function dci(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 date_default_timezone_set('Pacific/Apia');$data=['history'=>[['date'=>'2011-12-29','value'=>100],['date'=>'2011-12-30','value'=>50]],'_source_context'=>['timezone'=>'Pacific/Apia','complete'=>true,'sampled'=>false]];
 foreach(['en','ru','uk','ua'] as $lang){
  $key=bin2hex(random_bytes(16));$save=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang);$id=$save['report_id'];$before=Store::get($db,$f->tenant,$f->user,$f->projects[0],$id);$r=$before['result'];dci($r['version']==='decline-exact-percent-20261122'&&$r['metrics']['alerts']===1,'saved timezone-independent method '.$lang);dci($r['detail']['alerts'][0]['date']==='2011-12-30'&&$r['detail']['alerts'][0]['previous_date']==='2011-12-29'&&$r['detail']['alerts'][0]['comparison_days']===1,'stored dates not shifted '.$lang);
  $root=$data+['currency'=>'USD'];$point=$data;$point['history'][0]['currency']='USD';$point['history'][1]['currency']='EUR';$origin=$data+['_input_origin'=>false];
  $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$q->execute([$f->tenant]);$count=(int)$q->fetchColumn();
  foreach([[$root,'INVALID_HISTORY'],[$point,'INVALID_HISTORY'],[$origin,'INVALID_INPUT_ORIGIN']] as [$bad,$code]){try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$bad,bin2hex(random_bytes(16)),$lang);throw new LogicException('ambiguous input saved');}catch(InvalidArgumentException $e){dci($e->getMessage()===$code,'bad schema rejected '.$lang);}$q->execute([$f->tenant]);dci((int)$q->fetchColumn()===$count&&!$db->inTransaction(),'invalid save atomic '.$lang);}
  date_default_timezone_set('UTC');dci(Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang)['replayed']===true,'same request replay across host timezone '.$lang);dci(Store::get($db,$f->tenant,$f->user,$f->projects[0],$id)===$before,'saved report unchanged '.$lang);date_default_timezone_set('Pacific/Apia');
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual MySQL:Gregorian dates under Apia,strict fields/origin,atomic rejection,cross-host-timezone replay EN/RU/UA']).PHP_EOL;
}finally{date_default_timezone_set($tz);$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
