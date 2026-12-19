<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
require_once __DIR__.'/../src/Google/PageMetricsScope.php';
use AIVisiory\Google\{GoogleMetrics as M,PageMetricsScope as Scope};

function periodCheck(bool $ok):void {
    if (!$ok) throw new RuntimeException('GA4 period mismatch');
}
$base=M::ga4Payload('2026-11-01','2026-11-02');
$day=['dimensionValues'=>[['value'=>'20261101']],'metricValues'=>[['value'=>'10'],['value'=>'9'],['value'=>'0.5']]];
$daily=['dimensionHeaders'=>$base['dimensions'],'metricHeaders'=>$base['metrics'],'rows'=>[$day,['dimensionValues'=>[['value'=>'20261102']]]+$day],'rowCount'=>2];
$whole=['metricHeaders'=>$base['metrics'],'rows'=>[['metricValues'=>[['value'=>'17'],['value'=>'12'],['value'=>'1']]]],'rowCount'=>1];
foreach ([$base,Scope::ga4('https://example.org/page?q=test','2026-11-01','2026-11-02',true)] as $request) {
    $queries=[];
    [$rows,$summary]=M::ga4Window($request,static function($payload)use(&$queries,$daily,$whole){
        $queries[]=$payload;
        return isset($payload['dimensions'])?$daily:$whole;
    });
    unset($request['dimensions']);
    $request['limit']='1';
    periodCheck(count($queries)===2 && $queries[1]===$request && array_sum(array_column($rows,'sessions'))===20
        && $summary===['sessions'=>17,'active_users'=>12,'key_events'=>1.0]);
}
periodCheck(M::ga4Window($base,fn()=>['rowCount'=>0])===[[],null]);
foreach ([['rowCount'=>2],['rows'=>[]],['metricHeaders'=>[]],['dimensionHeaders'=>[['name'=>'date']]],
    ['metadata'=>['timeZone'=>'UTC']],['metadata'=>['subjectToThresholding'=>true]],
    ['metadata'=>['samplingMetadatas'=>[['samplesReadCount'=>'2']]]],['metadata'=>['dataLossFromOtherRow'=>true]]] as $bad) {
    try {
        M::ga4Window($base,fn($q)=>isset($q['dimensions'])?$daily:$bad+$whole);
        throw new LogicException('unreliable total accepted');
    } catch (UnexpectedValueException $e) {
        periodCheck(in_array($e->getMessage(),['INCOMPLETE_GA4_RESPONSE','INVALID_GA4_PERIOD'],true));
    }
}
echo "PASS GA4 project, organic page, separate totals, empty and eight incomplete responses\n";
foreach (['metricHeaders','dimensionHeaders'] as $key) {
    try {
        M::ga4Window($base,fn($q)=>isset($q['dimensions'])?array_diff_key($daily,[$key=>1]):$whole);
        throw new LogicException('missing header accepted');
    } catch (UnexpectedValueException $e) {}
}
$common=['clicks'=>0,'ctr'=>0];
$days=M::normalizeGsc(['rows'=>[
    ['keys'=>['2026-11-01'],'impressions'=>2,'position'=>1.004]+$common,
    ['keys'=>['2026-11-02'],'impressions'=>1,'position'=>1.014]+$common,
]]);
if(M::summarize('GSC',$days)['position']!==1.01)throw new LogicException('premature GSC rounding');
echo "PASS GA4 day headers and GSC weighted precision\n";
