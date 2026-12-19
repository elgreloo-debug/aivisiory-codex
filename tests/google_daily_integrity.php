<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
use AIVisiory\Google\GoogleMetrics as M;
$verified=new ReflectionMethod(M::class,'verifiedRows');
$read=static fn($type,$rows)=>$verified->invoke(null,$type,['rows'=>$rows],'2026-02-01','2026-02-28');
$g=['keys'=>['2026-02-02'],'clicks'=>0,'impressions'=>0,'ctr'=>0,'position'=>0];
$a=['dimensionValues'=>[['value'=>'20260202']],'metricValues'=>[['value'=>'12'],['value'=>'7'],['value'=>'1.5']]];
$r=$read('GA4',[$a,['dimensionValues'=>[['value'=>'20260201']]]+$a]);
if($r[0]['date']!=='2026-02-01'||M::summarize('GA4',$r)['key_events']!==3.0)throw new RuntimeException('GA4 order or sum');
if($read('GSC',[$g])[0]['ctr']!==null||$read('GSC',[$g])[0]['position']!==null)throw new RuntimeException('no impressions');
$n=0;
foreach([['GSC',[$g,$g]],['GSC',[['clicks'=>-1]+$g]],['GSC',[['keys'=>['2026-02-30']]+$g]],
 ['GSC',[['keys'=>['2026-01-31']]+$g]],['GA4',[$a,$a]],['GA4',[['metricValues'=>[]]+$a]],
 ['GA4',[['metricValues'=>[['value'=>'0.5'],['value'=>'1'],['value'=>'2']]]+$a]]] as [$type,$rows]){
 try{$read($type,$rows);throw new RuntimeException('bad row accepted');}catch(UnexpectedValueException $e){$n++;}
}
echo "PASS Google daily dates, ordering, zero impressions, fractional events and $n rejections\n";

$third=['keys'=>['2026-02-03'],'clicks'=>1,'impressions'=>3,'ctr'=>1/3,'position'=>1.01];
$r=$read('GSC',[$third]);
if($r[0]['ctr']!==33.33||M::summarize('GSC',$r)['ctr']!==$r[0]['ctr'])throw new LogicException('CTR precision');
foreach([['ctr'=>0.9]+$third,['position'=>0]+$third,['ctr'=>0.1]+$g] as $invalid){
    try{$read('GSC',[$invalid]);throw new LogicException('Contradictory daily metric accepted');}
    catch(UnexpectedValueException $e){if($e->getMessage()!=='INVALID_METRIC_VALUE')throw $e;}
}
echo "PASS daily CTR consistency, zero denominator and position bounds\n";
