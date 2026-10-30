<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$rules=[['id'=>'low_clicks','metric'=>'clicks','operator'=>'lt','threshold'=>100]];
$timeline=[
 ['at'=>'2026-10-01T10:00:00Z','metrics'=>['clicks'=>120]],
 ['at'=>'2026-10-02T10:00:00Z','metrics'=>['clicks'=>80]],
 ['at'=>'2026-10-03T10:00:00Z','metrics'=>['clicks'=>110]],
];
$r=$gateway->evaluateMonitoringTimeline($rules,$timeline);
if(($r['result']['transition_counts']['NEWLY_TRIGGERED']??null)!==1||($r['result']['transition_counts']['RESOLVED']??null)!==1||count($r['result']['events'])!==2||$r['billable']!==false)throw new RuntimeException('TIMELINE_COUNTS');
$invalid=[
 [$timeline[0],$timeline[0]],
 [$timeline[1],$timeline[0]],
 [['at'=>'2026-02-30T10:00:00Z','metrics'=>[]],$timeline[0]],
 [['at'=>'2026-10-01T10:00:00+00:00','metrics'=>[]],$timeline[1]],
 [['at'=>'2026-10-01T10:00:00Z','metrics'=>['clicks'=>-1]],$timeline[1]],
];
foreach($invalid as $bad){try{$gateway->evaluateMonitoringTimeline($rules,$bad);throw new RuntimeException('INVALID_ACCEPTED');}catch(InvalidArgumentException $expected){}}
echo "PASS monitoring timeline v337\n";
