<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/PdfBudget.php';
use AIVisiory\ServiceWorkbench\{Store,ReportBudget,PdfBudget};
$n=0;$profiles=[];
function boundary(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
$f=new LargeDatasetFixture();$db=$f->db;$counter=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');
try{
 foreach(['observations','content_daily'] as $branch)foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $origin){
  $date=new DateTimeImmutable('2025-01-01',new DateTimeZone('UTC'));$history=[];for($i=0;$i<365;$i++)$history[]=['date'=>$date->modify('+'.$i.' days')->format('Y-m-d'),'value'=>100];$history[364]['value']=80;
  $data=['history'=>$history];if($branch==='content_daily')$data['content_context']=['page_url'=>'https://example.com/boundary','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];if($origin==='USER_IMPORTED')$data['_input_origin']=$origin;
  $save=static fn(array $d,string $key)=>Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$d,$key,'en');
  $saved=$save($data,bin2hex(random_bytes(16)));$r=Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id'])['result'];
  boundary($r['metrics']['points_checked']===365&&$r['metrics']['alerts']===1,'365 rows and literal20percent');boundary($r['source']===$origin,'origin preserved');
  $reject=function(array $bad,string $error)use($save,$counter,$f,$db):void{$counter->execute([$f->tenant]);$before=(int)$counter->fetchColumn();try{$save($bad,bin2hex(random_bytes(16)));throw new LogicException('BOUNDARY_ACCEPTED');}catch(InvalidArgumentException $e){boundary($e->getMessage()===$error,'expected '.$error.' got '.$e->getMessage());}$counter->execute([$f->tenant]);boundary((int)$counter->fetchColumn()===$before&&!$db->inTransaction(),'atomic boundary rejection');};
  $bad=$data;$bad['history'][]=['date'=>'2026-01-01','value'=>80];$reject($bad,'INVALID_HISTORY');
  $bad=$data;$bad['history']=[['date'=>'2026-01-01','value'=>9007199254740992],['date'=>'2026-01-02','value'=>0]];$reject($bad,'INVALID_NUMERIC_METRIC');
  $bad=$data;$bad['padding']=str_repeat('x',1048576);$reject($bad,'INPUT_TOO_LARGE');unset($bad);
  foreach([[9007199254740991,7205759403792792,1],[9007199254740991,7205759403792793,0],[9007199254740990,7205759403792792,1]] as [$before,$after,$alerts]){
   $exact=$data;$exact['history']=[['date'=>'2026-01-01','value'=>$before],['date'=>'2026-01-02','value'=>$after]];$s=$save($exact,bin2hex(random_bytes(16)));$x=Store::get($db,$f->tenant,$f->user,$f->projects[0],$s['report_id'])['result'];boundary($x['metrics']['alerts']===$alerts,'independent safe integer threshold');if($alerts>0)boundary(isset($x['detail']['alerts'][0]['previous'])&&sprintf('%.0f',$x['detail']['alerts'][0]['previous'])===(string)$before,'safe maximum preserved');
  }
  if($branch==='content_daily'){foreach([9007199254740992.0,1e20] as $v){$bad=$data;$bad['history']=[['date'=>'2026-01-01','value'=>$v],['date'=>'2026-01-02','value'=>0]];$reject($bad,'INVALID_NUMERIC_METRIC');}}
  $bytes=$branch==='content_daily'?6291456:2097152;boundary(ReportBudget::limit('decline_detection',$r)===$bytes,'scoped report cap');ReportBudget::assertFits('decline_detection',$r,str_repeat('x',$bytes));$n++;
  try{ReportBudget::assertFits('decline_detection',$r,str_repeat('x',$bytes+1));throw new LogicException('REPORT_OVERFLOW_ACCEPTED');}catch(InvalidArgumentException $e){boundary($e->getMessage()==='REPORT_TOO_LARGE','byte cap+1');}
  PdfBudget::assertFits($r,25000);$n++;try{PdfBudget::assertFits($r,25001);throw new LogicException('LINE_OVERFLOW_ACCEPTED');}catch(InvalidArgumentException $e){boundary($e->getMessage()==='PDF_TOO_LARGE','line cap+1');}
  boundary(ReportBudget::limit('decline_detection',$r,true)===524288,'provider execution not granted local cap');$provider=$r;$provider['detail']['provider_execution']=[];boundary(PdfBudget::limit($provider)===5000,'provider PDF isolation');
  $profiles[]=['branch'=>$branch,'origin'=>$origin];$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'scope'=>'365rows one-alert stored,366reject,safe-integer literals,input overflow,synthetic report byte/line policy boundaries;not peak364alerts/PDF rendering/load/host SLA','provider_calls'=>0,'customer_charges'=>0]).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
