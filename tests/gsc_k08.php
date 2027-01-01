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
// Compare every ordered pair of subtotal/detail rows to a set-intersection oracle.
foreach(['all','mobile','desktop'] as $device)foreach(['all','ua','pl'] as $country){
 $one=array_replace($row,compact('device','country'));
 foreach(['all','mobile','desktop'] as $secondDevice)foreach(['all','ua','pl'] as $secondCountry){
  $two=array_replace($row,['device'=>$secondDevice,'country'=>$secondCountry]);
  $expand=static function($r){
   $members=[];
   foreach(['mobile','desktop'] as $d)foreach(['ua','pl'] as $c)
    if(in_array($r['device'],['all',$d],true)&&in_array($r['country'],['all',$c],true))$members[]="$d-$c";
   return $members;
  };
  if($one===$two)$reject([$one,$two],'DUPLICATE_GSC_ROW');
  elseif(array_intersect($expand($one),$expand($two)))$reject([$one,$two],'OVERLAPPING_GSC_ROWS');
  else gscAssert(Analytics::gsc($period+['rows'=>[$one,$two]])['metrics']['clicks']===2,'disjoint segments');
 }
}
$total=array_replace($row,['device'=>'all','country'=>'all']);
foreach([['date'=>$period['end']],['query'=>'another'],['url'=>'https://large.example/A']] as $change)
 gscAssert(Analytics::gsc($period+['rows'=>[$total,array_replace($row,$change)]])['metrics']['clicks']===2,'independent contexts');
$upper=array_replace($row,['device'=>'MOBILE','country'=>'UA']);
$reject([$upper,$row],'DUPLICATE_GSC_ROW');
$reject([$row,$upper],'DUPLICATE_GSC_ROW');
$mobile=$run([$upper,$other]);
gscAssert($mobile['K07']['evidence']['groups']['mobile']['impressions']===4,'device case groups');
gscAssert($mobile['K08']['evidence']['groups']['ua']['impressions']===4,'country case groups');
foreach(['country'=>'K08','device'=>'K07'] as $key=>$factor){
 $incomplete=$run([array_replace($row,[$key=>'ALL']),$other]);
 gscAssert($incomplete[$factor]['status']==='NOT_MEASURED','mixed-case missing dimension');
}
$different=array_replace($row,['url'=>'https://large.example/A']);
foreach(['gsc','gsc_queries','cannibalization'] as $service){
 $report=Executor::run($service,$period+['rows'=>[$upper,$different]],1);
 $scope=current($report['metric_provenance'])['sample_scope'];
 gscAssert($scope['country']===['ua']&&$scope['device']===['mobile'],'canonical provenance '.$service);
 gscAssert(count($scope['url'])===2,'case-sensitive URLs '.$service);
 if($service==='cannibalization')gscAssert($report['metrics']['overlap_contexts']===1,'same search context');
 else gscAssert($report['metrics']['clicks']===2,'separate URLs counted');
}
$csv="Дата;Запит;Сторінка;Кліки;Покази;Позиція;Пристрій;Країна\n20261101;q;https://large.example/a;0;1;2,4;;";
$blank=Executor::run('gsc',['_csv'=>$csv],1);
gscAssert($blank['metrics']['clicks']===0&&$blank['metrics']['position']==2.4,'blank optional CSV fields');
foreach(['device','country'] as $field)gscAssert($blank['detail']['rows'][0][$field]==='all','no invented dimension');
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
