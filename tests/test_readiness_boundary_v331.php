<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$states=$gateway->readiness();
if(count($states)!==35)throw new RuntimeException('READINESS_COUNT');
$counts=array_count_values(array_column($states,'state'));
if(($counts['LOCAL_EVIDENCE_PROCESSOR']??0)!==3 || ($counts['BOUND_FIXTURE_ONLY']??0)!==4 || ($counts['NEEDS_CONNECTION_OR_IMPLEMENTATION']??0)!==1 || ($counts['LOCAL_PROCESSOR']??0)!==22)throw new RuntimeException('READINESS_CLASSIFICATION:'.json_encode($counts));
foreach($states as $id=>$row){
 if($row['billable']!==false||$row['live_verified']!==false)throw new RuntimeException('FALSE_READY:'.$id);
}
$source=file_get_contents(__DIR__.'/../public/api/local_analyze.php');
if(!str_contains($source,'$gateway->executeVerified($service,$input)')||str_contains($source,'$gateway->executeLocal($service,$input)'))throw new RuntimeException('API_UNSAFE_GATEWAY');
echo 'PASS readiness boundary v331 '.json_encode($counts).PHP_EOL;
