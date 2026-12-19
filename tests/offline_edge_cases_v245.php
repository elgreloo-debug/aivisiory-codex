<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$n=0;
function check245(bool $ok,string $message):void{global $n;if(!$ok)throw new RuntimeException($message);$n++;}
function rejects245(callable $f,string $expected):void{global $n;try{$f();}catch(InvalidArgumentException $e){if($e->getMessage()!==$expected)throw new RuntimeException('Unexpected rejection: '.$e->getMessage());$n++;return;}throw new RuntimeException('Accepted invalid input: '.$expected);}
$rows=[['query'=>'test','clicks'=>10,'impressions'=>1000,'position'=>5]];
$r=$gateway->executeLocal('ctr_opportunities',['gsc_metrics'=>$rows]);check245(count($r['result']['opportunities'])===1,'CTR opportunity');
$r=$gateway->executeLocal('ranking_opportunities',['gsc_metrics'=>$rows]);check245(count($r['result']['opportunities'])===1,'ranking opportunity');
rejects245(fn()=>$gateway->executeLocal('ctr_opportunities',['gsc_metrics'=>[['query'=>'x','clicks'=>2,'impressions'=>1,'position'=>2]]]),'INVALID_GSC_METRICS');
foreach([INF,-INF,NAN] as $nonFinite)rejects245(fn()=>$gateway->executeLocal('ctr_opportunities',['gsc_metrics'=>[['query'=>'x','clicks'=>0,'impressions'=>1,'position'=>$nonFinite]]]),'INVALID_METRIC');
rejects245(fn()=>$gateway->executeLocal('post_fix_impact',['baseline'=>['gsc'=>'bad','ga4'=>[]],'gsc'=>['clicks'=>1],'ga4'=>['sessions'=>1]]),'INVALID_IMPACT_DATA');
rejects245(fn()=>$gateway->executeLocal('conversion_opportunities',['gsc'=>['clicks'=>20,'impressions'=>10],'ga4'=>['sessions'=>100,'conversions'=>1]]),'INCONSISTENT_METRICS');
rejects245(fn()=>$gateway->executeLocal('keyword_recommendations',['url'=>'https://user:pass@example.org/','topic'=>'topic']),'INVALID_URL');
rejects245(fn()=>$gateway->executeLocal('gsc',['oauth_property'=>'fake']),'LOCAL_PROCESSOR_UNAVAILABLE');
check245(count($gateway->ids())===35,'service inventory');
check245(count(array_unique($gateway->ids()))===35,'unique service IDs');
echo "PASS $n offline edge assertions\n";
