<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$n=0;$ledger=[];
function oppCheck(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
$period=['start'=>'2026-10-01','end'=>'2026-10-31'];
// Hand-selected boundary expectations; no calculated oracle from production code.
$cases=[
 ['ctr_opportunities',0,99,10,0],['ctr_opportunities',0,100,10,1],
 ['ctr_opportunities',3,100,10,0],['ctr_opportunities',2,100,10,1],
 ['ctr_opportunities',0,100,10.001,0],['ctr_opportunities',0,0,1,0],
 ['ranking_opportunities',0,49,4,0],['ranking_opportunities',0,50,4,1],
 ['ranking_opportunities',0,50,20,1],['ranking_opportunities',0,50,3.999,0],
 ['ranking_opportunities',0,50,20.001,0],
];
foreach($cases as $index=>[$service,$clicks,$impressions,$position,$expected]){
 $input=$period+['gsc_metrics'=>[['query'=>'audit','clicks'=>$clicks,'impressions'=>$impressions,'position'=>$position,'date'=>'2026-10-31']]];
 foreach(['en','ru','uk'] as $lang){$r=Executor::run($service,$input,8,$lang);oppCheck($r['metrics']===['rows_checked'=>1,'opportunities'=>$expected],"case $index typed summary");oppCheck(count($r['detail']['opportunities'])===$expected,"case $index candidates");oppCheck($r['detail']['period']===$period+['kind'=>'SUPPLIED_DATE_RANGE'],"case $index period");foreach($r['metric_provenance'] as $metric)oppCheck($metric['period']['start']==='2026-10-01'&&$metric['period']['end']==='2026-10-31',"case $index provenance");$saved=['id'=>613,'created_at'=>'2026-11-04 12:00:00','result'=>$r];oppCheck(str_contains(View::render($saved,$lang),'2026-10-01 - 2026-10-31'),"case $index visible period");if($index===1||$index===7)file_put_contents(__DIR__.'/../verification/opportunity-periods-2026-11-04/'.$service.'-'.$lang.'.pdf',Pdf::render($saved,$lang));foreach($r['recommendations'] as $rec)oppCheck(is_array($rec['evidence'])&&!empty($rec['verification_method']),"case $index evidence");}
 $again=Executor::run($service,$input,8);oppCheck($again['detail']['opportunities']===$r['detail']['opportunities'],"case $index repeat");$ledger[]=['service'=>$service,'clicks'=>$clicks,'impressions'=>$impressions,'position'=>$position,'expected_candidates'=>$expected,'status'=>'PASS'];
}
foreach(['ctr_opportunities','ranking_opportunities'] as $service){
 $base=['gsc_metrics'=>[['query'=>'audit','clicks'=>0,'impressions'=>100,'position'=>4]]];
 $r=Executor::run($service,$base,8);oppCheck(!isset($r['detail']['period']),'no invented source period');
 foreach([
 [$base+['start'=>'2026-10-01'],'INVALID_TEXT'],
 [$base+['start'=>'2026-11-01','end'=>'2026-10-01'],'INVALID_PERIOD'],
 [$base+['start'=>'2026-02-30','end'=>'2026-10-01'],'INVALID_DATE'],
 [array_replace_recursive($base+$period,['gsc_metrics'=>[['date'=>'2026-11-01']]]),'ROW_OUTSIDE_PERIOD'],
 [array_replace_recursive($base+$period,['gsc_metrics'=>[['date'=>'2026-09-30']]]),'ROW_OUTSIDE_PERIOD'],
 [array_replace_recursive($base,['gsc_metrics'=>[['date'=>'2026-02-30']]]),'INVALID_DATE'],
 [array_replace_recursive($base,['gsc_metrics'=>[['clicks'=>0.5]]]),'INVALID_COUNT_METRIC'],
 [array_replace_recursive($base,['gsc_metrics'=>[['clicks'=>101]]]),'INVALID_GSC_METRICS'],
 ] as [$input,$error]){try{Executor::run($service,$input,8);throw new LogicException('INVALID_ACCEPTED');}catch(InvalidArgumentException $e){oppCheck($e->getMessage()===$error,$service.' '.$error.' got '.$e->getMessage());}}
 $input=$base+$period;$input['gsc_metrics'][0]['date']='2026-10-01';$r=Executor::run($service,$input,8);oppCheck($r['detail']['period']['start']==='2026-10-01','inclusive start');
}
file_put_contents(__DIR__.'/../verification/opportunity-periods-2026-11-04/targeted.json',json_encode(['status'=>'PASS','assertions'=>$n,'boundary_cases'=>$ledger,'locales'=>['en','ru','uk'],'full_acceptance'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo "PASS $n opportunity period assertions\n";
