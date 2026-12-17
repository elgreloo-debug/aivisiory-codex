<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../src/ServiceWorkbench/GroqExecutionPresentation.php';
use AIVisiory\ServiceWorkbench\{Store,View,Pdf};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$out=$argv[1]??'';
if(!is_dir($out))throw new RuntimeException('TEST_DIRECTORY_REQUIRED');
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$ids=[];$results=[];
function expectGrowth(bool $ok,string $reason):void{if(!$ok)throw new LogicException($reason);}
function metric(string $query,int $clicks,int $impressions,float $position):array{
 return compact('query','clicks','impressions','position');
}
$base=['_input_origin'=>'USER_IMPORTED','start'=>'2026-10-01','end'=>'2026-10-02'];
try{
 foreach(['P01'=>'ctr_opportunities','P02'=>'ranking_opportunities'] as $code=>$service){
  $ctr=$code==='P01';
  $yes=$ctr?metric('Blue chair',2,100,10):metric('Blue chair',2,50,4);
  $no=$ctr?metric('Blue chair',3,100,10):metric('Blue chair',2,50,3.99);
  $edges=$ctr?[metric('small',0,99,1),metric('low',0,100,10.01),metric('zero',0,0,1)]:
              [metric('small',0,49,10),metric('low',0,100,20.01),metric('zero',0,0,4)];
  $run=static fn($d)=>AIVisiory\ServiceWorkbench\Executor::run($service,$base+$d,$p,'en');
  foreach([[],[$yes,$yes],[metric('invalid',101,100,1)],[metric('invalid',1,0,10)],
    [metric('invalid',0,100,0)],[$yes+['date'=>'2026-10-03']],array_fill(0,1001,$yes)] as $bad){
   try{$run(['gsc_metrics'=>$bad]);throw new LogicException('INVALID_ACCEPTED');}catch(InvalidArgumentException $e){}
  }
  $boundary=$ctr?metric('near',299,10000,1):metric('near',0,50,20);
  $r=$run(['gsc_metrics'=>[$boundary]]);
  expectGrowth(count($r['recommendations'])===1,$code.' upper boundary');
  $rows=[];for($i=0;$i<1000;$i++)$rows[]=metric('row '.$i,0,1,1);
  expectGrowth($run(['gsc_metrics'=>$rows])['detail']['rows_checked']===1000,'row boundary');
  foreach(['before','after','sampled','incomplete'] as $phase){
   $name=$code.'-'.$phase;
   $input=$base+['gsc_metrics'=>[$phase==='after'?$no:$yes,...$edges]];
   if($phase==='sampled')$input['_source_context']=['sampled'=>true];
   if($phase==='incomplete')$input['_source_context']=['complete'=>false];
   $key=bin2hex(random_bytes(16));
   $save=static fn()=>Store::save($db,$f->tenant,$f->user,$p,$service,$input,$key);
   $saved=$save();$repeat=$save();
   expectGrowth($repeat['replayed']&&$repeat['report_id']===$saved['report_id']&&!in_array($saved['report_id'],$ids,true),'history');
   $ids[$name]=$saved['report_id'];
  }
 }
 foreach($ids as $name=>$id){
  [$code,$phase]=explode('-',$name);
  $row=Store::get($db,$f->tenant,$f->user,$p,$id);
  $r=$row['result'];$c=array_column($r['checks'],null,'code')[$code];$e=$c['evidence'];
  $status=match($phase){'before'=>'NEEDS_REVIEW','after'=>'OBSERVED',default=>'NOT_MEASURED'};
  $n=(int)($phase!=='after');
  expectGrowth($c['source']==='USER_IMPORTED_DATA'&&$c['status']===$status&&$e['candidate_count']===$n&&$e['rows_checked']===4,$name.' scope');
  expectGrowth($e['data_quality']['recommendations_suppressed']===($status==='NOT_MEASURED'),$name.' quality');
  expectGrowth(count($r['recommendations'])===(int)($phase==='before'),$name.' recommendation');
  if($n){
   $candidate=$e['candidates'][0];
   expectGrowth($candidate['source_index']===0&&$candidate['query']==='Blue chair'&&$candidate['clicks']===2&&
    $candidate['priority_score']==($code==='P01'?1:12.5)&&$candidate['ctr_percent']==($code==='P01'?2:4),'candidate');
   if($phase==='before'){
    $rec=$r['recommendations'][0];
    expectGrowth($rec['factor']===[$code]&&$rec['evidence']['observations']==$candidate,'evidence chain');
   }
  }
  $results[$name]=[$status,$n];
  foreach(['en','ru','uk'] as $lang){
   file_put_contents("$out/$name-$lang.html",View::render($row,$lang));
   file_put_contents("$out/$name-$lang.pdf",Pdf::render($row,$lang));
  }
 }
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);
 foreach($ids as $id){
  try{Store::get($db,$f->tenant,$f->user,$p,$id);throw new LogicException('REVOKED_ACCESS');}
  catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
 }
 echo json_encode($results,JSON_THROW_ON_ERROR);
}finally{
 $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);$f->cleanup();
}
