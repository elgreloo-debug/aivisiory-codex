<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\{NativeImport,Executor,ReportComparison};
$ctx=['property'=>'sc-domain:example.org','timezone'=>'America/Los_Angeles','dimensions'=>['query','page','date'],'filters'=>[],'sampled'=>false,'complete'=>true];
$g=['provider'=>'google_gsc','period'=>['start'=>'2026-10-01','end'=>'2026-10-31'],'request_context'=>$ctx,'response'=>['rows'=>[['keys'=>['parts','https://example.org/a','2026-10-20'],'clicks'=>2.0,'impressions'=>100.0,'position'=>4],['keys'=>['parts','https://example.org/b','2026-10-20'],'clicks'=>3,'impressions'=>300,'position'=>8]]]];
$r=Executor::run('gsc',$g,1);if($r['metrics']['clicks']!==5||$r['metrics']['impressions']!==400||$r['metrics']['position']!=7||$r['metrics']['ctr']!=.0125)throw new RuntimeException('independent weighted counts');
if(ReportComparison::compare($r,$r)['status']!=='COMPARABLE')throw new RuntimeException('same source context');
$other=$g;$other['request_context']['timezone']='Europe/Kyiv';if(ReportComparison::compare($r,Executor::run('gsc',$other,1))['not_measured']===[])throw new RuntimeException('timezone mismatch');
$other=$g;$other['request_context']['complete']=null;if(ReportComparison::compare(Executor::run('gsc',$other,1),Executor::run('gsc',$other,1))['not_measured']===[])throw new RuntimeException('unknown completeness');
$ga=['provider'=>'google_ga4','period'=>$g['period'],'request_context'=>['property'=>'properties/123','timezone'=>'Europe/Kyiv','sampled'=>false,'complete'=>true],'response'=>['metadata'=>['currencyCode'=>'KWD'],'dimensionHeaders'=>[['name'=>'date'],['name'=>'pageLocation'],['name'=>'sessionDefaultChannelGroup']],'metricHeaders'=>[['name'=>'sessions'],['name'=>'keyEvents'],['name'=>'totalRevenue']],'rows'=>[['dimensionValues'=>[['value'=>'20261020'],['value'=>'https://example.org/a'],['value'=>'Organic Search']],'metricValues'=>[['value'=>'100'],['value'=>'3'],['value'=>'1.234']]]]]];
$x=Executor::run('ga4',$ga,1);if($x['metrics']['revenue_cents']!==1234||$x['metrics']['sessions']!==100||$x['metrics']['conversions']!==3)throw new RuntimeException('exact three-digit currency');
$ga['response']['rows'][0]['metricValues'][2]['value']='1.2345';try{Executor::run('ga4',$ga,1);throw new LogicException('precision accepted');}catch(InvalidArgumentException $e){}
$g['request_context']['timezone']='bad/timezone';try{Executor::run('gsc',$g,1);throw new LogicException('bad timezone accepted');}catch(InvalidArgumentException $e){}
$bad=$ga;$bad['response']['dimensionHeaders']='bad';try{Executor::run('ga4',$bad,1);throw new LogicException('bad headers accepted');}catch(InvalidArgumentException $e){}
$bad=$g;$bad['request_context']['timezone']='Europe/Kyiv';$bad['response']['rows'][0]['keys']=['named'=>'wrong'];try{Executor::run('gsc',$bad,1);throw new LogicException('bad native keys accepted');}catch(InvalidArgumentException $e){}
echo "PASS native GSC/GA4 weighted results, minor units, timezone, sampling/completeness safeguards\n";
