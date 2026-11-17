<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportComparison.php';
use AIVisiory\ServiceWorkbench\{Executor as E,ReportComparison as R};
$c=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];$n=0;
// Explicit calendar examples: ordinary DST days exist despite having 23 or 25 hours.
$valid=[['Europe/Kyiv','2026-03-28','2026-03-29'],['Europe/Kyiv','2026-10-24','2026-10-25'],['America/New_York','2026-03-07','2026-03-08'],['America/New_York','2026-10-31','2026-11-01'],['America/Sao_Paulo','2018-11-03','2018-11-04'],['UTC','2024-02-28','2024-02-29'],['UTC','2011-12-29','2011-12-30'],['Pacific/Apia','2011-12-31','2012-01-01']];
$invalid=[['Pacific/Apia','2011-12-29','2011-12-30'],['Pacific/Apia','2011-12-30','2011-12-31'],['Pacific/Kwajalein','1993-08-20','1993-08-21'],['Pacific/Kwajalein','1993-08-21','1993-08-22']];
foreach(['en','ru','uk','ua'] as $lang){
 foreach($valid as [$zone,$a,$b]){$history=[['date'=>$a,'value'=>100],['date'=>$b,'value'=>50]];$d=['history'=>$history,'content_context'=>array_replace($c,['timezone'=>$zone])];$r=E::run('decline_detection',$d,7,$lang);$alert=$r['detail']['alerts'][0]??[];
  if(($alert['previous_date']??null)!==$a||($alert['date']??null)!==$b||($alert['change_percent']??null)!=-50||($alert['comparison_days']??null)!==1)throw new RuntimeException('LOCAL_CALENDAR_DAY_CHANGED');$n++;
 }
 foreach($invalid as [$zone,$a,$b]){$d=['history'=>[['date'=>$a,'value'=>100],['date'=>$b,'value'=>50]],'content_context'=>array_replace($c,['timezone'=>$zone])];
  try{E::run('decline_detection',$d,7,$lang);throw new LogicException('NONEXISTENT_LOCAL_DAY_ACCEPTED');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_HISTORY')throw $e;$n++;}
  unset($d['content_context']);$r=E::run('decline_detection',$d,7,$lang);if(count($r['detail']['alerts'])!==1)throw new RuntimeException('GENERIC_CALENDAR_CHANGED');$n++;
 }
}
// Historical invalid ranges must not appear comparable, even if the invalid day is inside the period.
foreach(['en','ru','uk','ua'] as $lang){
 $d=['history'=>[['date'=>'2011-12-29','value'=>100],['date'=>'2011-12-30','value'=>50]],'content_context'=>$c];$base=E::run('decline_detection',$d,7,$lang);
 foreach([['2011-12-29','2011-12-30'],['2011-12-29','2011-12-31'],['2011-12-31','2011-12-30'],['bad','2011-12-31']] as [$start,$end]){
  $old=$base;$old['detail']['content_context']['timezone']='Pacific/Apia';$old['detail']['period']['start']=$start;$old['detail']['period']['end']=$end;$before=serialize($old);$comp=R::compare($old,$old);
  if($comp['status']!=='INCOMPARABLE'||$comp['reason']!=='INVALID_SOURCE_CONTEXT'||$comp['changes']!==[]||serialize($old)!==$before)throw new RuntimeException('INVALID_HISTORICAL_CALENDAR_COMPARABLE');$n++;
 }
 $d['content_context']['timezone']='Europe/Kyiv';$d['history'][0]['date']='2026-03-28';$d['history'][1]['date']='2026-03-29';$good=E::run('decline_detection',$d,7,$lang);
 $goodInput=$d+['_source_context'=>['property'=>'example.com','timezone'=>'Europe/Kyiv','filters'=>[],'complete'=>true,'sampled'=>false]];$good=E::run('decline_detection',$goodInput,7,$lang);
 if(R::compare($good,$good)['status']!=='COMPARABLE')throw new RuntimeException('DST_COMPARE_REJECTED');$n++;
}
foreach([
 ['start'=>'2026-01-01','end'=>'2026-01-01','kind'=>'SUPPLIED_DATE_RANGE'],
 ['start'=>'2026-01-01','end'=>'2027-01-01','kind'=>'SUPPLIED_DATE_RANGE'],
 ['start'=>'2026-02-30','end'=>'2026-03-01','kind'=>'SUPPLIED_DATE_RANGE'],
 ['start'=>'2026-01-01','end'=>'2026-01-02','kind'=>'UNKNOWN'],null,[]
] as $period){try{\AIVisiory\ServiceWorkbench\DeclineContentContext::validatePeriod($period,'UTC');throw new LogicException('INVALID_PERIOD_ACCEPTED');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_HISTORY')throw $e;$n++;}}
foreach([['start'=>'2026-01-01','end'=>'2026-01-02','kind'=>'SUPPLIED_DATE_RANGE'],['start'=>'2026-01-01','end'=>'2026-12-31','kind'=>'SUPPLIED_DATE_RANGE']] as $period){\AIVisiory\ServiceWorkbench\DeclineContentContext::validatePeriod($period,'Europe/Kyiv');$n++;}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Literal DST/leap/skipped-day examples;Gregorian generic path preserved;no provider authentication']).PHP_EOL;
