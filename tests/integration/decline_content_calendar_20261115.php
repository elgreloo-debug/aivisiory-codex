<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
$f=new LargeDatasetFixture();$db=$f->db;$n=0;$c=['page_url'=>'https://example.com/a','metric'=>'clicks','unit'=>'count','timezone'=>'Pacific/Apia','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
try{
 foreach(['en','ru','uk','ua'] as $lang){
  $d=['history'=>[['date'=>'2011-12-29','value'=>100],['date'=>'2011-12-30','value'=>50]],'content_context'=>$c];$key=bin2hex(random_bytes(16));
  $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$q->execute([$f->tenant]);$before=(int)$q->fetchColumn();
  try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$d,$key,$lang);throw new LogicException('INVALID_DAY_SAVED');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_HISTORY')throw $e;$n++;}
  $q->execute([$f->tenant]);if((int)$q->fetchColumn()!==$before||$db->inTransaction())throw new RuntimeException('ROLLBACK_FAILED');$n++;
  $d['content_context']['timezone']='Europe/Kyiv';$d['history'][0]['date']='2026-03-28';$d['history'][1]['date']='2026-03-29';$saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$d,$key,$lang);$r=Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id']);
  if(($saved['replayed']??false)||$r['result']['detail']['alerts'][0]['comparison_days']!==1||$r['result']['detail']['content_context']['timezone']!=='Europe/Kyiv')throw new RuntimeException('DST_ROUNDTRIP_FAILED');$n++;
  if(!Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$d,$key,$lang)['replayed'])throw new RuntimeException('REPLAY_FAILED');$n++;
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Own disposable fixtures only;reject/rollback,no poisoned key,DST roundtrip and replay']).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
