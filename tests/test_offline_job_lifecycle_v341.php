<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
require_once __DIR__.'/../src/Services/OfflineJobLifecycle.php';
use AIVisiory\Services\OfflineJobLifecycle as L;
use AIVisiory\Services\OfflineServiceGateway;
$g=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$r=L::executeBatch($g,[
 ['job_id'=>'gap1','service'=>'content_gaps','input'=>['url'=>'https://example.org/a','target_keywords'=>['alpha'],'competitors'=>[['url'=>'https://competitor.org/','keywords'=>['beta']]]]],
 ['job_id'=>'bad1','service'=>'unknown_service','input'=>[]],
]);
if($r['succeeded']!==1||$r['rejected']!==1||$r['billable']!==false)throw new RuntimeException('counts');
if(array_column($r['jobs'][0]['events'],'status')!==['CREATED','VALIDATED','RUNNING','SUCCEEDED'])throw new RuntimeException('success timeline');
if(array_column($r['jobs'][1]['events'],'status')!==['CREATED','VALIDATED','REJECTED'])throw new RuntimeException('rejection timeline');
if(($r['jobs'][0]['result']['result']['gap_count']??null)!==1)throw new RuntimeException('result');
try{L::advance($r['jobs'][0],'RUNNING');throw new RuntimeException('accepted terminal transition');}catch(DomainException $e){}
try{L::advance(L::create('x','reports'),'SUCCEEDED');throw new RuntimeException('skipped transitions');}catch(DomainException $e){}
try{L::executeBatch($g,[['job_id'=>'x','service'=>'reports','input'=>[]],['job_id'=>'x','service'=>'reports','input'=>[]]]);throw new RuntimeException('duplicates');}catch(InvalidArgumentException $e){}
try{L::advance(L::create('x','reports'),'REJECTED','bad error');throw new RuntimeException('error injection');}catch(InvalidArgumentException $e){}
echo "PASS offline job lifecycle\n";
