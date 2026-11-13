<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$cases=json_decode(file_get_contents(__DIR__.'/../fixtures/decline_quality_truth_table_20261113.json'),true,64,JSON_THROW_ON_ERROR);$n=0;
function qts(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
foreach([false,true] as $imported){$f=new LargeDatasetFixture();$db=$f->db;
 try{
  foreach(['en','ru','uk','ua'] as $lang){foreach($cases['valid'] as $case){$input=['history'=>$cases['history']];if($case['context_present'])$input['_source_context']=$case['context'];if($imported)$input['_input_origin']='USER_IMPORTED';$key=bin2hex(random_bytes(16));$saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,$key,$lang);$r=Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id']);$q=$r['result']['detail']['data_quality'];qts($r['source']===($imported?'USER_IMPORTED':'USER_SUPPLIED_DATA'),'stored source preserved');qts($r['result']['metrics']['alerts']===2&&count($r['result']['recommendations'])===($case['expected_suppressed']?0:2),'stored observations and gate');qts($q['recommendations_suppressed']===$case['expected_suppressed']&&array_column($q['reasons'],'code')===$case['expected_reasons'],'stored truth table/reasons');qts($q['independently_verified']===false,'stored caller claim not promoted');qts(Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,$key,$lang)['replayed'],'same-quality replay');qts(Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id'])===$r,'stored report immutable');}
   $count=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$count->execute([$f->tenant]);$before=(int)$count->fetchColumn();foreach($cases['invalid'] as $case){$input=['history'=>$cases['history'],'_source_context'=>$case['context']];if($imported)$input['_input_origin']='USER_IMPORTED';try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,bin2hex(random_bytes(16)),$lang);throw new LogicException('invalid context saved');}catch(InvalidArgumentException $e){qts($e->getMessage()==='INVALID_SOURCE_CONTEXT','typed quality rejected before persistence');}$count->execute([$f->tenant]);qts((int)$count->fetchColumn()===$before&&!$db->inTransaction(),'invalid quality save atomic');}
  }
 }finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual disposable MySQL truth table/flags/provenance/replay/immutability/invalid-save atomicity both origins EN/RU/UA;own fixtures cleaned']).PHP_EOL;
