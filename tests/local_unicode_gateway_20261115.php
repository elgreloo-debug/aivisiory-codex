<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$g=new OfflineServiceGateway(__DIR__.'/../config/services.json');$n=0;
$results=[];$results[]=$g->evaluateContentGaps('https://example.com/a',['Київ туризм'],[['url'=>'https://other.example/a','keywords'=>['КИЇВ ТУРИЗМ','Львів готелі']]]);$results[]=$g->evaluateCannibalization([['url'=>'https://example.com/a','keywords'=>['Київ туризм']],['url'=>'https://example.com/b','keywords'=>['КИЇВ ТУРИЗМ']]]);$results[]=$g->evaluateDuplicateContent('https://example.com/A','це перший другий третій четвертий п’ятий шостий сьомий восьмий дев’ятий десятий текст',[['url'=>'https://example.com/a','text'=>'ЦЕ ПЕРШИЙ ДРУГИЙ ТРЕТІЙ ЧЕТВЕРТИЙ П’ЯТИЙ ШОСТИЙ СЬОМИЙ ВОСЬМИЙ ДЕВ’ЯТИЙ ДЕСЯТИЙ ТЕКСТ']]);
foreach($results as $r){foreach(['external_request_made','billing_eligible','verified_for_production','may_be_presented_as_verified'] as $key){if(($r['result_metadata'][$key]??null)!==false)throw new RuntimeException('unsafe metadata');$n++;}if(!isset($r['normalization_version']))throw new RuntimeException('normalization version missing');$n++;}
if($results[0]['result']['gap_count']!==1||$results[1]['result']['overlap_count']!==1||$results[2]['result']['comparisons'][0]['exact_normalized_text_match']!==true)throw new RuntimeException('gateway semantic mismatch');$n++;
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual offline gateway paths,Unicode/URL correctness,versioned normalization,no dispatch or billing eligibility']).PHP_EOL;
