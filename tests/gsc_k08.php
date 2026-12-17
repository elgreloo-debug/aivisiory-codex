<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/GroqExecutionPresentation.php';
require_once __DIR__.'/../src/Seo/DatasetFactorEvidence.php';
use AIVisiory\ServiceWorkbench\{Analytics,Executor,GroqExecutionPresentation as Labels};
use AIVisiory\Seo\DatasetFactorEvidence as Evidence;
$n=0;
function gscAssert(bool $v,string $why):void{global $n;if(!$v)throw new LogicException($why);$n++;}
$period=['start'=>'2026-11-01','end'=>'2026-11-30'];
$row=['date'=>$period['start'],'query'=>'q','url'=>'https://large.example/a','device'=>'mobile','country'=>'ua','impressions'=>1,'clicks'=>1,'position'=>1];
$other=array_replace($row,['date'=>$period['end'],'impressions'=>3,'clicks'=>0,'position'=>5]);
$run=static fn(array $rows)=>Evidence::build('gsc',$period+['rows'=>$rows])['factors'];
$empty=$run([]);
foreach(range(1,8) as $i)gscAssert($empty['K0'.$i]['status']==='NOT_MEASURED','empty K'.$i);
foreach([[$row,$other],[$other,$row]] as $rows){
 $r=$run($rows);
 foreach(['impressions'=>4,'clicks'=>1,'ctr'=>0.25,'position'=>4] as $metric=>$v){
  foreach(['K05'=>'q','K06'=>$row['url'],'K07'=>'mobile','K08'=>'ua'] as $code=>$k)
   gscAssert($r[$code]['evidence']['groups'][$k][$metric]===$v,$code.$metric);
 }
}
foreach(['country'=>'K08','device'=>'K07'] as $key=>$id){
 foreach(['all',null] as $value){
  $r=$run([$row,array_replace($other,[$key=>$value])]);
  gscAssert($r[$id]['status']==='NOT_MEASURED'&&$r[$id]['evidence']['groups']===[],'partial '.$key);
  gscAssert($r[$id==='K08'?'K07':'K08']['status']==='OBSERVED','unrelated dimension');
 }
}
$reject=static function(array $rows,string $reason)use($run):void{
 try{$run($rows);throw new LogicException('invalid rows accepted');}
 catch(InvalidArgumentException $e){gscAssert($e->getMessage()===$reason,$reason.' got '.$e->getMessage());}
};
foreach([
 [['clicks'=>2],'INCONSISTENT_GSC'],[['clicks'=>-1],'INVALID_INTEGER'],[['clicks'=>'1'],'INVALID_INTEGER'],
 [['position'=>0],'INVALID_POSITION'],[['position'=>1001],'INVALID_METRIC'],[['position'=>null],'INVALID_METRIC'],
 [['clicks'=>0,'impressions'=>0],'POSITION_WITHOUT_IMPRESSIONS'],[['date'=>'2026-12-01'],'ROW_OUTSIDE_PERIOD'],
 [['date'=>'2026-11-31'],'INVALID_DATE'],[['query'=>' '],'INVALID_TEXT'],[['impressions'=>1000000000001],'INVALID_INTEGER']
] as [$change,$why])$reject([array_replace($row,$change)],$why);
$reject([$row,$row],'DUPLICATE_GSC_ROW');
$many=[];for($i=0;$i<1000;$i++)$many[]=array_replace($row,['query'=>'item'.$i,'position'=>1000]);
gscAssert(Analytics::gsc($period+['rows'=>$many])['metrics']['position']===1000,'maximum position and rows');
$reject([...$many,$row],'INVALID_ROWS');
$huge=[];foreach(range(1,10) as $i)$huge[]=array_replace($row,['query'=>'x'.$i,'position'=>1000,'impressions'=>1000000000000]);
$reject($huge,'METRIC_TOTAL_TOO_LARGE');
foreach(['en','ru','uk','ua'] as $from){
 $report=Executor::run('gsc',$period+['rows'=>[$row]],1,$from);
 $report['limits'][]='CUSTOM_SCOPE';
 foreach(['en','ru','uk','ua'] as $to){
  $expected=Executor::run('gsc',$period+['rows'=>[$row]],1,$to)['limits'];
  $expected[]='CUSTOM_SCOPE';
  gscAssert(Labels::limits($report,$to)['limits']===$expected,'locale '.$from.' to '.$to);
 }
}
echo json_encode(['status'=>'PASS','checks'=>$n]).PHP_EOL;
