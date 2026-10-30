<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$rules=[['id'=>'low_clicks','metric'=>'clicks','operator'=>'lt','threshold'=>100],['id'=>'high_sessions','metric'=>'sessions','operator'=>'gt','threshold'=>1000],['id'=>'missing','metric'=>'conversions','operator'=>'gt','threshold'=>5]];
$r=$gateway->evaluateMonitoring($rules,['clicks'=>99,'sessions'=>1000],['clicks'=>120]);
if($r['result']['triggered_count']!==1||$r['result']['missing_count']!==1||$r['result']['evaluated_count']!==2||$r['result']['rules'][1]['state']!=='NOT_TRIGGERED'||$r['result']['rules'][2]['state']!=='NO_DATA'||$r['billable']!==false)throw new RuntimeException('WRONG_MONITORING_RESULT');
foreach([['clicks'=>'99'],['clicks'=>INF],['clicks'=>-1],['unknown'=>3]] as $bad){try{$gateway->evaluateMonitoring($rules,$bad);throw new RuntimeException('INVALID_ACCEPTED');}catch(InvalidArgumentException $e){}}
try{$gateway->evaluateMonitoring([['id'=>'a','metric'=>'clicks','operator'=>'lt','threshold'=>1],['id'=>'a','metric'=>'clicks','operator'=>'lt','threshold'=>2]],['clicks'=>0]);throw new RuntimeException('DUPLICATE_ACCEPTED');}catch(InvalidArgumentException $e){}
try{$gateway->executeVerified('monitoring',['rules'=>$rules]);throw new RuntimeException('MISSING_SNAPSHOT_ACCEPTED');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_MONITORING_INPUT')throw $e;}
echo "PASS monitoring snapshot evaluation v332\n";
