<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
use AIVisiory\ServiceWorkbench\{Store,SavedMetricComparison};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$n=0;function dqi(bool $ok,string $why):void{global $n;$n++;if(!$ok)throw new RuntimeException($why);}
try{
 $base=['history'=>[['date'=>'2026-10-01','value'=>100],['date'=>'2026-10-02','value'=>80]]];
 foreach(['en','ru','uk','ua'] as $lang){$input=$base;$input['_source_context']=['complete'=>false];$key=bin2hex(random_bytes(16));$saved=Store::save($db,$f->tenant,$f->user,$p,'decline_detection',$input,$key,$lang);$id=$saved['report_id'];$record=Store::get($db,$f->tenant,$f->user,$p,$id);$r=$record['result'];dqi($r['recommendations']===[]&&$r['metrics']['alerts']===1,'stored observed decline without actionable advice');dqi($r['detail']['data_quality']['recommendations_suppressed']===true,'quality stored');dqi(Store::save($db,$f->tenant,$f->user,$p,'decline_detection',$input,$key,$lang)['replayed']===true,'idempotent replay');dqi(Store::get($db,$f->tenant,$f->user,$p,$id)===$record,'immutable replay');
  foreach([[$f->other,$p],[$f->user,$f->projects[1]]] as [$u,$project])try{Store::get($db,$f->tenant,$u,$project,$id);throw new LogicException('foreign report accepted');}catch(RuntimeException $e){dqi($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','user/project isolation');}
  $count=(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn();$bad=$input;$bad['_source_context']['complete']=null;try{Store::save($db,$f->tenant,$f->user,$p,'decline_detection',$bad,bin2hex(random_bytes(16)),$lang);throw new LogicException('invalid saved');}catch(InvalidArgumentException $e){dqi($e->getMessage()==='INVALID_SOURCE_CONTEXT','invalid quality rejected');}dqi((int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn()===$count,'invalid save atomic');
  $comparison=SavedMetricComparison::get($db,$f->tenant,$f->user,$p,$id,$id);dqi($comparison['status']==='INCOMPARABLE'&&array_filter($comparison['groups'],fn($g)=>$g['change']!==null)===[],'incomplete source cannot be compared as complete');
 }
 echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Actual MySQL saved decline quality, immutable replay, invalid-save atomicity, ACL and comparison gating EN/RU/UK/UA'])."\n";
}finally{$db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);$f->cleanup();}
