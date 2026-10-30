<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
$g=new AIVisiory\Services\OfflineServiceGateway(__DIR__.'/../config/services.json');$n=0;
$valid=['gsc'=>['clicks'=>30,'impressions'=>300],'ga4'=>['sessions'=>200,'conversions'=>0]];
$r=$g->executeLocal('conversion_opportunities',$valid);
if(count($r['result']['flags'])!==1||$r['result']['metrics']['conversion_rate_percent']!==0.0)throw new RuntimeException('conversion');$n++;
$r=$g->executeLocal('keyword_recommendations',['url'=>'https://example.com/page','topic'=>'  Car   parts  ']);
if($r['result']['topic']!=='Car parts'||count($r['result']['checks'])!==3)throw new RuntimeException('keyword');$n++;
$bad=[['conversion_opportunities',['gsc'=>['clicks'=>101,'impressions'=>100],'ga4'=>['sessions'=>10,'conversions'=>0]]],['conversion_opportunities',['gsc'=>['clicks'=>'10','impressions'=>100],'ga4'=>['sessions'=>10,'conversions'=>1]]],['keyword_recommendations',['url'=>'file:///etc/passwd','topic'=>'x']],['keyword_recommendations',['url'=>'https://example.com','topic'=>"a\0b"]]];
foreach($bad as [$service,$input]){try{$g->executeLocal($service,$input);throw new RuntimeException('accepted invalid');}catch(InvalidArgumentException $e){$n++;}}
// Conversion events can exceed sessions; they are not unique converted sessions.
$r=$g->executeLocal('conversion_opportunities',['gsc'=>['clicks'=>10,'impressions'=>100],'ga4'=>['sessions'=>10,'conversions'=>11]]);
if(($r['result']['metrics']['ga4_conversions']??null)!==11.0)throw new RuntimeException('conversion events');$n++;
try{$g->executeLocal('conversion_opportunities',['gsc'=>['clicks'=>10,'impressions'=>100],'ga4'=>['sessions'=>10,'conversions'=>11,'converted_sessions'=>11]]);throw new RuntimeException('accepted invalid unique sessions');}catch(InvalidArgumentException $e){$n++;}
echo "PASS $n local additional assertions\n";
