<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
use AIVisiory\ServiceWorkbench\{Store,SavedMetricComparison};
$payloads=json_decode(file_get_contents(__DIR__.'/../../verification/decline-source-builder-2026-11-17/payloads.json'),true,64,JSON_THROW_ON_ERROR);
$f=new LargeDatasetFixture();$db=$f->db;$n=0;
function builderCheck(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
try{
 foreach($payloads as $payload){$data=$payload['data'];$lang=$payload['locale'];$ids=[];
  for($i=0;$i<2;$i++)$ids[]=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,bin2hex(random_bytes(16)),$lang)['report_id'];
  $before=Store::get($db,$f->tenant,$f->user,$f->projects[0],$ids[0]);
  builderCheck(\AIVisiory\ServiceWorkbench\DeclineContentContext::validate($before['result']['detail']['content_context'])===\AIVisiory\ServiceWorkbench\DeclineContentContext::validate($data['content_context']),'content roundtrip');
  builderCheck(SavedMetricComparison::get($db,$f->tenant,$f->user,$f->projects[0],$ids[0],$ids[1])['status']==='COMPARABLE','actual builder payload comparable');
  $changed=$data;$changed['_source_context']['filters']['device']='desktop';$id=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$changed,bin2hex(random_bytes(16)),$lang)['report_id'];
  $cmp=SavedMetricComparison::get($db,$f->tenant,$f->user,$f->projects[0],$ids[0],$id);
  builderCheck($cmp['status']==='INCOMPARABLE','changed builder filter denied');
  foreach($cmp['groups'] as $group)builderCheck($group['change']===null&&$group['reason']==='SAMPLE_SCOPE_MISMATCH','no false change');
  builderCheck(Store::get($db,$f->tenant,$f->user,$f->projects[0],$ids[0])===$before,'saved result immutable');
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual Chromium builder payload→own disposable Store→SavedMetricComparison;not HTTP transport/provider/manual acceptance','provider_calls'=>0]).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
