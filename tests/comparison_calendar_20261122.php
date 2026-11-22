<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/SavedMetricComparison.php';
use AIVisiory\ServiceWorkbench\{Executor,SavedMetricComparison as C,ReportComparison as R};
$n=0;$original=date_default_timezone_get();
$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
// Literal Gregorian dates: no runtime calendar operation derives the expected durations/counts.
$cases=[
 ['skipped-host-day',['2011-12-30','2011-12-31'],['2012-01-01','2012-01-02'],'2012-01-03'],
 ['spring-dst',['2026-03-07','2026-03-08','2026-03-09'],['2026-03-09','2026-03-10','2026-03-11'],'2026-03-12'],
 ['leap-day',['2024-02-28','2024-02-29','2024-03-01'],['2024-03-01','2024-03-02','2024-03-03'],'2024-03-04'],
];
$input=static function(array $dates,bool $drop,bool $content,bool $imported):array{
 $data=['history'=>[],'_source_context'=>['property'=>'example.com','timezone'=>'UTC','filters'=>[],'complete'=>true,'sampled'=>false]];
 foreach($dates as $i=>$date)$data['history'][]=['date'=>$date,'value'=>$i===0?100:($drop?80:90)];
 if($content)$data['content_context']=['page_url'=>'https://example.com/calendar','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
 if($imported)$data['_input_origin']='USER_IMPORTED';return $data;
};
try{
 foreach(['UTC','Pacific/Apia','America/New_York','Europe/Kyiv'] as $zone){date_default_timezone_set($zone);
  foreach(['en','ru','uk','ua'] as $lang)foreach([false,true] as $content)foreach([false,true] as $imported)foreach($cases as [$name,$oldDates,$newDates,$longerDate]){
   $a=Executor::run('decline_detection',$input($oldDates,true,$content,$imported),7,$lang);$b=Executor::run('decline_detection',$input($newDates,false,$content,$imported),7,$lang);$before=serialize([$a,$b]);
   $check(C::compare($a,$a)['status']==='COMPARABLE',$name.' self comparable under '.$zone);
   $c=C::compare($a,$b);$check($c['status']==='COMPARABLE',$name.' equal literal duration under '.$zone);$rows=array_column($c['groups'],null,'metric');
   $check($rows['alerts']['change']['before']===1&&$rows['alerts']['change']['after']===0,$name.' literal alerts1 to0');
   $long=$newDates;$long[]=$longerDate;$d=Executor::run('decline_detection',$input($long,false,$content,$imported),7,$lang);$mismatch=C::compare($a,$d);
   $check($mismatch['status']==='INCOMPARABLE'&&array_unique(array_column($mismatch['groups'],'reason'))===['PERIOD_SCOPE_MISMATCH'],$name.' unequal durations rejected');
   $check(serialize([$a,$b])===$before&&date_default_timezone_get()===$zone,'reports and server timezone unchanged');
  }
  // Owned synthetic scalar fixture exercises the shared nested comparison-period contract.
  $period=['kind'=>'COMPARISON_RANGE','start'=>'2011-12-30','end'=>'2012-01-03','baseline'=>['kind'=>'SUPPLIED_DATE_RANGE','start'=>'2011-12-30','end'=>'2011-12-31'],'current'=>['kind'=>'SUPPLIED_DATE_RANGE','start'=>'2012-01-02','end'=>'2012-01-03']];
  $nested=['service'=>'post_fix_impact','project_id'=>7,'scope'=>'SUPPLIED_DATASET','source'=>'USER_SUPPLIED_DATA','version'=>'calendar-unit-fixture','url'=>null,'metrics'=>['delta'=>1],'metric_provenance'=>['delta'=>['value'=>1,'unit'=>'count','source'=>'USER_SUPPLIED_DATA','reliability'=>'USER_SUPPLIED','period'=>$period,'sample_scope'=>[]]]];
  $check(C::compare($nested,$nested)['status']==='COMPARABLE','nested calendar range self comparable');
  $longer=$nested;$longer['metric_provenance']['delta']['period']['end']=$longer['metric_provenance']['delta']['period']['current']['end']='2012-01-04';
  $check(C::compare($nested,$longer)['groups'][0]['reason']==='PERIOD_SCOPE_MISMATCH','nested unequal duration rejected');
  $invalid=$nested;$invalid['metric_provenance']['delta']['period']['start']='2011-12-29';
  $check(C::compare($invalid,$invalid)['status']==='INCOMPARABLE','nested outer boundary must match source ranges');
  $bad=$a;unset($bad['detail']['content_context']);foreach($bad['metric_provenance'] as &$p){$p['period']=['kind'=>'SUPPLIED_DATE_RANGE','start'=>'2026-02-30','end'=>'2026-03-02'];}unset($p);
  // Use the generic method identity so the Gregorian period guard is tested directly.
  $bad['version']=\AIVisiory\ServiceWorkbench\DeclineMethods::GENERIC;
  $c=C::compare($bad,$bad);$check($c['status']==='INCOMPARABLE'&&array_unique(array_column($c['groups'],'reason'))===['PERIOD_SCOPE_MISMATCH'],'invalid Gregorian period never accepted');
  $data=$input(['2011-12-30','2011-12-31'],true,true,false);$data['content_context']['timezone']=$data['_source_context']['timezone']='Pacific/Apia';
  try{Executor::run('decline_detection',$data,7);throw new LogicException('SKIPPED_SOURCE_DAY_ACCEPTED');}catch(InvalidArgumentException $e){$check($e->getMessage()==='INVALID_HISTORY','declared source calendar remains enforced');}
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'zones'=>4,'cases'=>3,'nested_range_controls'=>3,'locales'=>4,'branches'=>2,'origins'=>2,'comparison_version'=>R::VERSION,'scope'=>'Literal date-only comparison invariance, DST/leap/skipped-host-day, unequal/invalid periods and declared source-calendar rejection;no full P05/host acceptance']).PHP_EOL;
}finally{date_default_timezone_set($original);}
