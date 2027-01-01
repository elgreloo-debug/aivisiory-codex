<?php
declare(strict_types=1);
use AIVisiory\Google\PageSearchChange;
require_once __DIR__.'/../src/Google/PageSearchChange.php';

function checkWindow(bool $condition):void{
    if(!$condition)throw new RuntimeException('Unexpected search comparison at line '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);
}
$url='https://sample.example/info/';
$r=['pages'=>[$url=>[]],'scope'=>['kind'=>'page','url'=>$url]];
$day=new DateTimeImmutable('2024-03-08',new DateTimeZone('America/Los_Angeles'));
for($i=-28;$i<=28;$i++){
    $r['days'][$day->modify("$i days")->format('Y-m-d')]=[
        'clicks'=>$i===0?100:($i<0?1:3),'impressions'=>100,'position'=>$i>0?2:5
    ];
}
foreach(['1','7','14','28'] as $n){
    $out=PageSearchChange::preview($r,'2024-03-08',$n);
    checkWindow($out['state']==='ready' && $out['before']['end']==='2024-03-07' && $out['after']['start']==='2024-03-09');
    checkWindow($out['metrics']['clicks']['delta']===2.0*(int)$n && $out['metrics']['clicks']['relative_pct']===200.0);
    checkWindow($out['metrics']['average_position']['direction']==='IMPROVED');
    checkWindow(abs($out['metrics']['ctr']['percentage_points']-2)<1e-7);
    checkWindow($out['metrics']['clicks']['causality']==='CAUSAL_EFFECT_NOT_ESTABLISHED');
}
checkWindow($out['before']['start']==='2024-02-09' && $out['after']['end']==='2024-04-05');
checkWindow(PageSearchChange::preview($r,'','7')===[]);
foreach(['project','filtered','unspecified'] as $kind)
    checkWindow(PageSearchChange::preview(['scope'=>compact('kind')]+$r,'2024-03-08','7')['state']==='scope');
foreach([['2024-02-31','7'],[[],'1'],['2099-01-01','7'],['2024-03-08','0'],['2024-03-08',[]]] as [$edit,$length])
    checkWindow(PageSearchChange::preview($r,$edit,$length)['state']==='invalid');
$r['days']['2024-03-07']=['clicks'=>0,'impressions'=>0,'position'=>null];
$o=PageSearchChange::preview($r,'2024-03-08','1');
checkWindow($o['metrics']['clicks']['relative_pct']===null && $o['metrics']['ctr']['before']===null &&
    $o['metrics']['average_position']['delta']===null && $o['metrics']['clicks']['delta']===3.0);
$r['days']['2024-03-10']=['clicks'=>0,'impressions'=>400,'position'=>7];
$o=PageSearchChange::preview($r,'2024-03-08','7');
checkWindow($o['metrics']['average_position']['after']===4.0);
unset($r['days']['2024-03-10']);
$o=PageSearchChange::preview($r,'2024-03-08','7');
checkWindow(!isset($o['metrics'])&&$o['state']==='incomplete'&&$o['after']['missing']===['2024-03-10']);
echo "PASS single-URL search, four equal periods, leap day, Pacific time, edit excluded, weighted rank, missing and zero days\n";
