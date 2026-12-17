<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/SupplementalEvidence.php';
use AIVisiory\ServiceWorkbench\{Executor,DailyDecrease,SupplementalEvidence};
function dailyCheck(bool $ok,string $message):void {
 if(!$ok)throw new RuntimeException($message);
}
function dailyRun(array $values,?bool $sampled=false,bool $content=true):array {
 $input=[];
 if($content)$input['content_context']=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
 if($sampled!==null)$input['_source_context']=['sampled'=>$sampled];
 $date=new DateTimeImmutable('2024-02-28',new DateTimeZone('UTC'));
 foreach($values as $i=>$value)$input['history'][]=['date'=>$date->modify("+$i days")->format('Y-m-d'),'value'=>$value];
 return Executor::run('decline_detection',$input,7,'en');
}
foreach([[[3,2],false,true],[[3,2,2],false,true],[[4,2,3],false,true],[[3,2,1],true,true],
 [[3,2,1],null,true],[[3,2,1],false,false]] as $args){
 dailyCheck(!isset(dailyRun(...$args)['detail']['daily_decrease']),'Unexpected decreasing sequence');
}
$slow=dailyRun([100,90,80,70,60]);
dailyCheck($slow['detail']['alerts']===[]&&$slow['recommendations']===[],'Slow decrease promoted to alert');
dailyCheck($slow['detail']['daily_decrease']===['first'=>100,'last'=>60],'Endpoints lost');
$fast=dailyRun([100,80,0]);
dailyCheck(count($fast['detail']['alerts'])===2&&$fast['detail']['daily_decrease']['last']===0,'Daily alerts or zero lost');
$long=dailyRun(range(1000,636));
dailyCheck($long['detail']['points_checked']===365&&$long['detail']['daily_decrease']['last']===636,'Full period');
foreach(['en','ru','ua','uk'] as $lang){
 $section=DailyDecrease::section($slow['detail'],$lang);
 dailyCheck($section['lines'][0]==='2024-02-28 → 2024-03-03 · 100 → 60','Leap day');
 dailyCheck(SupplementalEvidence::sections('decline_detection',$slow['detail'],$lang)===[$section,\AIVisiory\ServiceWorkbench\SustainedDecline::section($slow['detail'],$lang)],'Missing report section');
 dailyCheck(SupplementalEvidence::sections('gsc',$slow['detail'],$lang)===[],'Unrelated service');
}
foreach([['daily_decrease'=>null],['daily_decrease'=>['first'=>40,'last'=>60]],['points_checked'=>3],
 ['period'=>['start'=>'2024-02-30','end'=>'2024-03-05']],['data_quality'=>[]],['content_context'=>[]]] as $change){
 dailyCheck(DailyDecrease::section($change+$slow['detail'],'en')===null,'Inconsistent or legacy report');
}
echo "PASS daily decrease controls\n";
