<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$g=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$r=$g->executeVerifiedBatch([
 ['job_id'=>'a','service'=>'unknown_service','input'=>[]],
 ['job_id'=>'b','service'=>'rank_tracking','input'=>['url'=>'https://example.com']],
 ['job_id'=>'c','service'=>'monitoring','input'=>[]],
 ['job_id'=>'d','service'=>'content_gaps','input'=>['url'=>'https://example.org/a','target_keywords'=>['alpha'],'competitors'=>[['url'=>'https://competitor.org/','keywords'=>['beta']]]]],
]);
if($r['total']!==4||$r['rejected']!==3||$r['succeeded']!==1||$r['billable']!==false)throw new RuntimeException('batch rejection');
if(array_column($r['jobs'],'job_id')!==['a','b','c','d'])throw new RuntimeException('batch order');
if($r['jobs'][3]['status']!=='SUCCEEDED'||($r['jobs'][3]['result']['result']['gap_count']??null)!==1)throw new RuntimeException('successful job');
foreach([
 [['job_id'=>'x','service'=>'monitoring','input'=>[]],['job_id'=>'x','service'=>'monitoring','input'=>[]]],
 [['job_id'=>'bad id','service'=>'monitoring','input'=>[]]],
 [['job_id'=>'x','service'=>'monitoring','input'=>[],'extra'=>'bad']],
] as $bad){try{$g->executeVerifiedBatch($bad);throw new RuntimeException('expected rejection');}catch(InvalidArgumentException $e){}}
try{$g->executeVerifiedBatch([]);throw new RuntimeException('expected empty rejection');}catch(InvalidArgumentException $e){}
echo "PASS verified offline batch\n";
