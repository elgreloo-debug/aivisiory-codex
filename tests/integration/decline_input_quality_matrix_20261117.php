<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
$n=0;$profiles=[];
function qualityMatrix(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
$generic=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
$content=['page_url'=>'https://example.com/quality-matrix','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
// Explicit independent type/date/quality expectations;never production-derived outcomes.
$badHistory=[
 ['empty',[],'INVALID_HISTORY'],['null',null,'INVALID_HISTORY'],['one',[['date'=>'2026-01-01','value'=>100]],'INVALID_HISTORY'],
 ['duplicate',[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-01','value'=>80]],'INVALID_HISTORY'],
 ['reverse',[['date'=>'2026-01-02','value'=>100],['date'=>'2026-01-01','value'=>80]],'INVALID_HISTORY'],
 ['nonexistent',[['date'=>'2026-02-29','value'=>100],['date'=>'2026-03-01','value'=>80]],'INVALID_HISTORY'],
 ['negative',[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>-1]],'INVALID_NUMERIC_METRIC'],
 ['numeric_string',[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>'80']],'INVALID_NUMERIC_METRIC'],
 ['unsafe_integer',[['date'=>'2026-01-01','value'=>9007199254740992],['date'=>'2026-01-02','value'=>80]],'INVALID_NUMERIC_METRIC']];
$qualityCases=[
 ['absent',null,false,false],['empty',[],false,false],['complete',['complete'=>true,'sampled'=>false],false,false],
 ['sampled',['sampled'=>true],true,false],['incomplete',['complete'=>false],true,true],
 ['incomplete_sampled',['complete'=>false,'sampled'=>true],true,true],['unspecified_complete',['sampled'=>false],false,false]];
$f=new LargeDatasetFixture();$db=$f->db;$count=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');
try{
 foreach(['observations','content_daily'] as $branch)foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $origin)foreach(['en','ru','ua'] as $lang){
  $data=$generic;if($branch==='content_daily')$data['content_context']=$content;if($origin==='USER_IMPORTED')$data['_input_origin']=$origin;
  $reject=function(array $bad,string $error,string $label)use($db,$f,$count,$data,$lang):void{
   $count->execute([$f->tenant]);$before=(int)$count->fetchColumn();$key=bin2hex(random_bytes(16));
   try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$bad,$key,$lang);throw new LogicException('INVALID_INPUT_ACCEPTED '.$label);}catch(InvalidArgumentException $e){qualityMatrix($e->getMessage()===$error,$label.' error '.$e->getMessage());}
   $count->execute([$f->tenant]);qualityMatrix((int)$count->fetchColumn()===$before&&!$db->inTransaction(),$label.' atomic rejection');
   $saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang);qualityMatrix(!$saved['replayed'],$label.' no poisoned key');
  };
  foreach($badHistory as [$id,$history,$error]){$bad=$data;$bad['history']=$history;$reject($bad,$error,$id);}
  foreach([['complete'=>'true'],['sampled'=>'false'],false] as $context){$bad=$data;$bad['_source_context']=$context;$reject($bad,'INVALID_SOURCE_CONTEXT','bad-quality-type');}
  $bad=$data;$bad['unexpected']=true;$reject($bad,'INVALID_HISTORY','unknown top field');
  if($branch==='content_daily'){
   $bad=$data;unset($bad['history']);$reject($bad,'INVALID_HISTORY','missing history');
   $bad=$data;$bad['content_context']=null;$reject($bad,'INVALID_CONTENT_CONTEXT','null content');
   $bad=$data;$bad['content_context']['unit']='USD';$reject($bad,'INVALID_CONTENT_CONTEXT','wrong unit');
   $bad=$data;$bad['history'][1]['value']=80.5;$reject($bad,'INVALID_HISTORY','fractional count');
   $bad=$data;$bad['history'][1]['date']='2026-01-03';$reject($bad,'INVALID_HISTORY','missing daily point');
   $bad=$data;$bad['_source_context']=['timezone'=>'Europe/Kyiv'];$reject($bad,'INVALID_SOURCE_TIMEZONE','conflicting timezone');
  }
  foreach($qualityCases as [$id,$context,$suppressed,$contentConflict]){
   $candidate=$data;if($context!==null)$candidate['_source_context']=$context;
   if($branch==='content_daily'&&$contentConflict){$reject($candidate,'INVALID_SOURCE_CONTEXT',$id);continue;}
   $saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$candidate,bin2hex(random_bytes(16)),$lang);$record=Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id']);$r=$record['result'];
   qualityMatrix($r['source']===$origin,'source not conflated');qualityMatrix($r['metrics']['alerts']===1&&$r['detail']['alerts'][0]['change_percent']==-20,'observations never false zero');
   qualityMatrix($r['detail']['data_quality']['recommendations_suppressed']===$suppressed,'quality policy '.$id);qualityMatrix($r['detail']['data_quality']['independently_verified']===false,'declarations not authentication');
   qualityMatrix(count($r['recommendations'])===($suppressed?0:1),'advice suppression '.$id);qualityMatrix(Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id'])===$record,'immutable result');
  }
  // An empty object has no branch discriminator. Keep NEEDS_DATA distinct from a zero.
  if($branch==='observations'){
   $empty=$origin==='USER_IMPORTED'?['_input_origin'=>$origin]:[];$saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$empty,bin2hex(random_bytes(16)),$lang);$r=Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id'])['result'];
   qualityMatrix($r['status']==='NEEDS_DATA'&&$r['metrics']===[]&&$r['recommendations']===[],'empty is unmeasured not zero');
  }
  $profiles[]=['branch'=>$branch,'origin'=>$origin,'locale'=>$lang];
  $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'scope'=>'Selected explicit invalid/empty/quality cases across4branch-origin combinations EN/RU/UA;not all resource/semantic predicates or full acceptance','provider_calls'=>0,'customer_charges'=>0]).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
