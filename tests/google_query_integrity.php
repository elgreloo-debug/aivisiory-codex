<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/OfflineGoogleMetricsAdapter.php';
use AIVisiory\Google\OfflineGoogleMetricsAdapter as Adapter;
$url='https://shop.test/p';
$base=['_fixture'=>['provider'=>'google_gsc','status'=>'DEMO','live'=>false,'start_date'=>'2026-01-01','end_date'=>'2026-01-31']];
$one=['keys'=>['чай',$url],'clicks'=>1,'impressions'=>10,'position'=>2,'ctr'=>0.1];
$two=['keys'=>['coffee',$url],'clicks'=>2,'impressions'=>20,'position'=>5,'ctr'=>0.1];
$read=static fn($rows)=>Adapter::normalizeQueries(['rows'=>$rows]+$base,$url);
foreach([[['ctr'=>0.9]+$one],[$one,$one],[['position'=>0]+$one],[['keys'=>['tea',$url,'extra']]+$one],
    [['clicks'=>0.5,'ctr'=>0.05]+$one],[['keys'=>['  ',$url]]+$one],null] as $bad){
    try{$read($bad);throw new RuntimeException('Bad query sample accepted');}
    catch(UnexpectedValueException $e){}
}
$zero=['keys'=>['unused',$url],'clicks'=>0,'impressions'=>0,'position'=>0,'ctr'=>0];
$r=$read([$one,$two,$zero]);
if($r['ctr_percent']!==10.0||$r['position']!==4.0||$r['queries'][2]['position']!==null||
    $r['queries'][2]['ctr_percent']!==null||$r['billing_eligible']||$r['provider_called'])throw new RuntimeException('Weighted sample');
if(!Adapter::normalizeQueries($base,$url)['empty']||Adapter::normalizeQueries(['error'=>null]+$base,$url)['ok'])
    throw new RuntimeException('Absent rows and error');
foreach([['GSC',$base+['rows'=>[['keys'=>['2026-02-30']]+$one]]],
    ['GA4',['_fixture'=>['provider'=>'google_ga4']+$base['_fixture'],'rows'=>[],'rowCount'=>3]],
    ['GA4',['_fixture'=>['provider'=>'google_ga4']+$base['_fixture'],'rows'=>[],'dimensionHeaders'=>[['name'=>'country']]]]] as [$type,$response]){
    try{Adapter::normalize($type,$response);throw new RuntimeException('Partial daily response accepted');}
    catch(UnexpectedValueException $e){}
}
echo "PASS Google query and daily fixture integrity, invalid dates, duplicate rows and missing measurements\n";
